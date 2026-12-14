#!/usr/bin/env bash
set -euo pipefail

# One-command safe Pull + Backup DB + Deploy + Migrate for Ubuntu host.
#
# Usage:
#   bash /opt/mitsuri-ai/deploy/deploy-and-migrate.sh
#
# Safety guarantees:
# - Creates a compressed PostgreSQL backup BEFORE running migrations (stored outside the Git repo)
# - Uses strict fast-forward pull (aborts if working tree is dirty)
# - Delegates to deploy/deploy.sh with DEPLOY_RUN_MIGRATIONS=1
# - Never touches .env, APP_KEY, N8N_ENCRYPTION_KEY, or Docker volumes

REPO_DIR="${DEPLOY_REPO_DIR:-/opt/mitsuri-ai}"
BRANCH="${DEPLOY_BRANCH:-main}"
LARAVEL_SERVICE="${DEPLOY_LARAVEL_SERVICE:-laravel}"
POSTGRES_SERVICE="${DEPLOY_POSTGRES_SERVICE:-postgres}"
BACKUP_DIR="${DEPLOY_BACKUP_DIR:-${HOME}/mitsuri-backups}"

if [[ ! -d "${REPO_DIR}/.git" ]]; then
    echo "ERROR: Repository Git tidak ditemukan di ${REPO_DIR}" >&2
    exit 1
fi

if [[ ! -f "${REPO_DIR}/deploy/deploy.sh" ]]; then
    echo "ERROR: ${REPO_DIR}/deploy/deploy.sh tidak ditemukan." >&2
    exit 1
fi

# Auto-detect SSH key mitsuri_github if DEPLOY_SSH_KEY not explicitly set
SSH_KEY="${DEPLOY_SSH_KEY:-}"
if [[ -z "${SSH_KEY}" ]]; then
    if [[ -f "${HOME}/.ssh/mitsuri_github" ]]; then
        SSH_KEY="${HOME}/.ssh/mitsuri_github"
    elif [[ -n "${SUDO_USER:-}" ]]; then
        SUDO_HOME="$(getent passwd "${SUDO_USER}" | cut -d: -f6 || true)"
        if [[ -n "${SUDO_HOME}" && -f "${SUDO_HOME}/.ssh/mitsuri_github" ]]; then
            SSH_KEY="${SUDO_HOME}/.ssh/mitsuri_github"
        fi
    fi
fi

echo "=================================================="
echo "  MITSURI AI — DEPLOY & MIGRATE"
echo "  Repo   : ${REPO_DIR}"
echo "  Branch : ${BRANCH}"
echo "  SSH Key: ${SSH_KEY:-(default)}"
echo "=================================================="

# Step 0: Backup PostgreSQL database before migrating (stored outside repo)
mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"
BACKUP_FILE="${BACKUP_DIR}/mitsuri-db-before-migrate-$(date +%Y%m%d-%H%M%S).sql.gz"

echo "[Pre-check] Membuat backup PostgreSQL sebelum migrasi..."
(
    cd "${REPO_DIR}"
    docker compose exec -T "${POSTGRES_SERVICE}" sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' \
        | gzip > "${BACKUP_FILE}"
)

if [[ ! -s "${BACKUP_FILE}" ]]; then
    echo "ERROR: Backup database kosong atau gagal. Deploy & migrasi dibatalkan." >&2
    rm -f "${BACKUP_FILE}"
    exit 1
fi

chmod 600 "${BACKUP_FILE}"
echo "  Backup berhasil: ${BACKUP_FILE} ($(du -h "${BACKUP_FILE}" | cut -f1))"

# Step 1: Delegate to deploy/deploy.sh with migrations enabled
export DEPLOY_REPO_DIR="${REPO_DIR}"
export DEPLOY_BRANCH="${BRANCH}"
export DEPLOY_LARAVEL_SERVICE="${LARAVEL_SERVICE}"
export DEPLOY_RUN_MIGRATIONS="1"
export DEPLOY_REQUESTED_BY="${SUDO_USER:-${USER:-cli}}@ubuntu-cli"
export DEPLOY_SSH_KEY="${SSH_KEY}"

bash "${REPO_DIR}/deploy/deploy.sh"

# Step 2: Verify migration status & Laravel health
echo ""
echo "[Post-check] Status migrasi terakhir:"
(
    cd "${REPO_DIR}"
    docker compose exec -T "${LARAVEL_SERVICE}" php artisan migrate:status | tail -n 10
)
