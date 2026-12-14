#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy/common.sh
source "${SCRIPT_DIR}/common.sh"

# Create an isolated release branch from production, merge ONLY the approved module branch,
# run automated tests & PHP syntax checks, and push release branch + tag to remote.
prepare_module_release() {
    local module="$1"
    local feature_branch="$2"
    local release_id="$3"

    cd "${DEPLOY_ROOT}"

    # 1. Verify Git repo & clean working tree
    git rev-parse --is-inside-work-tree >/dev/null 2>&1 || die "Not inside a Git repository: ${DEPLOY_ROOT}"

    if [[ -n "$(git status --porcelain)" ]]; then
        die "Working tree is dirty. Commit or stash local changes before deploying."
    fi

    local original_branch
    original_branch="$(git symbolic-ref --short HEAD 2>/dev/null || git rev-parse --short HEAD)"

    # 2. Fetch latest branches from remote
    log_info "Fetching latest refs from '${DEPLOY_GIT_REMOTE}'..."
    git fetch "${DEPLOY_GIT_REMOTE}" --prune || die "Failed to fetch from remote '${DEPLOY_GIT_REMOTE}'."

    # 3. Verify production branch and feature branch exist on remote
    if ! git show-ref --verify --quiet "refs/remotes/${DEPLOY_GIT_REMOTE}/${DEPLOY_PRODUCTION_BRANCH}"; then
        die "Production branch '${DEPLOY_GIT_REMOTE}/${DEPLOY_PRODUCTION_BRANCH}' does not exist."
    fi

    if ! git show-ref --verify --quiet "refs/remotes/${DEPLOY_GIT_REMOTE}/${feature_branch}"; then
        die "Feature branch '${DEPLOY_GIT_REMOTE}/${feature_branch}' does not exist on remote."
    fi

    local release_branch="release/${module}-${release_id}"
    local release_tag="v-${module}-${release_id}"

    # 4. Create isolated release branch from latest production branch
    log_info "Creating isolated release branch '${release_branch}' from '${DEPLOY_GIT_REMOTE}/${DEPLOY_PRODUCTION_BRANCH}'..."
    git checkout -B "${release_branch}" "${DEPLOY_GIT_REMOTE}/${DEPLOY_PRODUCTION_BRANCH}" >/dev/null 2>&1

    # 5. Merge ONLY the selected module branch
    log_info "Merging '${DEPLOY_GIT_REMOTE}/${feature_branch}' into '${release_branch}'..."
    if ! git merge --no-ff --no-edit "${DEPLOY_GIT_REMOTE}/${feature_branch}" >/dev/null 2>&1; then
        git merge --abort >/dev/null 2>&1 || true
        git checkout "${original_branch}" >/dev/null 2>&1 || true
        git branch -D "${release_branch}" >/dev/null 2>&1 || true
        die "Merge conflict detected while merging '${feature_branch}' into '${release_branch}'. Deployment aborted safely."
    fi

    local release_commit
    release_commit="$(git rev-parse HEAD)"

    # 6. Run PHP syntax checks on changed/app PHP files
    log_info "Running PHP syntax checks..."
    local php_files
    php_files="$(git diff --name-only "${DEPLOY_GIT_REMOTE}/${DEPLOY_PRODUCTION_BRANCH}..HEAD" -- '*.php' || true)"
    if [[ -n "${php_files}" ]]; then
        while IFS= read -r file; do
            if [[ -f "${file}" ]]; then
                "${DEPLOY_PHP_BIN}" -l "${file}" >/dev/null || {
                    git checkout "${original_branch}" >/dev/null 2>&1 || true
                    die "PHP syntax error in ${file}."
                }
            fi
        done <<< "${php_files}"
    fi

    # 7. Run automated tests
    if [[ "${DEPLOY_SKIP_TESTS:-0}" != "1" ]]; then
        log_info "Running automated test suite..."
        if ! "${DEPLOY_PHP_BIN}" artisan test --no-ansi; then
            git checkout "${original_branch}" >/dev/null 2>&1 || true
            die "Automated tests failed on release branch '${release_branch}'. Deployment aborted."
        fi
    else
        log_warn "DEPLOY_SKIP_TESTS=1 set; skipping PHPUnit execution."
    fi

    # 8. Push release branch and tag to GitHub/remote
    log_info "Pushing '${release_branch}' and tag '${release_tag}' to '${DEPLOY_GIT_REMOTE}'..."
    git tag -a "${release_tag}" -m "Maarto ${module} release ${release_id}"
    git push "${DEPLOY_GIT_REMOTE}" "${release_branch}" "${release_tag}" || {
        git checkout "${original_branch}" >/dev/null 2>&1 || true
        die "Failed to push release branch/tag to '${DEPLOY_GIT_REMOTE}'."
    }

    # Return to original branch cleanly
    git checkout "${original_branch}" >/dev/null 2>&1 || true

    printf '%s|%s|%s\n' "${release_branch}" "${release_tag}" "${release_commit}"
}
