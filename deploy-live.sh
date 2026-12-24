#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Maarto - Live VPS Deployment Script (AWS Linux)
# ==============================================================================
# Usage:
#   /var/www/maarto/deploy-live.sh
#
# Optional environment overrides:
#   BACKUP_DIR=/var/backups/maarto
#   WEB_GROUP=www-data
#   PHP_BIN=php
#   COMPOSER_BIN=composer
#   HEALTH_URL=https://your-domain.com/up
# ==============================================================================

APP_DIR="/var/www/maarto"
EXPECTED_BRANCH="main"
EXPECTED_REMOTE="origin"
EXPECTED_REPO_SLUG="vamsidasarik3/maarto"

BACKUP_DIR="${BACKUP_DIR:-/home/maartouser/web/staging.maarto.com/backups/maarto}"
LOG_FILE="${APP_DIR}/storage/logs/deployments.log"
LOCK_FILE="/tmp/maarto-deploy-live.lock"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
HEALTH_URL="${HEALTH_URL:-}"
WEB_GROUP="${WEB_GROUP:-}"

TIMESTAMP="$(date '+%Y%m%d-%H%M%S')"
DB_BACKUP_FILE=""
PREV_COMMIT=""
DEPLOYED_COMMIT=""
ENV_HASH_BEFORE=""
CODE_PULLED=0
MIGRATION_STARTED=0

# Ensure log directory exists before writing logs
mkdir -p "${APP_DIR}/storage/logs"

log() {
    local level="$1"
    shift
    local msg="$*"
    local ts
    ts="$(date '+%Y-%m-%d %H:%M:%S')"
    printf '[%s] [%s] %s\n' "$ts" "$level" "$msg" | tee -a "$LOG_FILE"
}

info()    { log "INFO" "$*"; }
warn()    { log "WARN" "$*"; }
success() { log "OK" "$*"; }
error()   { log "ERROR" "$*" >&2; }

print_rollback_instructions() {
    cat <<EOF | tee -a "$LOG_FILE" >&2

--------------------------------------------------------------------
ROLLBACK INSTRUCTIONS (Run manually only after reviewing the error)
--------------------------------------------------------------------
1. Restore previous code commit (do NOT delete live .env or storage/):
   cd ${APP_DIR}
   git checkout ${EXPECTED_BRANCH}
   git reset --hard ${PREV_COMMIT:-<PREVIOUS_COMMIT>}
   ${COMPOSER_BIN} install --no-dev --optimize-autoloader --no-interaction
   ${PHP_BIN} artisan optimize:clear
   ${PHP_BIN} artisan config:cache
   ${PHP_BIN} artisan route:cache
   ${PHP_BIN} artisan view:cache

2. Restore the database backup ONLY if a migration altered/broke data:
   Backup file: ${DB_BACKUP_FILE:-<NO_BACKUP_CREATED>}
EOF
    if [[ -n "$DB_BACKUP_FILE" && -f "$DB_BACKUP_FILE" ]]; then
        cat <<EOF | tee -a "$LOG_FILE" >&2
   Example MySQL restore (verify DB credentials first):
     gunzip -c "${DB_BACKUP_FILE}" | mysql -h <DB_HOST> -P <DB_PORT> -u <DB_USER> -p <DB_DATABASE>
EOF
    fi
    cat <<EOF | tee -a "$LOG_FILE" >&2

   NEVER run: php artisan migrate:fresh, php artisan db:wipe, or import a local dev database.
--------------------------------------------------------------------
EOF
}

on_error() {
    local exit_code=$?
    local line_no=$1
    error "Deployment FAILED at line ${line_no} (exit code ${exit_code})."
    if [[ "$CODE_PULLED" -eq 1 || "$MIGRATION_STARTED" -eq 1 ]]; then
        print_rollback_instructions
    fi
    exit "$exit_code"
}
trap 'on_error $LINENO' ERR

die() {
    error "$1"
    if [[ "$CODE_PULLED" -eq 1 || "$MIGRATION_STARTED" -eq 1 ]]; then
        print_rollback_instructions
    fi
    exit 1
}

# Prevent concurrent deployments
if command -v flock >/dev/null 2>&1; then
    exec 9>"$LOCK_FILE"
    flock -n 9 || die "Another deployment is already running (lock: $LOCK_FILE)."
fi

info "===================================================================="
info "Starting Maarto live deployment (${TIMESTAMP})"
info "===================================================================="

# 1. Navigate to /var/www/maarto and verify working directory
[[ -d "$APP_DIR" ]] || die "Application directory '$APP_DIR' does not exist."
cd "$APP_DIR"

ACTUAL_DIR="$(pwd -P)"
EXPECTED_REAL_DIR="$(realpath "$APP_DIR" 2>/dev/null || echo "$APP_DIR")"
if [[ "$ACTUAL_DIR" != "$EXPECTED_REAL_DIR" ]]; then
    die "Working directory mismatch: expected '$EXPECTED_REAL_DIR', got '$ACTUAL_DIR'."
fi

[[ -f "artisan" ]] || die "artisan not found in $APP_DIR."
[[ -f "composer.json" ]] || die "composer.json not found in $APP_DIR."
[[ -f ".env" ]] || die "Live .env file not found in $APP_DIR. Aborting without changes."
[[ -d ".git" ]] || die ".git directory not found in $APP_DIR."

info "Verified project directory: $ACTUAL_DIR"

# Verify required CLI tools
command -v git >/dev/null 2>&1 || die "git is not installed."
command -v "$PHP_BIN" >/dev/null 2>&1 || die "PHP binary '$PHP_BIN' not found."
command -v "$COMPOSER_BIN" >/dev/null 2>&1 || die "Composer binary '$COMPOSER_BIN' not found."

# Record live .env checksum to prove it is never overwritten
if command -v sha256sum >/dev/null 2>&1; then
    ENV_HASH_BEFORE="$(sha256sum .env | awk '{print $1}')"
fi

# 2. Verify Git repository & current branch
REMOTE_URL="$(git remote get-url "$EXPECTED_REMOTE" 2>/dev/null || true)"
[[ -n "$REMOTE_URL" ]] || die "Git remote '$EXPECTED_REMOTE' is not configured."
if [[ "$REMOTE_URL" != *"$EXPECTED_REPO_SLUG"* ]]; then
    die "Unexpected remote URL '$REMOTE_URL'. Expected repository containing '$EXPECTED_REPO_SLUG'."
fi

CURRENT_BRANCH="$(git branch --show-current)"
if [[ "$CURRENT_BRANCH" != "$EXPECTED_BRANCH" ]]; then
    die "Server is on branch '$CURRENT_BRANCH', expected '$EXPECTED_BRANCH'."
fi

PREV_COMMIT="$(git rev-parse HEAD)"
PREV_SHORT="$(git rev-parse --short HEAD)"
info "Remote URL     : $REMOTE_URL"
info "Current branch : $CURRENT_BRANCH ($PREV_SHORT)"

# 3. Stop safely if there are local uncommitted changes
UNCOMMITTED="$(git status --porcelain)"
if [[ -n "$UNCOMMITTED" ]]; then
    error "Local uncommitted changes detected in $APP_DIR:"
    printf '%s\n' "$UNCOMMITTED" | tee -a "$LOG_FILE" >&2
    die "Deployment stopped safely to avoid overwriting local server changes."
fi
info "Working tree is clean."

# 4. Fetch latest changes from origin/main
info "Fetching latest changes from ${EXPECTED_REMOTE}/${EXPECTED_BRANCH}..."
git fetch "$EXPECTED_REMOTE" "$EXPECTED_BRANCH"

REMOTE_COMMIT="$(git rev-parse "${EXPECTED_REMOTE}/${EXPECTED_BRANCH}")"
REMOTE_SHORT="$(git rev-parse --short "${EXPECTED_REMOTE}/${EXPECTED_BRANCH}")"

# 5. Identify incoming commits
if [[ "$PREV_COMMIT" == "$REMOTE_COMMIT" ]]; then
    success "No new commits on ${EXPECTED_REMOTE}/${EXPECTED_BRANCH}. Already at ${PREV_SHORT}."
    exit 0
fi

info "Incoming commits (${PREV_SHORT}..${REMOTE_SHORT}):"
git log --oneline "${PREV_COMMIT}..${REMOTE_COMMIT}" | tee -a "$LOG_FILE"

INCOMING_MIGRATIONS="$(git diff --name-only "${PREV_COMMIT}..${REMOTE_COMMIT}" -- database/migrations/ || true)"
if [[ -n "$INCOMING_MIGRATIONS" ]]; then
    info "Incoming migration files:"
    printf '%s\n' "$INCOMING_MIGRATIONS" | sed 's/^/  + /' | tee -a "$LOG_FILE"
else
    info "No new migration files in incoming commits."
fi

# 6. Validate backup directory is OUTSIDE the public web directory and app dir
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR" 2>/dev/null || true

BACKUP_REAL_DIR="$(realpath "$BACKUP_DIR" 2>/dev/null || echo "$BACKUP_DIR")"
PUBLIC_REAL_DIR="$(realpath "${APP_DIR}/public" 2>/dev/null || echo "${APP_DIR}/public")"
if [[ "$BACKUP_REAL_DIR" == "$PUBLIC_REAL_DIR"* || "$BACKUP_REAL_DIR" == "$ACTUAL_DIR"* ]]; then
    die "BACKUP_DIR ('$BACKUP_REAL_DIR') must be outside '$ACTUAL_DIR' and its public web directory."
fi

# 7. Read live DB connection values from .env safely (without printing secrets)
read_env_var() {
    local key="$1"
    "$PHP_BIN" -r '
        $key = $argv[1];
        $lines = @file(".env", FILE_IGNORE_NEW_LINES);
        if ($lines === false) { exit(1); }
        $value = "";
        foreach ($lines as $line) {
            $trim = ltrim($line);
            if ($trim === "" || $trim[0] === "#") { continue; }
            if (!str_contains($trim, "=")) { continue; }
            [$k, $v] = explode("=", $trim, 2);
            if (trim($k) !== $key) { continue; }
            $v = trim($v);
            if (strlen($v) >= 2 && (($v[0] === "\"" && str_ends_with($v, "\"")) || ($v[0] === "\x27" && str_ends_with($v, "\x27")))) {
                $v = substr($v, 1, -1);
            }
            $value = $v;
        }
        echo $value;
    ' "$key"
}

DB_CONNECTION="$(read_env_var DB_CONNECTION)"
DB_CONNECTION="${DB_CONNECTION:-mysql}"
DB_HOST="$(read_env_var DB_HOST)"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="$(read_env_var DB_PORT)"
DB_DATABASE="$(read_env_var DB_DATABASE)"
DB_USERNAME="$(read_env_var DB_USERNAME)"
DB_PASSWORD="$(read_env_var DB_PASSWORD)"
DB_SOCKET="$(read_env_var DB_SOCKET)"
APP_URL_ENV="$(read_env_var APP_URL)"

[[ -n "$DB_DATABASE" ]] || die "DB_DATABASE is empty in live .env. Cannot create backup."

# 8. Create timestamped database backup BEFORE pulling/migrating
info "Creating pre-deployment database backup (driver: ${DB_CONNECTION}, db: ${DB_DATABASE})..."

case "$DB_CONNECTION" in
    mysql|mariadb)
        DB_PORT="${DB_PORT:-3306}"
        DUMP_BIN=""
        if command -v mysqldump >/dev/null 2>&1; then
            DUMP_BIN="mysqldump"
        elif command -v mariadb-dump >/dev/null 2>&1; then
            DUMP_BIN="mariadb-dump"
        else
            die "Neither mysqldump nor mariadb-dump is installed on the VPS."
        fi
        command -v gzip >/dev/null 2>&1 || die "gzip is not installed on the VPS."

        DB_BACKUP_FILE="${BACKUP_DIR}/maarto-${DB_DATABASE}-${TIMESTAMP}.sql.gz"
        MYSQL_CNF="$(mktemp)"
        chmod 600 "$MYSQL_CNF"
        trap 'rm -f "$MYSQL_CNF"; on_error $LINENO' ERR
        trap 'rm -f "$MYSQL_CNF"' EXIT

        # Write credentials to a mode-600 temp file so passwords never appear in ps/logs
        _escape_mysql_val() {
            local v="$1"
            v="${v//\\/\\\\}"
            v="${v//\"/\\\"}"
            printf '%s' "$v"
        }
        {
            echo "[client]"
            printf 'user="%s"\n' "$(_escape_mysql_val "$DB_USERNAME")"
            printf 'password="%s"\n' "$(_escape_mysql_val "$DB_PASSWORD")"
            if [[ -n "$DB_SOCKET" ]]; then
                printf 'socket="%s"\n' "$(_escape_mysql_val "$DB_SOCKET")"
            else
                printf 'host="%s"\n' "$(_escape_mysql_val "$DB_HOST")"
                printf 'port=%s\n' "$DB_PORT"
            fi
        } > "$MYSQL_CNF"

        "$DUMP_BIN" \
            --defaults-extra-file="$MYSQL_CNF" \
            --single-transaction \
            --quick \
            --routines \
            --triggers \
            --no-tablespaces \
            "$DB_DATABASE" | gzip -c > "$DB_BACKUP_FILE"

        rm -f "$MYSQL_CNF"
        trap 'on_error $LINENO' ERR
        trap - EXIT

        chmod 600 "$DB_BACKUP_FILE"
        [[ -s "$DB_BACKUP_FILE" ]] || die "Database backup file is empty: $DB_BACKUP_FILE"
        gzip -t "$DB_BACKUP_FILE" || die "Database backup gzip integrity check failed: $DB_BACKUP_FILE"
        ;;
    pgsql)
        DB_PORT="${DB_PORT:-5432}"
        command -v pg_dump >/dev/null 2>&1 || die "pg_dump is not installed on the VPS."
        command -v gzip >/dev/null 2>&1 || die "gzip is not installed on the VPS."
        DB_BACKUP_FILE="${BACKUP_DIR}/maarto-${DB_DATABASE}-${TIMESTAMP}.sql.gz"
        PGPASSWORD="$DB_PASSWORD" pg_dump \
            -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" \
            --no-owner --no-privileges | gzip -c > "$DB_BACKUP_FILE"
        chmod 600 "$DB_BACKUP_FILE"
        [[ -s "$DB_BACKUP_FILE" ]] || die "Database backup file is empty: $DB_BACKUP_FILE"
        gzip -t "$DB_BACKUP_FILE" || die "Database backup gzip integrity check failed: $DB_BACKUP_FILE"
        ;;
    sqlite)
        command -v gzip >/dev/null 2>&1 || die "gzip is not installed on the VPS."
        [[ -f "$DB_DATABASE" ]] || die "SQLite database file not found: $DB_DATABASE"
        DB_BACKUP_FILE="${BACKUP_DIR}/maarto-sqlite-${TIMESTAMP}.sqlite.gz"
        gzip -c "$DB_DATABASE" > "$DB_BACKUP_FILE"
        chmod 600 "$DB_BACKUP_FILE"
        [[ -s "$DB_BACKUP_FILE" ]] || die "SQLite backup file is empty: $DB_BACKUP_FILE"
        gzip -t "$DB_BACKUP_FILE" || die "SQLite backup gzip integrity check failed: $DB_BACKUP_FILE"
        ;;
    *)
        die "Unsupported DB_CONNECTION '$DB_CONNECTION' for automated backup. Stopping safely."
        ;;
esac

BACKUP_SIZE="$(du -h "$DB_BACKUP_FILE" | awk '{print $1}')"
success "Database backup verified: ${DB_BACKUP_FILE} (${BACKUP_SIZE})"

# 9. Pull latest main branch (fast-forward only; never reset --hard)
info "Pulling latest ${EXPECTED_REMOTE}/${EXPECTED_BRANCH} (fast-forward only)..."
git pull --ff-only "$EXPECTED_REMOTE" "$EXPECTED_BRANCH"
CODE_PULLED=1
DEPLOYED_COMMIT="$(git rev-parse HEAD)"
DEPLOYED_SHORT="$(git rev-parse --short HEAD)"

# Verify live .env was NOT altered
if [[ -n "$ENV_HASH_BEFORE" ]]; then
    ENV_HASH_AFTER="$(sha256sum .env | awk '{print $1}')"
    [[ "$ENV_HASH_BEFORE" == "$ENV_HASH_AFTER" ]] || die "CRITICAL: Live .env checksum changed unexpectedly!"
fi

# 10. Install production Composer dependencies
info "Running composer install --no-dev --optimize-autoloader..."
"$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction --prefer-dist 2>&1 | tee -a "$LOG_FILE"

# Ensure public/storage symlink exists without modifying existing uploaded files
if [[ ! -L "public/storage" && ! -e "public/storage" ]]; then
    info "Creating missing public/storage symlink..."
    "$PHP_BIN" artisan storage:link --no-ansi 2>&1 | tee -a "$LOG_FILE"
fi

# 11. Run pending database migrations safely (NEVER migrate:fresh / db:wipe)
info "Checking pending migrations before running migrate --force..."
"$PHP_BIN" artisan migrate:status --no-ansi 2>&1 | tee -a "$LOG_FILE" || true

MIGRATION_STARTED=1
info "Running php artisan migrate --force..."
"$PHP_BIN" artisan migrate --force --no-ansi 2>&1 | tee -a "$LOG_FILE"

# 12. Clear and rebuild Laravel caches
info "Clearing and rebuilding Laravel caches..."
"$PHP_BIN" artisan optimize:clear --no-ansi 2>&1 | tee -a "$LOG_FILE"
"$PHP_BIN" artisan config:cache --no-ansi 2>&1 | tee -a "$LOG_FILE"
"$PHP_BIN" artisan route:cache --no-ansi 2>&1 | tee -a "$LOG_FILE"
"$PHP_BIN" artisan view:cache --no-ansi 2>&1 | tee -a "$LOG_FILE"

# Gracefully signal any queue worker to pick up new code (safe if no worker runs)
"$PHP_BIN" artisan queue:restart --no-ansi >/dev/null 2>&1 || true

# 13. Ensure storage and bootstrap/cache permissions remain correct
info "Verifying permissions for storage/ and bootstrap/cache/..."
if [[ -z "$WEB_GROUP" ]]; then
    if getent group www-data >/dev/null 2>&1; then
        WEB_GROUP="www-data"
    elif getent group apache >/dev/null 2>&1; then
        WEB_GROUP="apache"
    elif getent group nginx >/dev/null 2>&1; then
        WEB_GROUP="nginx"
    fi
fi

mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

if [[ -n "$WEB_GROUP" ]]; then
    if [[ "$(id -u)" -eq 0 ]]; then
        chgrp -R "$WEB_GROUP" storage bootstrap/cache
    elif command -v sudo >/dev/null 2>&1 && sudo -n true 2>/dev/null; then
        sudo -n chgrp -R "$WEB_GROUP" storage bootstrap/cache || warn "Could not chgrp storage/bootstrap/cache to $WEB_GROUP (continuing)."
    else
        chgrp -R "$WEB_GROUP" storage bootstrap/cache 2>/dev/null || warn "Run as root/sudo if web group '$WEB_GROUP' needs group ownership on storage/ and bootstrap/cache/."
    fi
fi

chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || warn "Some files inside storage/ or bootstrap/cache/ could not be chmod'd by $(whoami); verify ownership."
find storage bootstrap/cache -type d -exec chmod g+s {} + 2>/dev/null || true

# 14. Verify Laravel application health
info "Verifying Laravel application health..."
LARAVEL_VERSION="$("$PHP_BIN" artisan --version --no-ansi)"
info "Framework: $LARAVEL_VERSION"

"$PHP_BIN" -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Illuminate\Support\Facades\DB::connection()->getPdo();
    echo "Database connection check: OK\n";
' | tee -a "$LOG_FILE"

CHECK_URL="${HEALTH_URL:-}"
if [[ -z "$CHECK_URL" && -n "$APP_URL_ENV" ]]; then
    CHECK_URL="${APP_URL_ENV%/}/up"
fi

if [[ -n "$CHECK_URL" ]] && command -v curl >/dev/null 2>&1; then
    HTTP_CODE="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 10 "$CHECK_URL" || echo "000")"
    if [[ "$HTTP_CODE" =~ ^2[0-9]{2}$|^3[0-9]{2}$ ]]; then
        success "HTTP health check passed: ${CHECK_URL} (HTTP ${HTTP_CODE})"
    elif [[ "$HTTP_CODE" == "000" ]]; then
        warn "HTTP health check could not reach ${CHECK_URL} from inside VPS (check DNS/firewall/TLS). Laravel bootstrap and DB passed."
    else
        die "HTTP health check failed: ${CHECK_URL} returned HTTP ${HTTP_CODE}."
    fi
else
    warn "Skipping HTTP health check (no HEALTH_URL/APP_URL or curl unavailable)."
fi

# 15. Report deployed commit and migration status
echo ""
info "Final migration status:"
"$PHP_BIN" artisan migrate:status --no-ansi 2>&1 | tee -a "$LOG_FILE"

echo ""
success "===================================================================="
success "Maarto live deployment SUCCEEDED!"
success "Previous commit : ${PREV_SHORT}"
success "Deployed commit : ${DEPLOYED_SHORT} - $(git log -1 --pretty=%s)"
success "Database backup : ${DB_BACKUP_FILE} (${BACKUP_SIZE})"
success "Deployment log  : ${LOG_FILE}"
success "===================================================================="
print_rollback_instructions
