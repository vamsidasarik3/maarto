#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Maarto - Local Push Script (Windows Git Bash)
# ==============================================================================
# Usage:
#   ./push-live.sh
#   ./push-live.sh "Your commit message"
# ==============================================================================

EXPECTED_BRANCH="main"
EXPECTED_REMOTE="origin"
EXPECTED_REPO_SLUG="vamsidasarik3/maarto"

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

info()    { printf "${BLUE}[INFO]${NC} %s\n" "$1"; }
success() { printf "${GREEN}[OK]${NC} %s\n" "$1"; }
warn()    { printf "${YELLOW}[WARN]${NC} %s\n" "$1"; }
fail()    { printf "${RED}[ERROR]${NC} %s\n" "$1" >&2; exit 1; }

on_error() {
    local exit_code=$?
    local line_no=$1
    printf "\n${RED}[FAILED]${NC} push-live.sh stopped at line %s (exit code %s).\n" "$line_no" "$exit_code" >&2
    printf "${RED}[FAILED]${NC} Nothing further was pushed. Review the error above and try again.\n" >&2
    exit "$exit_code"
}
trap 'on_error $LINENO' ERR

# Ensure we run from the repository root
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

# 1. Verify Git repository & remote
command -v git >/dev/null 2>&1 || fail "Git is not installed or not available in PATH."
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || fail "Current directory is not a Git repository."

REMOTE_URL="$(git remote get-url "$EXPECTED_REMOTE" 2>/dev/null || true)"
[[ -n "$REMOTE_URL" ]] || fail "Git remote '$EXPECTED_REMOTE' is not configured."
if [[ "$REMOTE_URL" != *"$EXPECTED_REPO_SLUG"* ]]; then
    fail "Unexpected remote URL '$REMOTE_URL'. Expected repository containing '$EXPECTED_REPO_SLUG'."
fi

# 2. Verify current branch is main
CURRENT_BRANCH="$(git branch --show-current)"
if [[ "$CURRENT_BRANCH" != "$EXPECTED_BRANCH" ]]; then
    fail "Current branch is '$CURRENT_BRANCH'. Switch to '$EXPECTED_BRANCH' before running this script (git checkout $EXPECTED_BRANCH)."
fi

info "Repository : $REMOTE_URL"
info "Branch     : $CURRENT_BRANCH"

# 3. Check Git status & display changed files
echo ""
info "Current Git status:"
git status -s

# Sensitive / generated paths that must NEVER be staged or committed by this script.
# (.env.example is explicitly allowed as a safe template.)
is_sensitive_path() {
    local path="$1"
    local base
    base="$(basename "$path")"

    # Safe templates
    if [[ "$base" == ".env.example" || "$base" == ".env.sample" ]]; then
        return 1
    fi

    # Environment, credential, key, dump, log, and generated backup files
    case "$path" in
        .env|.env.*|*/.env|*/.env.*) return 0 ;;
        config/deploy.env|auth.json|*/auth.json) return 0 ;;
        credentials.txt|*/credentials.txt) return 0 ;;
        config.yml|*/config.yml) return 0 ;;
        storage/logs/*|backups/*|.deploy/*|.agents/*|.claude/*|.playwright-mcp/*) return 0 ;;
        node_modules/*|vendor/*|public/storage/*) return 0 ;;
        id_rsa*|id_ed25519*|*/id_rsa*|*/id_ed25519*) return 0 ;;
        *.key|*.pem|*.p12|*.pfx|*.jks|*.crt) return 0 ;;
        *.sql|*.sql.gz|*.dump|*.sqlite|*.sqlite3|*.bak) return 0 ;;
        *.log) return 0 ;;
    esac

    return 1
}

# Build commit message from arguments or sensible timestamped default
if [[ $# -gt 0 && -n "${*// }" ]]; then
    COMMIT_MSG="$*"
else
    COMMIT_MSG="Deploy updates ($(date '+%Y-%m-%d %H:%M:%S'))"
fi

# 4. Stage intended application changes (including database/migrations/)
echo ""
WORKTREE_CHANGES="$(git status --porcelain)"
if [[ -n "$WORKTREE_CHANGES" ]]; then
    info "Staging application changes (including database migrations)..."
    git add -A -- .

    # Double-check and unstage any sensitive/excluded paths
    SKIPPED_FILES=()
    while IFS= read -r staged_file; do
        [[ -z "$staged_file" ]] && continue
        if is_sensitive_path "$staged_file"; then
            git reset -q HEAD -- "$staged_file"
            SKIPPED_FILES+=("$staged_file")
        fi
    done < <(git diff --cached --name-only)

    if [[ ${#SKIPPED_FILES[@]} -gt 0 ]]; then
        echo ""
        warn "Excluded sensitive/generated files from commit:"
        for f in "${SKIPPED_FILES[@]}"; do
            printf "  - %s\n" "$f"
        done
    fi

    # Final hard safety gate: abort if any sensitive path is still staged
    while IFS= read -r staged_file; do
        [[ -z "$staged_file" ]] && continue
        if is_sensitive_path "$staged_file"; then
            fail "Safety block: sensitive file '$staged_file' is still staged. Commit aborted."
        fi
    done < <(git diff --cached --name-only)

    # Check if anything remains staged to commit
    STAGED_FILES="$(git diff --cached --name-only)"
    if [[ -n "$STAGED_FILES" ]]; then
        echo ""
        info "Files to be committed:"
        printf '%s\n' "$STAGED_FILES" | sed 's/^/  - /'

        # Highlight migration files included in this commit
        MIGRATION_FILES="$(printf '%s\n' "$STAGED_FILES" | grep '^database/migrations/' || true)"
        if [[ -n "$MIGRATION_FILES" ]]; then
            echo ""
            info "Database migration files included:"
            printf '%s\n' "$MIGRATION_FILES" | sed 's/^/  + /'
        fi

        # 5. Commit changes
        echo ""
        info "Committing with message: \"$COMMIT_MSG\""
        git commit -m "$COMMIT_MSG"
        success "Commit created: $(git rev-parse --short HEAD)"
    else
        warn "No safe application changes remained staged to commit."
    fi
else
    info "Working tree is clean (no uncommitted changes)."
fi

# Check whether there are commits ahead of origin/main to push
git fetch "$EXPECTED_REMOTE" "$EXPECTED_BRANCH" --quiet || fail "Failed to fetch from $EXPECTED_REMOTE/$EXPECTED_BRANCH."

AHEAD_COUNT="$(git rev-list --count "${EXPECTED_REMOTE}/${EXPECTED_BRANCH}..HEAD")"
BEHIND_COUNT="$(git rev-list --count "HEAD..${EXPECTED_REMOTE}/${EXPECTED_BRANCH}")"

if [[ "$BEHIND_COUNT" -gt 0 ]]; then
    fail "Local '$EXPECTED_BRANCH' is behind '$EXPECTED_REMOTE/$EXPECTED_BRANCH' by $BEHIND_COUNT commit(s). Pull/rebase first before pushing: git pull --rebase $EXPECTED_REMOTE $EXPECTED_BRANCH"
fi

if [[ "$AHEAD_COUNT" -eq 0 ]]; then
    echo ""
    success "Everything is already pushed and up to date with $EXPECTED_REMOTE/$EXPECTED_BRANCH ($(git rev-parse --short HEAD))."
    exit 0
fi

# Warn if any outgoing commit unexpectedly modifies a sensitive file
OUTGOING_SENSITIVE=()
while IFS= read -r out_file; do
    [[ -z "$out_file" ]] && continue
    if is_sensitive_path "$out_file"; then
        OUTGOING_SENSITIVE+=("$out_file")
    fi
done < <(git diff --name-only "${EXPECTED_REMOTE}/${EXPECTED_BRANCH}..HEAD")

if [[ ${#OUTGOING_SENSITIVE[@]} -gt 0 ]]; then
    echo ""
    printf "${RED}[ERROR]${NC} Outgoing commits contain sensitive/excluded files:\n" >&2
    for f in "${OUTGOING_SENSITIVE[@]}"; do
        printf "  - %s\n" "$f" >&2
    done
    fail "Push aborted to protect secrets and generated files."
fi

# 6. Push to origin/main (never force push)
echo ""
info "Pushing $AHEAD_COUNT commit(s) to $EXPECTED_REMOTE/$EXPECTED_BRANCH..."
git push "$EXPECTED_REMOTE" "$EXPECTED_BRANCH"

echo ""
success "========================================================"
success "Push to $EXPECTED_REMOTE/$EXPECTED_BRANCH succeeded!"
success "Commit : $(git rev-parse --short HEAD) - $(git log -1 --pretty=%s)"
success "Branch : $EXPECTED_BRANCH"
success "Next   : Run ./deploy-live.sh on your AWS VPS."
success "========================================================"
