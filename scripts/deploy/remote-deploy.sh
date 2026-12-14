#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy/common.sh
source "${SCRIPT_DIR}/common.sh"
# shellcheck source=scripts/deploy/backup.sh
source "${SCRIPT_DIR}/backup.sh"
# shellcheck source=scripts/deploy/health-check.sh
source "${SCRIPT_DIR}/health-check.sh"

# Deploy an already-assembled release branch/commit to a target environment.
deploy_to_environment() {
    local env_name="$1"
    local module="$2"
    local release_branch="$3"
    local release_commit="$4"
    local release_id="$5"

    validate_environment "${env_name}"

    local base_path started_at finished_at backup_info db_backup app_backup
    base_path="$(env_path_for "${env_name}")"
    started_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"

    # 1. Pre-deployment backup (stops automatically on failure)
    backup_info="$(create_environment_backup "${env_name}" "${release_id}")"
    IFS='|' read -r db_backup app_backup <<< "${backup_info}"

    local repo_url
    repo_url="$(git -C "${DEPLOY_ROOT}" remote get-url "${DEPLOY_GIT_REMOTE}" 2>/dev/null || echo "${DEPLOY_ROOT}")"

    log_info "Deploying release '${release_id}' (module: ${module}, branch: ${release_branch}) to '${env_name}'..."

    local remote_script
    remote_script=$(cat <<EOF
set -euo pipefail
BASE_DIR="${base_path}"
RELEASES_DIR="\${BASE_DIR}/releases"
SHARED_DIR="\${BASE_DIR}/shared"
NEW_RELEASE="\${RELEASES_DIR}/${release_id}"
CURRENT_LINK="\${BASE_DIR}/current"

mkdir -p "\${RELEASES_DIR}" "\${SHARED_DIR}/storage/app/public" \
         "\${SHARED_DIR}/storage/framework/cache" \
         "\${SHARED_DIR}/storage/framework/sessions" \
         "\${SHARED_DIR}/storage/framework/views" \
         "\${SHARED_DIR}/storage/logs"

[[ -f "\${SHARED_DIR}/.env" ]] || { echo "Missing \${SHARED_DIR}/.env" >&2; exit 1; }

PREV_RELEASE=""
if [[ -L "\${CURRENT_LINK}" ]]; then
    PREV_RELEASE=\$(readlink "\${CURRENT_LINK}")
elif [[ -f "\${BASE_DIR}/.current_release" ]]; then
    PREV_RELEASE="\${RELEASES_DIR}/\$(cat "\${BASE_DIR}/.current_release")"
fi

# Clone release branch cleanly into new release directory
rm -rf "\${NEW_RELEASE}"
git clone --depth 1 --branch "${release_branch}" "${repo_url}" "\${NEW_RELEASE}" >/dev/null 2>&1

cd "\${NEW_RELEASE}"

# Link shared .env and storage outside release directory
ln -sfn "\${SHARED_DIR}/.env" "\${NEW_RELEASE}/.env"
rm -rf "\${NEW_RELEASE}/storage"
ln -sfn "\${SHARED_DIR}/storage" "\${NEW_RELEASE}/storage"

# Install production PHP dependencies
if [[ "\${DEPLOY_SKIP_COMPOSER:-0}" != "1" ]]; then
    "${DEPLOY_COMPOSER_BIN}" install --no-dev --prefer-dist --no-interaction --optimize-autoloader
fi

# Run ONLY approved migrations for this module
"${DEPLOY_PHP_BIN}" artisan deploy:migrate-module "${module}" --no-ansi

# Storage link & caches
"${DEPLOY_PHP_BIN}" artisan storage:link --no-ansi >/dev/null 2>&1 || true
"${DEPLOY_PHP_BIN}" artisan config:cache --no-ansi >/dev/null
"${DEPLOY_PHP_BIN}" artisan route:cache --no-ansi >/dev/null
"${DEPLOY_PHP_BIN}" artisan view:cache --no-ansi >/dev/null

# Atomic symlink switch (with MSYS2 fallback when symlinks are copied directories)
if [[ -d "\${CURRENT_LINK}" && ! -L "\${CURRENT_LINK}" ]]; then
    rm -rf "\${CURRENT_LINK}"
fi
ln -sfn "\${NEW_RELEASE}" "\${CURRENT_LINK}"
printf '%s' "${release_id}" > "\${BASE_DIR}/.current_release"

# Restart queue workers gracefully
"${DEPLOY_PHP_BIN}" artisan queue:restart --no-ansi >/dev/null 2>&1 || true

# Prune old releases while always keeping current + previous
KEEP="${DEPLOY_KEEP_RELEASES}"
if [[ "\${KEEP}" -lt 2 ]]; then KEEP=2; fi
(ls -1dt "\${RELEASES_DIR}"/*/ 2>/dev/null || true) | tail -n +\$((KEEP + 1)) | while IFS= read -r old_dir; do
    old_clean="\${old_dir%/}"
    if [[ "\${old_clean}" != "\${NEW_RELEASE}" && "\${old_clean}" != "\${PREV_RELEASE}" ]]; then
        rm -rf "\${old_clean}"
    fi
done
EOF
)

    if ! run_target_cmd "${env_name}" "${remote_script}"; then
        finished_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
        record_history "${release_id}" "${module}" "${release_branch}" "${release_commit}" "${env_name}" "${started_at}" "${finished_at}" "failed" "" "${db_backup}" "not_run" "Remote deployment step failed"
        die "Deployment failed on '${env_name}'. Previous release symlink was not altered."
    fi

    # 2. Run health check — on failure, restore previous symlink automatically!
    if ! run_health_check "${env_name}"; then
        log_error "Health check failed on '${env_name}'. Restoring previous release symlink..."
        local restore_cmd
        restore_cmd=$(cat <<EOF
set -euo pipefail
RELEASES_DIR="${base_path}/releases"
CURRENT_LINK="${base_path}/current"
PREV_NAME=""
while IFS= read -r rel; do
    if [[ "\${rel}" != "${release_id}" ]]; then
        PREV_NAME="\${rel}"
        break
    fi
done < <(ls -1t "\${RELEASES_DIR}")
if [[ -n "\${PREV_NAME}" ]]; then
    if [[ -d "\${CURRENT_LINK}" && ! -L "\${CURRENT_LINK}" ]]; then
        rm -rf "\${CURRENT_LINK}"
    fi
    ln -sfn "\${RELEASES_DIR}/\${PREV_NAME}" "\${CURRENT_LINK}"
    printf '%s' "\${PREV_NAME}" > "${base_path}/.current_release"
    cd "\${CURRENT_LINK}"
    "${DEPLOY_PHP_BIN}" artisan optimize:clear --no-ansi >/dev/null 2>&1 || true
fi
EOF
)
        run_target_cmd "${env_name}" "${restore_cmd}" || true
        finished_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
        record_history "${release_id}" "${module}" "${release_branch}" "${release_commit}" "${env_name}" "${started_at}" "${finished_at}" "failed_health_restored" "module:${module}" "${db_backup}" "failed" "Health check failed; previous code symlink restored"
        die "Deployment to '${env_name}' failed health checks. Previous symlink restored; DB backup preserved at ${db_backup}."
    fi

    finished_at="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
    record_history "${release_id}" "${module}" "${release_branch}" "${release_commit}" "${env_name}" "${started_at}" "${finished_at}" "success" "module:${module}" "${db_backup}" "passed" ""
    log_info "Deployment to '${env_name}' completed successfully (release: ${release_id})."
}
