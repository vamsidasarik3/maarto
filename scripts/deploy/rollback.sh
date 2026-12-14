#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy/common.sh
source "${SCRIPT_DIR}/common.sh"
# shellcheck source=scripts/deploy/health-check.sh
source "${SCRIPT_DIR}/health-check.sh"

rollback_environment() {
    local env_name="$1"
    validate_environment "${env_name}"

    local base_path started_at finished_at
    base_path="$(env_path_for "${env_name}")"
    started_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"

    log_info "Starting code rollback for '${env_name}'..."

    local remote_script
    remote_script=$(cat <<EOF
set -euo pipefail
RELEASES_DIR="${base_path}/releases"
CURRENT_LINK="${base_path}/current"

ACTIVE_NAME=""
if [[ -L "\${CURRENT_LINK}" ]]; then
    ACTIVE_TARGET=\$(readlink "\${CURRENT_LINK}")
    ACTIVE_NAME=\$(basename "\${ACTIVE_TARGET}")
elif [[ -f "${base_path}/.current_release" ]]; then
    ACTIVE_NAME=\$(cat "${base_path}/.current_release")
else
    echo "No active release found in ${base_path}" >&2
    exit 1
fi

# Find previous release (sorted newest-first, skipping active release)
PREV_NAME=""
while IFS= read -r rel; do
    if [[ "\${rel}" != "\${ACTIVE_NAME}" ]]; then
        PREV_NAME="\${rel}"
        break
    fi
done < <(ls -1t "\${RELEASES_DIR}")

[[ -n "\${PREV_NAME}" ]] || { echo "No previous release found to roll back to in \${RELEASES_DIR}." >&2; exit 1; }
PREV_PATH="\${RELEASES_DIR}/\${PREV_NAME}"
[[ -d "\${PREV_PATH}" ]] || { echo "Previous release directory missing: \${PREV_PATH}" >&2; exit 1; }

if [[ -d "\${CURRENT_LINK}" && ! -L "\${CURRENT_LINK}" ]]; then
    rm -rf "\${CURRENT_LINK}"
fi
ln -sfn "\${PREV_PATH}" "\${CURRENT_LINK}"
printf '%s' "\${PREV_NAME}" > "${base_path}/.current_release"
cd "\${CURRENT_LINK}"
"${DEPLOY_PHP_BIN}" artisan optimize:clear --no-ansi >/dev/null
"${DEPLOY_PHP_BIN}" artisan config:cache --no-ansi >/dev/null
"${DEPLOY_PHP_BIN}" artisan route:cache --no-ansi >/dev/null
"${DEPLOY_PHP_BIN}" artisan view:cache --no-ansi >/dev/null
"${DEPLOY_PHP_BIN}" artisan queue:restart --no-ansi >/dev/null || true

LATEST_DB_BACKUP=\$(ls -1t "${base_path}/backups/database/"*.sql.gz 2>/dev/null | head -n 1 || true)
echo "\${ACTIVE_NAME}|\${PREV_NAME}|\${LATEST_DB_BACKUP}"
EOF
)

    local result
    if ! result="$(run_target_cmd "${env_name}" "${remote_script}")"; then
        finished_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
        record_history "rollback-${started_at}" "rollback" "-" "-" "${env_name}" "${started_at}" "${finished_at}" "failed" "" "" "failed" "Rollback command failed"
        die "Rollback failed for '${env_name}'."
    fi

    local from_rel to_rel latest_backup
    IFS='|' read -r from_rel to_rel latest_backup <<< "${result}"

    if ! run_health_check "${env_name}"; then
        finished_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
        record_history "${to_rel}" "rollback" "-" "-" "${env_name}" "${started_at}" "${finished_at}" "rollback_health_failed" "" "${latest_backup}" "failed" "Health check failed after rollback"
        die "Health check failed after rolling back '${env_name}' to '${to_rel}'."
    fi

    finished_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
    record_history "${to_rel}" "rollback" "-" "-" "${env_name}" "${started_at}" "${finished_at}" "rolled_back" "Database NOT auto-restored" "${latest_backup}" "passed" ""

    log_info "Rollback succeeded for '${env_name}': ${from_rel} -> ${to_rel}"
    log_warn "IMPORTANT: Code was rolled back, but database was NOT automatically restored to protect post-deploy transactions."
    if [[ -n "${latest_backup}" ]]; then
        log_warn "Latest database backup available at: ${latest_backup}"
    fi
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    [[ $# -ge 1 ]] || die "Usage: $0 <staging|production>"
    rollback_environment "$1"
fi
