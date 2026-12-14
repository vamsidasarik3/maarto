#!/usr/bin/env bash
set -euo pipefail

# Resolve repository root cleanly
DEPLOY_ROOT="${DEPLOY_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
DEPLOY_CONFIG_FILE="${DEPLOY_CONFIG_FILE:-${DEPLOY_ROOT}/config/deploy.env}"
DEPLOY_STATE_DIR="${DEPLOY_STATE_DIR:-${DEPLOY_ROOT}/.deploy}"
DEPLOY_LOG_FILE="${DEPLOY_LOG_FILE:-${DEPLOY_ROOT}/storage/logs/deployments.log}"
DEPLOY_HISTORY_FILE="${DEPLOY_HISTORY_FILE:-${DEPLOY_STATE_DIR}/history.jsonl}"

# Load optional deploy.env without failing if absent
if [[ -f "${DEPLOY_CONFIG_FILE}" ]]; then
    # shellcheck disable=SC1090
    source "${DEPLOY_CONFIG_FILE}"
fi

DEPLOY_GIT_REMOTE="${DEPLOY_GIT_REMOTE:-origin}"
DEPLOY_PRODUCTION_BRANCH="${DEPLOY_PRODUCTION_BRANCH:-main}"
DEPLOY_DEVELOP_BRANCH="${DEPLOY_DEVELOP_BRANCH:-develop}"
DEPLOY_TRANSPORT="${DEPLOY_TRANSPORT:-ssh}"
DEPLOY_SSH_KEY="${DEPLOY_SSH_KEY:-${HOME}/.ssh/maarto_deploy_ed25519}"
DEPLOY_SSH_KNOWN_HOSTS="${DEPLOY_SSH_KNOWN_HOSTS:-${HOME}/.ssh/known_hosts}"

DEPLOY_STAGING_HOST="${DEPLOY_STAGING_HOST:-}"
DEPLOY_STAGING_USER="${DEPLOY_STAGING_USER:-deploy}"
DEPLOY_STAGING_PORT="${DEPLOY_STAGING_PORT:-22}"
DEPLOY_STAGING_PATH="${DEPLOY_STAGING_PATH:-/var/www/maarto-staging}"
DEPLOY_STAGING_URL="${DEPLOY_STAGING_URL:-https://staging.maarto.example}"

DEPLOY_PRODUCTION_HOST="${DEPLOY_PRODUCTION_HOST:-}"
DEPLOY_PRODUCTION_USER="${DEPLOY_PRODUCTION_USER:-deploy}"
DEPLOY_PRODUCTION_PORT="${DEPLOY_PRODUCTION_PORT:-22}"
DEPLOY_PRODUCTION_PATH="${DEPLOY_PRODUCTION_PATH:-/var/www/maarto}"
DEPLOY_PRODUCTION_URL="${DEPLOY_PRODUCTION_URL:-http://abhi.vkrishna.in:8084}"

DEPLOY_KEEP_RELEASES="${DEPLOY_KEEP_RELEASES:-5}"
DEPLOY_KEEP_BACKUPS="${DEPLOY_KEEP_BACKUPS:-10}"
DEPLOY_PHP_BIN="${DEPLOY_PHP_BIN:-php}"
DEPLOY_COMPOSER_BIN="${DEPLOY_COMPOSER_BIN:-composer}"

mkdir -p "${DEPLOY_STATE_DIR}" "$(dirname "${DEPLOY_LOG_FILE}")"

log_info() {
    local msg="$1"
    local ts
    ts="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
    printf '[%s] [INFO] %s\n' "${ts}" "${msg}" | tee -a "${DEPLOY_LOG_FILE}" >&2
}

log_warn() {
    local msg="$1"
    local ts
    ts="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
    printf '[%s] [WARN] %s\n' "${ts}" "${msg}" | tee -a "${DEPLOY_LOG_FILE}" >&2
}

log_error() {
    local msg="$1"
    local ts
    ts="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
    printf '[%s] [ERROR] %s\n' "${ts}" "${msg}" | tee -a "${DEPLOY_LOG_FILE}" >&2
}

die() {
    log_error "$1"
    exit 1
}

validate_identifier() {
    local val="$1"
    local label="${2:-identifier}"
    if [[ ! "${val}" =~ ^[a-z0-9][a-z0-9_-]*$ ]]; then
        die "Invalid ${label}: '${val}'. Only lowercase letters, numbers, hyphens, and underscores are allowed."
    fi
}

validate_environment() {
    local env_name="$1"
    if [[ "${env_name}" != "staging" && "${env_name}" != "production" ]]; then
        die "Invalid environment '${env_name}'. Must be 'staging' or 'production'."
    fi
}

env_path_for() {
    local env_name="$1"
    validate_environment "${env_name}"
    if [[ "${env_name}" == "staging" ]]; then
        printf '%s' "${DEPLOY_STAGING_PATH}"
    else
        printf '%s' "${DEPLOY_PRODUCTION_PATH}"
    fi
}

env_url_for() {
    local env_name="$1"
    validate_environment "${env_name}"
    if [[ "${env_name}" == "staging" ]]; then
        printf '%s' "${DEPLOY_STAGING_URL}"
    else
        printf '%s' "${DEPLOY_PRODUCTION_URL}"
    fi
}

php_path() {
    local p="$1"
    if command -v cygpath >/dev/null 2>&1; then
        cygpath -m "${p}"
    else
        printf '%s' "${p}"
    fi
}

record_history() {
    local release_id="$1"
    local module="$2"
    local branch="$3"
    local commit_hash="$4"
    local env_name="$5"
    local started_at="$6"
    local finished_at="$7"
    local status="$8"
    local migrations_note="${9:-}"
    local backup_note="${10:-}"
    local health_note="${11:-}"
    local error_note="${12:-}"

    local history_win_path
    history_win_path="$(php_path "${DEPLOY_HISTORY_FILE}")"

    "${DEPLOY_PHP_BIN}" -r '
        $row = [
            "release_id" => $argv[1],
            "module" => $argv[2],
            "branch" => $argv[3],
            "commit" => $argv[4],
            "environment" => $argv[5],
            "started_at" => $argv[6],
            "finished_at" => $argv[7],
            "status" => $argv[8],
            "migrations" => $argv[9],
            "backups" => $argv[10],
            "health_check" => $argv[11],
            "error" => $argv[12],
        ];
        file_put_contents($argv[13], json_encode($row, JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);
    ' "${release_id}" "${module}" "${branch}" "${commit_hash}" "${env_name}" \
      "${started_at}" "${finished_at}" "${status}" "${migrations_note}" \
      "${backup_note}" "${health_note}" "${error_note}" "${history_win_path}"
}

run_target_cmd() {
    local env_name="$1"
    local cmd="$2"
    validate_environment "${env_name}"

    if [[ "${DEPLOY_TRANSPORT}" == "local" ]]; then
        bash -c "${cmd}"
        return $?
    fi

    local host user port
    if [[ "${env_name}" == "staging" ]]; then
        host="${DEPLOY_STAGING_HOST}"
        user="${DEPLOY_STAGING_USER}"
        port="${DEPLOY_STAGING_PORT}"
    else
        host="${DEPLOY_PRODUCTION_HOST}"
        user="${DEPLOY_PRODUCTION_USER}"
        port="${DEPLOY_PRODUCTION_PORT}"
    fi

    [[ -n "${host}" ]] || die "SSH host is not configured for environment '${env_name}'."
    [[ -f "${DEPLOY_SSH_KEY}" ]] || die "SSH private key not found: ${DEPLOY_SSH_KEY}"

    ssh -i "${DEPLOY_SSH_KEY}" \
        -p "${port}" \
        -o BatchMode=yes \
        -o StrictHostKeyChecking=yes \
        -o UserKnownHostsFile="${DEPLOY_SSH_KNOWN_HOSTS}" \
        "${user}@${host}" "${cmd}"
}
