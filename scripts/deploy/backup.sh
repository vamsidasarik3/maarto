#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy/common.sh
source "${SCRIPT_DIR}/common.sh"

# Create database, code, and configuration backups before deploying to an environment.
# Usage: backup.sh <staging|production> <timestamp>
create_environment_backup() {
    local env_name="$1"
    local ts="$2"
    validate_environment "${env_name}"

    local base_path
    base_path="$(env_path_for "${env_name}")"

    local db_backup="${base_path}/backups/database/${env_name}-${ts}.sql.gz"
    local app_backup="${base_path}/backups/application/${env_name}-${ts}.tar.gz"
    local cfg_backup="${base_path}/backups/config/${env_name}-${ts}.env"

    log_info "Creating pre-deployment backups for '${env_name}'..."

    local remote_script
    remote_script=$(cat <<EOF
set -euo pipefail
mkdir -p "${base_path}/backups/database" "${base_path}/backups/application" "${base_path}/backups/config"

# 1. Config backup (shared/.env)
if [[ -f "${base_path}/shared/.env" ]]; then
    cp "${base_path}/shared/.env" "${cfg_backup}"
    chmod 600 "${cfg_backup}"
fi

# 2. Application code backup (current release if present)
if [[ -L "${base_path}/current" && -d "${base_path}/current" ]]; then
    tar -czf "${app_backup}" -C "${base_path}" "current" --dereference --exclude="current/storage/*" --exclude="current/vendor/*" 2>/dev/null || tar -czf "${app_backup}" -C "${base_path}" "current"
fi

# 3. Database backup (never hardcode credentials; read from shared/.env or optional mock hook)
if [[ -n "\${DEPLOY_DB_BACKUP_CMD:-}" ]]; then
    eval "\${DEPLOY_DB_BACKUP_CMD}" | gzip -c > "${db_backup}"
elif [[ -f "${base_path}/shared/.env" ]]; then
    DB_CONN=\$(grep -E '^DB_CONNECTION=' "${base_path}/shared/.env" | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
    if [[ "\${DB_CONN}" == "sqlite" ]]; then
        DB_FILE=\$(grep -E '^DB_DATABASE=' "${base_path}/shared/.env" | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
        [[ -f "\${DB_FILE}" ]] || { echo "SQLite database file missing: \${DB_FILE}" >&2; exit 1; }
        gzip -c "\${DB_FILE}" > "${db_backup}"
    else
        DB_HOST=\$(grep -E '^DB_HOST=' "${base_path}/shared/.env" | cut -d= -f2- | tr -d '"' | tr -d "'" || echo "127.0.0.1")
        DB_PORT=\$(grep -E '^DB_PORT=' "${base_path}/shared/.env" | cut -d= -f2- | tr -d '"' | tr -d "'" || echo "3306")
        DB_NAME=\$(grep -E '^DB_DATABASE=' "${base_path}/shared/.env" | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
        DB_USER=\$(grep -E '^DB_USERNAME=' "${base_path}/shared/.env" | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
        DB_PASS=\$(grep -E '^DB_PASSWORD=' "${base_path}/shared/.env" | cut -d= -f2- | tr -d '"' | tr -d "'" || true)
        [[ -n "\${DB_NAME}" && -n "\${DB_USER}" ]] || { echo "Missing DB credentials in shared/.env" >&2; exit 1; }
        MYSQL_PWD="\${DB_PASS}" mysqldump --single-transaction --quick -h "\${DB_HOST}" -P "\${DB_PORT}" -u "\${DB_USER}" "\${DB_NAME}" | gzip -c > "${db_backup}"
    fi
else
    echo "Cannot run database backup: ${base_path}/shared/.env not found." >&2
    exit 1
fi

# Verify non-empty database backup
if [[ ! -s "${db_backup}" ]]; then
    echo "Database backup is empty or failed: ${db_backup}" >&2
    exit 1
fi

# Verify gzip stream contains actual data (not an empty gzip header)
if [[ \$(gzip -dc "${db_backup}" | wc -c) -eq 0 ]]; then
    echo "Database backup decompressed to 0 bytes: ${db_backup}" >&2
    exit 1
fi

# Retention cleanup (never delete the newest backup)
KEEP="${DEPLOY_KEEP_BACKUPS}"
if [[ "\${KEEP}" -lt 1 ]]; then KEEP=1; fi
ls -1t "${base_path}/backups/database/"*.sql.gz 2>/dev/null | tail -n +\$((KEEP + 1)) | xargs -r rm -f
ls -1t "${base_path}/backups/application/"*.tar.gz 2>/dev/null | tail -n +\$((KEEP + 1)) | xargs -r rm -f
EOF
)

    if ! run_target_cmd "${env_name}" "${remote_script}"; then
        die "Pre-deployment backup failed for '${env_name}'. Deployment stopped."
    fi

    log_info "Backup completed: ${db_backup}"
    printf '%s|%s\n' "${db_backup}" "${app_backup}"
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    [[ $# -ge 2 ]] || die "Usage: $0 <staging|production> <timestamp>"
    create_environment_backup "$1" "$2"
fi
