#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy/common.sh
source "${SCRIPT_DIR}/common.sh"

run_health_check() {
    local env_name="$1"
    validate_environment "${env_name}"

    local base_path target_url
    base_path="$(env_path_for "${env_name}")"
    target_url="$(env_url_for "${env_name}")"

    log_info "Running health checks for '${env_name}' (${base_path}/current)..."

    local remote_script
    remote_script=$(cat <<EOF
set -euo pipefail
CURRENT_DIR="${base_path}/current"
[[ -d "\${CURRENT_DIR}" ]] || { echo "Active release directory missing: \${CURRENT_DIR}" >&2; exit 1; }
cd "\${CURRENT_DIR}"

# 1. Laravel application & DB & routes & writable storage check
"${DEPLOY_PHP_BIN}" artisan deploy:health-check --no-ansi

# 2. Cache rebuild/clear check
"${DEPLOY_PHP_BIN}" artisan config:cache --no-ansi >/dev/null
"${DEPLOY_PHP_BIN}" artisan view:cache --no-ansi >/dev/null

# 3. Optional HTTP endpoint check (skip if DEPLOY_SKIP_HTTP_CHECK=1)
if [[ "\${DEPLOY_SKIP_HTTP_CHECK:-0}" != "1" ]] && command -v curl >/dev/null 2>&1; then
    HTTP_CODE=\$(curl -s -o /dev/null -w "%{http_code}" --max-time 10 "${target_url}/up" || echo "000")
    if [[ "\${HTTP_CODE}" != "200" ]]; then
        echo "HTTP health check failed at ${target_url}/up (status: \${HTTP_CODE})" >&2
        exit 1
    fi
fi

# 4. Check recent Laravel log lines for fatal deployment errors
if [[ -f "\${CURRENT_DIR}/storage/logs/laravel.log" ]]; then
    if tail -n 30 "\${CURRENT_DIR}/storage/logs/laravel.log" | grep -qiE "FatalError|ParseError|Class .* not found"; then
        echo "Fatal error detected in recent Laravel logs." >&2
        exit 1
    fi
fi
EOF
)

    if ! run_target_cmd "${env_name}" "${remote_script}"; then
        return 1
    fi

    log_info "Health check PASSED for '${env_name}'."
    return 0
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    [[ $# -ge 1 ]] || die "Usage: $0 <staging|production>"
    run_health_check "$1"
fi
