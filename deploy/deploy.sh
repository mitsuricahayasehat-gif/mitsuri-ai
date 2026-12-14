#!/usr/bin/env bash
set -euo pipefail

REPO_DIR="${DEPLOY_REPO_DIR:-/opt/mitsuri-ai}"
BRANCH="${DEPLOY_BRANCH:-main}"
LARAVEL_SERVICE="${DEPLOY_LARAVEL_SERVICE:-laravel}"
RUN_MIGRATIONS="${DEPLOY_RUN_MIGRATIONS:-0}"
REQUESTED_BY="${DEPLOY_REQUESTED_BY:-unknown}"
SSH_KEY="${DEPLOY_SSH_KEY:-}"

# Validate branch name strictly
if [[ ! "$BRANCH" =~ ^[A-Za-z0-9._/-]+$ ]]; then
    echo "ERROR: Invalid branch name: $BRANCH" >&2
    exit 1
fi

# Validate service name strictly
if [[ ! "$LARAVEL_SERVICE" =~ ^[A-Za-z0-9._-]+$ ]]; then
    echo "ERROR: Invalid docker service name: $LARAVEL_SERVICE" >&2
    exit 1
fi

if [[ -n "$SSH_KEY" ]]; then
    if [[ ! -f "$SSH_KEY" ]]; then
        echo "ERROR: Configured SSH key not found: $SSH_KEY" >&2
        exit 1
    fi
    export GIT_SSH_COMMAND="ssh -i ${SSH_KEY} -o IdentitiesOnly=yes -o BatchMode=yes"
fi

echo "=================================================="
echo "MITSURI AI DEPLOY"
echo "Time          : $(date -Iseconds)"
echo "Requested by  : ${REQUESTED_BY}"
echo "Repo          : ${REPO_DIR}"
echo "Branch        : ${BRANCH}"
echo "Run migrations: ${RUN_MIGRATIONS}"
echo "=================================================="

cd "$REPO_DIR"

echo "[1/7] Validating Git repository..."
git rev-parse --is-inside-work-tree >/dev/null

CURRENT_BRANCH="$(git rev-parse --abbrev-ref HEAD)"
if [[ "$CURRENT_BRANCH" != "$BRANCH" ]]; then
    echo "ERROR: Server repo is on branch '${CURRENT_BRANCH}', expected '${BRANCH}'." >&2
    exit 1
fi

echo "[2/7] Checking working tree cleanliness..."
if [[ -n "$(git status --porcelain)" ]]; then
    echo "ERROR: Working tree is dirty. Aborting deploy to avoid overwriting local server changes:" >&2
    git status --short >&2
    exit 1
fi

BEFORE_COMMIT="$(git rev-parse HEAD)"
echo "Current commit: ${BEFORE_COMMIT}"

echo "[3/7] Fetching origin/${BRANCH}..."
git fetch --quiet origin "$BRANCH"

echo "[4/7] Pulling origin/${BRANCH} (fast-forward only)..."
git pull --ff-only origin "$BRANCH"

AFTER_COMMIT="$(git rev-parse HEAD)"
echo "Updated commit: ${AFTER_COMMIT}"

echo "[5/7] Checking Composer dependencies..."
if [[ "$BEFORE_COMMIT" != "$AFTER_COMMIT" ]] && git diff --name-only "$BEFORE_COMMIT" "$AFTER_COMMIT" | grep -qx "app/composer.lock"; then
    echo "app/composer.lock changed -> running composer install..."
    docker compose exec -T "$LARAVEL_SERVICE" composer install --no-dev --optimize-autoloader --no-interaction
else
    echo "No composer.lock changes detected; skipping composer install."
fi

echo "[6/7] Checking database migrations..."
if [[ "$RUN_MIGRATIONS" == "1" ]]; then
    echo "Running php artisan migrate --force..."
    docker compose exec -T "$LARAVEL_SERVICE" php artisan migrate --force
else
    echo "Migrations skipped (not requested)."
fi

echo "[7/7] Clearing Laravel caches and restarting queue workers..."
docker compose exec -T "$LARAVEL_SERVICE" php artisan optimize:clear
docker compose exec -T "$LARAVEL_SERVICE" php artisan queue:restart

echo "=================================================="
echo "DEPLOY COMPLETED SUCCESSFULLY"
echo "Commit: ${BEFORE_COMMIT:0:7} -> ${AFTER_COMMIT:0:7}"
echo "Time  : $(date -Iseconds)"
echo "=================================================="
