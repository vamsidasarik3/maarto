#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export DEPLOY_ROOT="${DEPLOY_ROOT:-${ROOT_DIR}}"

# shellcheck source=scripts/deploy/common.sh
source "${ROOT_DIR}/scripts/deploy/common.sh"
# shellcheck source=scripts/deploy/git-release.sh
source "${ROOT_DIR}/scripts/deploy/git-release.sh"
# shellcheck source=scripts/deploy/remote-deploy.sh
source "${ROOT_DIR}/scripts/deploy/remote-deploy.sh"
# shellcheck source=scripts/deploy/rollback.sh
source "${ROOT_DIR}/scripts/deploy/rollback.sh"

usage() {
    cat <<'EOF'
Maarto Module-Wise Deployment CLI

Usage:
  ./deploy.sh list
  ./deploy.sh plan <module>
  ./deploy.sh <module> [--staging-only | --production-only]
  ./deploy.sh rollback <staging|production>
  ./deploy.sh status
  ./deploy.sh logs [lines]
  ./deploy.sh releases [staging|production]
EOF
}

cmd_list() {
    "${DEPLOY_PHP_BIN}" "$(php_path "${DEPLOY_ROOT}/artisan")" deploy:modules list --no-ansi
}

cmd_plan() {
    local module="$1"
    validate_identifier "${module}" "module"

    local json
    json="$("${DEPLOY_PHP_BIN}" "$(php_path "${DEPLOY_ROOT}/artisan")" deploy:modules validate "${module}" --json --no-ansi)" || exit 1

    "${DEPLOY_PHP_BIN}" -r '
        $d = json_decode($argv[1], true);
        echo "=== Deployment Plan: {$d["module"]} ===" . PHP_EOL;
        echo "Name         : {$d["name"]}" . PHP_EOL;
        echo "FeatureBranch: {$d["branch"]}" . PHP_EOL;
        echo "Dependencies : " . (implode(", ", $d["dependencies"]) ?: "None") . PHP_EOL;
        echo "Services     : " . (implode(", ", $d["required_services"]) ?: "None") . PHP_EOL;
        echo "Migrations   :" . PHP_EOL;
        if (empty($d["migrations"])) {
            echo "  (none)" . PHP_EOL;
        } else {
            foreach ($d["migrations"] as $m) { echo "  - {$m}" . PHP_EOL; }
        }
        echo "Tests        :" . PHP_EOL;
        if (empty($d["test_commands"])) {
            echo "  (default php artisan test)" . PHP_EOL;
        } else {
            foreach ($d["test_commands"] as $t) { echo "  - {$t}" . PHP_EOL; }
        }
    ' "${json}"
}

cmd_status() {
    if [[ ! -f "${DEPLOY_HISTORY_FILE}" ]]; then
        echo "No deployments recorded yet."
        return 0
    fi
    "${DEPLOY_PHP_BIN}" -r '
        $lines = array_filter(explode("\n", trim(file_get_contents($argv[1]))));
        $last = [];
        foreach ($lines as $l) {
            $row = json_decode($l, true);
            if ($row && isset($row["environment"])) {
                $last[$row["environment"]] = $row;
            }
        }
        foreach (["staging", "production"] as $env) {
            echo "=== " . strtoupper($env) . " ===" . PHP_EOL;
            if (!isset($last[$env])) {
                echo "  No deployments recorded." . PHP_EOL;
                continue;
            }
            $r = $last[$env];
            echo "  Release : {$r["release_id"]}" . PHP_EOL;
            echo "  Module  : {$r["module"]} ({$r["branch"]})" . PHP_EOL;
            echo "  Commit  : {$r["commit"]}" . PHP_EOL;
            echo "  Status  : {$r["status"]}" . PHP_EOL;
            echo "  Finished: {$r["finished_at"]}" . PHP_EOL;
        }
    ' "$(php_path "${DEPLOY_HISTORY_FILE}")"
}

cmd_logs() {
    local lines="${1:-50}"
    if [[ ! "${lines}" =~ ^[0-9]+$ ]]; then
        die "Line count must be a positive integer."
    fi
    if [[ ! -f "${DEPLOY_LOG_FILE}" ]]; then
        echo "No deployment log file found yet."
        return 0
    fi
    tail -n "${lines}" "${DEPLOY_LOG_FILE}"
}

cmd_releases() {
    local env_filter="${1:-all}"
    if [[ ! -f "${DEPLOY_HISTORY_FILE}" ]]; then
        echo "No releases recorded yet."
        return 0
    fi
    "${DEPLOY_PHP_BIN}" -r '
        $lines = array_reverse(array_filter(explode("\n", trim(file_get_contents($argv[1])))));
        $filter = $argv[2];
        foreach ($lines as $l) {
            $r = json_decode($l, true);
            if (!$r) continue;
            if ($filter !== "all" && $r["environment"] !== $filter) continue;
            printf("%-22s | %-10s | %-16s | %-22s | %s\n",
                $r["release_id"], $r["environment"], $r["module"], $r["status"], $r["finished_at"]);
        }
    ' "$(php_path "${DEPLOY_HISTORY_FILE}")" "${env_filter}"
}

cmd_deploy() {
    local module="$1"
    local mode="${2:-both}"
    validate_identifier "${module}" "module"

    local json
    json="$("${DEPLOY_PHP_BIN}" "$(php_path "${DEPLOY_ROOT}/artisan")" deploy:modules validate "${module}" --json --no-ansi)" || exit 1

    local feature_branch
    feature_branch="$("${DEPLOY_PHP_BIN}" -r '$d=json_decode($argv[1],true); echo $d["branch"];' "${json}")"

    local release_id
    release_id="${module}-$(date -u '+%Y%m%d-%H%M%S')"

    local release_branch release_tag release_commit
    if [[ "${mode}" == "--production-only" ]]; then
        # Reuse latest validated staging release for this module
        if [[ ! -f "${DEPLOY_HISTORY_FILE}" ]]; then
            die "Cannot run --production-only: no validated staging release found in history."
        fi
        local staged_info
        staged_info="$("${DEPLOY_PHP_BIN}" -r '
            $lines = array_reverse(array_filter(explode("\n", trim(file_get_contents($argv[1])))));
            foreach ($lines as $l) {
                $r = json_decode($l, true);
                if ($r && $r["environment"] === "staging" && $r["module"] === $argv[2] && $r["status"] === "success") {
                    echo $r["release_id"] . "|" . $r["branch"] . "|" . $r["commit"];
                    exit(0);
                }
            }
            exit(1);
        ' "$(php_path "${DEPLOY_HISTORY_FILE}")" "${module}")" || die "No successful staging release found for module '${module}'."
        IFS='|' read -r release_id release_branch release_commit <<< "${staged_info}"
        log_info "Promoting validated staging release '${release_id}' (${release_branch}) to production..."
        deploy_to_environment "production" "${module}" "${release_branch}" "${release_commit}" "${release_id}"
        return 0
    fi

    # Assemble isolated release branch from main + feature/<module>
    local release_meta
    release_meta="$(prepare_module_release "${module}" "${feature_branch}" "${release_id}")"
    IFS='|' read -r release_branch release_tag release_commit <<< "${release_meta}"

    # Deploy to staging
    deploy_to_environment "staging" "${module}" "${release_branch}" "${release_commit}" "${release_id}"

    if [[ "${mode}" == "--staging-only" ]]; then
        log_info "Staging-only deployment finished for '${module}' (release: ${release_id})."
        return 0
    fi

    # Automatically promote validated release to production
    deploy_to_environment "production" "${module}" "${release_branch}" "${release_commit}" "${release_id}"
}

main() {
    if [[ $# -lt 1 ]]; then
        usage
        exit 1
    fi

    case "$1" in
        -h|--help|help)
            usage
            ;;
        list)
            cmd_list
            ;;
        plan)
            [[ $# -ge 2 ]] || die "Usage: ./deploy.sh plan <module>"
            cmd_plan "$2"
            ;;
        rollback)
            [[ $# -ge 2 ]] || die "Usage: ./deploy.sh rollback <staging|production>"
            rollback_environment "$2"
            ;;
        status)
            cmd_status
            ;;
        logs)
            cmd_logs "${2:-50}"
            ;;
        releases)
            cmd_releases "${2:-all}"
            ;;
        *)
            local module="$1"
            local flag="${2:-both}"
            if [[ "${flag}" != "both" && "${flag}" != "--staging-only" && "${flag}" != "--production-only" ]]; then
                die "Unknown option '${flag}'. Use --staging-only or --production-only."
            fi
            cmd_deploy "${module}" "${flag}"
            ;;
    esac
}

main "$@"
