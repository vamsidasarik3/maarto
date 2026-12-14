#!/usr/bin/env bash
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TMP_BASE="$(mktemp -d)"
trap 'rm -rf "${TMP_BASE}"' EXIT

PASS_COUNT=0
FAIL_COUNT=0

assert_pass() {
    PASS_COUNT=$((PASS_COUNT + 1))
    echo "[PASS] $1"
}

assert_fail() {
    FAIL_COUNT=$((FAIL_COUNT + 1))
    echo "[FAIL] $1" >&2
    if [[ -f "${WORK_REPO}/storage/logs/deployments.log" ]]; then
        tail -n 12 "${WORK_REPO}/storage/logs/deployments.log" >&2 || true
    fi
}

# Create isolated bare remote & working clone with minimal Laravel-like structure + real config/scripts
BARE_REPO="${TMP_BASE}/remote.git"
WORK_REPO="${TMP_BASE}/work"
STAGING_DIR="${TMP_BASE}/staging"
PROD_DIR="${TMP_BASE}/production"

git init --bare "${BARE_REPO}" >/dev/null 2>&1
mkdir -p "${WORK_REPO}"
git clone "${BARE_REPO}" "${WORK_REPO}" >/dev/null 2>&1

cd "${WORK_REPO}"
git config user.email "ci@maarto.local"
git config user.name "Maarto CI"

mkdir -p config scripts/deploy storage/logs storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache public database/migrations

cp "${PROJECT_ROOT}/deploy.sh" "${WORK_REPO}/deploy.sh"
cp "${PROJECT_ROOT}/scripts/deploy/"*.sh "${WORK_REPO}/scripts/deploy/"
cp "${PROJECT_ROOT}/config/deployment-modules.php" "${WORK_REPO}/config/deployment-modules.php"

# Lightweight artisan mock for isolated shell testing of all 14 scenarios
cat > "${WORK_REPO}/artisan" <<'ARTISAN_EOF'
<?php
$cmd = $argv[1] ?? '';
if ($cmd === 'deploy:modules') {
    $action = $argv[2] ?? 'list';
    $mod = $argv[3] ?? '';
    $mods = [
        'authentication' => ['module' => 'authentication', 'name' => 'Authentication', 'branch' => 'feature/authentication', 'dependencies' => [], 'migrations' => ['database/migrations/2026_01_01_auth.php'], 'test_commands' => [], 'required_services' => ['mysql']],
        'user-management' => ['module' => 'user-management', 'name' => 'User Management', 'branch' => 'feature/user-management', 'dependencies' => ['authentication'], 'migrations' => [], 'test_commands' => [], 'required_services' => ['mysql']],
    ];
    if ($action === 'list') { echo "authentication\n"; exit(0); }
    if ($action === 'validate') {
        if ($mod === 'missing-dep') { fwrite(STDERR, "Missing dependency 'missing'\n"); exit(1); }
        if (!isset($mods[$mod])) { fwrite(STDERR, "Unknown module '{$mod}'\n"); exit(1); }
        echo json_encode($mods[$mod]);
        exit(0);
    }
}
if ($cmd === 'deploy:migrate-module') {
    $mod = $argv[2] ?? '';
    file_put_contents(getcwd() . '/migrated_module.txt', $mod);
    echo "Migrated ONLY {$mod}\n";
    exit(0);
}
if ($cmd === 'deploy:health-check') {
    if (getenv('MOCK_HEALTH_FAIL') === '1') {
        fwrite(STDERR, "Mock health check failure\n");
        exit(1);
    }
    echo "Health check passed.\n";
    exit(0);
}
exit(0);
ARTISAN_EOF

echo "<?php echo 'ok';" > "${WORK_REPO}/public/index.php"
echo "<?php // auth migration" > "${WORK_REPO}/database/migrations/2026_01_01_auth.php"
echo -e ".deploy/\nbackups/\nstorage/logs/*.log\nconfig/deploy.env\nmigrated_module.txt" > "${WORK_REPO}/.gitignore"

git checkout -b main >/dev/null 2>&1
git add -A
git commit -m "Initial main" >/dev/null 2>&1
git push -u origin main >/dev/null 2>&1

# Create feature/authentication branch
git checkout -b feature/authentication >/dev/null 2>&1
echo "<?php // auth feature" > "${WORK_REPO}/auth_feature.php"
git add auth_feature.php
git commit -m "Auth feature" >/dev/null 2>&1
git push -u origin feature/authentication >/dev/null 2>&1

# Create conflicting branch for merge conflict test
git checkout main >/dev/null 2>&1
git checkout -b feature/user-management >/dev/null 2>&1
echo "conflict-branch" > "${WORK_REPO}/shared.txt"
git add shared.txt
git commit -m "Branch shared.txt" >/dev/null 2>&1
git push -u origin feature/user-management >/dev/null 2>&1

git checkout main >/dev/null 2>&1
echo "conflict-main" > "${WORK_REPO}/shared.txt"
git add shared.txt
git commit -m "Main shared.txt" >/dev/null 2>&1
git push origin main >/dev/null 2>&1

# Prepare staging & production shared dirs
for dir in "${STAGING_DIR}" "${PROD_DIR}"; do
    mkdir -p "${dir}/shared/storage/app/public" "${dir}/shared/storage/framework/cache" "${dir}/shared/storage/framework/sessions" "${dir}/shared/storage/framework/views" "${dir}/shared/storage/logs" "${dir}/releases" "${dir}/backups/database" "${dir}/backups/application"
    echo "APP_KEY=base64:test" > "${dir}/shared/.env"
done

export DEPLOY_ROOT="${WORK_REPO}"
export DEPLOY_TRANSPORT="local"
export DEPLOY_STAGING_PATH="${STAGING_DIR}"
export DEPLOY_PRODUCTION_PATH="${PROD_DIR}"
export DEPLOY_SKIP_TESTS="1"
export DEPLOY_SKIP_COMPOSER="1"
export DEPLOY_SKIP_HTTP_CHECK="1"
export DEPLOY_DB_BACKUP_CMD="echo '-- mock sql dump'"

chmod +x "${WORK_REPO}/deploy.sh" "${WORK_REPO}/scripts/deploy/"*.sh

# 1. Valid module deployment plan
if "${WORK_REPO}/deploy.sh" plan authentication >/dev/null; then
    assert_pass "1. Valid module deployment plan"
else
    assert_fail "1. Valid module deployment plan"
fi

# 2. Unknown module handling
if ! "${WORK_REPO}/deploy.sh" plan unknown-xyz >/dev/null 2>&1; then
    assert_pass "2. Unknown module handling"
else
    assert_fail "2. Unknown module handling"
fi

# 3. Missing feature branch handling
if ! "${WORK_REPO}/scripts/deploy/git-release.sh" && true; then :; fi
if ! bash -c 'source "'"${WORK_REPO}"'/scripts/deploy/git-release.sh"; prepare_module_release "authentication" "feature/does-not-exist" "t3"' >/dev/null 2>&1; then
    assert_pass "3. Missing feature branch handling"
else
    assert_fail "3. Missing feature branch handling"
fi

# 4. Dirty Git working-tree handling
echo "dirty" > "${WORK_REPO}/dirty.tmp"
if ! "${WORK_REPO}/deploy.sh" authentication --staging-only >/dev/null 2>&1; then
    assert_pass "4. Dirty Git working-tree handling"
else
    assert_fail "4. Dirty Git working-tree handling"
fi
rm -f "${WORK_REPO}/dirty.tmp"

# 5. Merge conflict handling
if ! "${WORK_REPO}/deploy.sh" user-management --staging-only >/dev/null 2>&1; then
    assert_pass "5. Merge conflict handling"
else
    assert_fail "5. Merge conflict handling"
fi

# 6. Missing module dependency handling
if ! "${WORK_REPO}/deploy.sh" plan missing-dep >/dev/null 2>&1; then
    assert_pass "6. Missing module dependency handling"
else
    assert_fail "6. Missing module dependency handling"
fi

# 12. Staging-only deployment + 7. Migration execution isolation
if "${WORK_REPO}/deploy.sh" authentication --staging-only >/dev/null 2>&1 \
   && [[ -d "${STAGING_DIR}/current" ]] \
   && [[ "$(cat "${STAGING_DIR}/current/migrated_module.txt")" == "authentication" ]] \
   && [[ ! -e "${PROD_DIR}/current" ]]; then
    assert_pass "7 & 12. Staging-only deployment & migration isolation"
else
    assert_fail "7 & 12. Staging-only deployment & migration isolation"
fi

# 13. Production-only deployment (promotes validated staging release)
if "${WORK_REPO}/deploy.sh" authentication --production-only >/dev/null 2>&1 \
   && [[ -d "${PROD_DIR}/current" ]]; then
    assert_pass "13. Production-only deployment"
else
    assert_fail "13. Production-only deployment"
fi

# 8. Failed database backup handling
if ! DEPLOY_DB_BACKUP_CMD="false" "${WORK_REPO}/deploy.sh" authentication --staging-only >/dev/null 2>&1; then
    assert_pass "8. Failed database backup handling"
else
    assert_fail "8. Failed database backup handling"
fi

# 9. Failed Composer installation handling
if ! DEPLOY_SKIP_COMPOSER="0" DEPLOY_COMPOSER_BIN="false" "${WORK_REPO}/deploy.sh" authentication --staging-only >/dev/null 2>&1; then
    assert_pass "9. Failed Composer installation handling"
else
    assert_fail "9. Failed Composer installation handling"
fi

# 10. Failed health-check handling (restores previous symlink)
PREV_PROD_TARGET="$(cat "${PROD_DIR}/.current_release")"
sleep 1
if ! MOCK_HEALTH_FAIL="1" "${WORK_REPO}/deploy.sh" authentication --production-only >/dev/null 2>&1 \
   && [[ "$(cat "${PROD_DIR}/.current_release")" == "${PREV_PROD_TARGET}" ]]; then
    assert_pass "10. Failed health-check restores previous symlink"
else
    assert_fail "10. Failed health-check restores previous symlink"
fi

# Deploy a second release to production so rollback has 2 releases
sleep 1
"${WORK_REPO}/deploy.sh" authentication >/dev/null 2>&1
BEFORE_ROLLBACK="$(cat "${PROD_DIR}/.current_release")"

# 11. Code rollback
if "${WORK_REPO}/deploy.sh" rollback production >/dev/null 2>&1 \
   && [[ "$(cat "${PROD_DIR}/.current_release")" != "${BEFORE_ROLLBACK}" ]]; then
    assert_pass "11. Code rollback"
else
    assert_fail "11. Code rollback"
fi

# 14. Deployment logging (status, logs, releases)
if "${WORK_REPO}/deploy.sh" status | grep -q "PRODUCTION" \
   && "${WORK_REPO}/deploy.sh" logs 10 | grep -q "INFO" \
   && "${WORK_REPO}/deploy.sh" releases production | grep -q "authentication"; then
    assert_pass "14. Deployment logging (status/logs/releases)"
else
    assert_fail "14. Deployment logging (status/logs/releases)"
fi

echo ""
echo "Deployment Test Summary: ${PASS_COUNT} passed, ${FAIL_COUNT} failed"
[[ "${FAIL_COUNT}" -eq 0 ]]
