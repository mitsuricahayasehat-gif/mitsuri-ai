#!/usr/bin/env bash
set -euo pipefail

# One-time setup script for Mitsuri AI Local Deploy Runner (Opsi 1) on Ubuntu.
#
# Safety guarantees:
# - NEVER regenerates or wipes .env
# - NEVER touches PostgreSQL/n8n passwords, APP_KEY, N8N_ENCRYPTION_KEY, or Docker volumes
# - Only appends/updates DEPLOY_RUNNER_URL, DEPLOY_RUNNER_SECRET, DEPLOY_RUNNER_TIMEOUT in app/.env
# - Stores backups and runner state outside the Git repository (/var/lib/mitsuri-deploy)

if [[ "${EUID}" -ne 0 ]]; then
    echo "ERROR: Jalankan script ini dengan sudo: sudo bash /opt/mitsuri-ai/deploy/install-ubuntu-runner.sh" >&2
    exit 1
fi

REPO_DIR="${DEPLOY_REPO_DIR:-/opt/mitsuri-ai}"
BRANCH="${DEPLOY_BRANCH:-main}"
RUNNER_PORT="${DEPLOY_RUNNER_PORT:-9099}"
LARAVEL_SERVICE="${DEPLOY_LARAVEL_SERVICE:-laravel}"
STATE_DIR="/var/lib/mitsuri-deploy"
ENV_FILE="/etc/mitsuri-deploy-runner.env"
SERVICE_FILE="/etc/systemd/system/mitsuri-deploy-runner.service"
APP_ENV_FILE="${REPO_DIR}/app/.env"

echo "=================================================="
echo "  MITSURI AI — INSTALL LOCAL DEPLOY RUNNER (UBUNTU)"
echo "=================================================="

# 1. Validasi direktori repo & file penting
if [[ ! -d "${REPO_DIR}/.git" ]]; then
    echo "ERROR: Repository Git tidak ditemukan di ${REPO_DIR}" >&2
    exit 1
fi

if [[ ! -f "${REPO_DIR}/deploy/deploy-runner.py" || ! -f "${REPO_DIR}/deploy/deploy.sh" ]]; then
    echo "ERROR: File deploy/deploy-runner.py atau deploy/deploy.sh belum ada di ${REPO_DIR}." >&2
    echo "Jalankan 'git pull origin ${BRANCH}' terlebih dahulu di ${REPO_DIR}." >&2
    exit 1
fi

if [[ ! -f "${APP_ENV_FILE}" ]]; then
    echo "ERROR: ${APP_ENV_FILE} tidak ditemukan. Script tidak akan membuat .env baru." >&2
    exit 1
fi

for cmd in python3 docker openssl git systemctl; do
    if ! command -v "$cmd" >/dev/null 2>&1; then
        echo "ERROR: Perintah wajib '${cmd}' tidak ditemukan." >&2
        exit 1
    fi
done

# 2. Deteksi network Docker mitsuri-network (Gateway IP & Subnet)
echo "[1/8] Mendeteksi Docker network mitsuri-network..."
DOCKER_NET="$(docker network ls --filter name=mitsuri-network --format '{{.Name}}' | head -n 1 || true)"
if [[ -z "${DOCKER_NET}" ]]; then
    echo "ERROR: Docker network 'mitsuri-network' tidak ditemukan. Pastikan Docker Compose sedang berjalan." >&2
    exit 1
fi

GATEWAY_IP="$(docker network inspect "${DOCKER_NET}" --format '{{(index .IPAM.Config 0).Gateway}}' || true)"
SUBNET_CIDR="$(docker network inspect "${DOCKER_NET}" --format '{{(index .IPAM.Config 0).Subnet}}' || true)"

if [[ -z "${GATEWAY_IP}" || "${GATEWAY_IP}" == "0.0.0.0" ]]; then
    echo "ERROR: Gagal mendeteksi IP gateway untuk network '${DOCKER_NET}'." >&2
    exit 1
fi

echo "  Network : ${DOCKER_NET}"
echo "  Gateway : ${GATEWAY_IP}"
echo "  Subnet  : ${SUBNET_CIDR:-unknown}"

# 3. Tentukan user untuk menjalankan systemd service (sesuai pemilik repo jika punya akses docker)
echo "[2/8] Menentukan user service & SSH key..."
REPO_OWNER="$(stat -c '%U' "${REPO_DIR}")"
REPO_GROUP="$(stat -c '%G' "${REPO_DIR}")"
RUN_USER="root"
RUN_GROUP="root"

if [[ "${REPO_OWNER}" != "root" ]] && id -nG "${REPO_OWNER}" 2>/dev/null | tr ' ' '\n' | grep -qx "docker"; then
    RUN_USER="${REPO_OWNER}"
    RUN_GROUP="${REPO_GROUP}"
fi

# Deteksi SSH key mitsuri_github jika tersedia
DETECTED_SSH_KEY="${DEPLOY_SSH_KEY:-}"
if [[ -z "${DETECTED_SSH_KEY}" ]]; then
    CANDIDATE_USERS=("${RUN_USER}" "${SUDO_USER:-}" "root")
    for u in "${CANDIDATE_USERS[@]}"; do
        [[ -z "$u" ]] && continue
        USER_HOME="$(getent passwd "$u" | cut -d: -f6 || true)"
        if [[ -n "${USER_HOME}" && -f "${USER_HOME}/.ssh/mitsuri_github" ]]; then
            DETECTED_SSH_KEY="${USER_HOME}/.ssh/mitsuri_github"
            break
        fi
    done
fi

echo "  Service User : ${RUN_USER}:${RUN_GROUP}"
echo "  SSH Key      : ${DETECTED_SSH_KEY:-(default git remote/ssh)}"

# 4. Siapkan secret (pakai ulang jika sudah ada di /etc/mitsuri-deploy-runner.env)
echo "[3/8] Menyiapkan konfigurasi ${ENV_FILE}..."
EXISTING_SECRET=""
if [[ -f "${ENV_FILE}" ]]; then
    EXISTING_SECRET="$(grep -E '^DEPLOY_RUNNER_SECRET=' "${ENV_FILE}" | head -n 1 | cut -d= -f2- | tr -d '\r\n ' || true)"
fi

if [[ ${#EXISTING_SECRET} -ge 32 && "${EXISTING_SECRET}" != replace-with-* ]]; then
    RUNNER_SECRET="${EXISTING_SECRET}"
    echo "  Menggunakan DEPLOY_RUNNER_SECRET yang sudah ada."
else
    RUNNER_SECRET="$(openssl rand -hex 32)"
    echo "  DEPLOY_RUNNER_SECRET baru (64-hex) berhasil dibuat."
fi

install -d -m 750 -o "${RUN_USER}" -g "${RUN_GROUP}" "${STATE_DIR}"

cat > "${ENV_FILE}" <<EOF
DEPLOY_RUNNER_HOST=${GATEWAY_IP}
DEPLOY_RUNNER_PORT=${RUNNER_PORT}
DEPLOY_RUNNER_SECRET=${RUNNER_SECRET}
DEPLOY_REPO_DIR=${REPO_DIR}
DEPLOY_BRANCH=${BRANCH}
DEPLOY_LARAVEL_SERVICE=${LARAVEL_SERVICE}
DEPLOY_STATE_DIR=${STATE_DIR}
DEPLOY_SSH_KEY=${DETECTED_SSH_KEY}
EOF

chown root:"${RUN_GROUP}" "${ENV_FILE}"
chmod 640 "${ENV_FILE}"

# Pastikan git safe.directory jika service berjalan sebagai root pada repo non-root
if [[ "${RUN_USER}" == "root" && "${REPO_OWNER}" != "root" ]]; then
    git config --global --add safe.directory "${REPO_DIR}" || true
fi

# 5. Pastikan script executable & pasang systemd service
echo "[4/8] Memasang systemd service ${SERVICE_FILE}..."
chmod +x "${REPO_DIR}/deploy/deploy.sh" "${REPO_DIR}/deploy/deploy-runner.py"

cat > "${SERVICE_FILE}" <<EOF
[Unit]
Description=Mitsuri AI Local Deploy Runner
After=network-online.target docker.service
Wants=network-online.target

[Service]
Type=simple
User=${RUN_USER}
Group=${RUN_GROUP}
EnvironmentFile=${ENV_FILE}
WorkingDirectory=${REPO_DIR}
ExecStart=/usr/bin/python3 ${REPO_DIR}/deploy/deploy-runner.py
Restart=on-failure
RestartSec=5
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF

chmod 644 "${SERVICE_FILE}"
systemctl daemon-reload
systemctl enable mitsuri-deploy-runner
systemctl restart mitsuri-deploy-runner

# 6. Konfigurasi UFW khusus dari subnet Docker jika UFW aktif
echo "[5/8] Memeriksa firewall UFW..."
if command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active"; then
    if [[ -n "${SUBNET_CIDR}" ]]; then
        ufw allow from "${SUBNET_CIDR}" to any port "${RUNNER_PORT}" proto tcp comment "Mitsuri Deploy Runner (Docker internal)" >/dev/null
        echo "  UFW rule ditambahkan: allow ${SUBNET_CIDR} -> port ${RUNNER_PORT}/tcp"
    else
        echo "  PERINGATAN: UFW aktif tetapi subnet Docker tidak terdeteksi. Izinkan port ${RUNNER_PORT}/tcp khusus dari subnet Docker secara manual."
    fi
else
    echo "  UFW tidak aktif / tidak terpasang; dilewati."
fi

# 7. Update HANYA 3 key DEPLOY_RUNNER_* di app/.env dengan backup aman di luar repo
echo "[6/8] Memperbarui konfigurasi DEPLOY_RUNNER_* di ${APP_ENV_FILE}..."
BACKUP_ENV="${STATE_DIR}/app-env.bak.$(date +%Y%m%d-%H%M%S)"
cp -p "${APP_ENV_FILE}" "${BACKUP_ENV}"
chmod 600 "${BACKUP_ENV}"
echo "  Backup .env disimpan di ${BACKUP_ENV}"

python3 - "${APP_ENV_FILE}" "http://${GATEWAY_IP}:${RUNNER_PORT}" "${RUNNER_SECRET}" "15" <<'PYEOF'
import pathlib, re, sys

env_path = pathlib.Path(sys.argv[1])
updates = {
    "DEPLOY_RUNNER_URL": sys.argv[2],
    "DEPLOY_RUNNER_SECRET": sys.argv[3],
    "DEPLOY_RUNNER_TIMEOUT": sys.argv[4],
}

text = env_path.read_text(encoding="utf-8")
lines = text.splitlines()
found = set()
new_lines = []

for line in lines:
    matched = False
    for key, val in updates.items():
        if re.match(rf"^\s*{re.escape(key)}\s*=", line):
            new_lines.append(f"{key}={val}")
            found.add(key)
            matched = True
            break
    if not matched:
        new_lines.append(line)

missing = [k for k in updates if k not in found]
if missing:
    if new_lines and new_lines[-1].strip() != "":
        new_lines.append("")
    for key in missing:
        new_lines.append(f"{key}={updates[key]}")

env_path.write_text("\n".join(new_lines) + "\n", encoding="utf-8")
PYEOF

# 8. Clear cache Laravel & verifikasi koneksi end-to-end
echo "[7/8] Membersihkan cache config Laravel..."
(cd "${REPO_DIR}" && docker compose exec -T "${LARAVEL_SERVICE}" php artisan optimize:clear)

echo "[8/8] Memverifikasi koneksi Deploy Runner..."
sleep 1
systemctl is-active --quiet mitsuri-deploy-runner

python3 - "http://${GATEWAY_IP}:${RUNNER_PORT}" "${RUNNER_SECRET}" <<'PYEOF'
import hashlib, hmac, json, sys, time
from urllib.request import Request, urlopen

base_url, secret = sys.argv[1], sys.argv[2]
target = "/status"
ts = str(int(time.time()))
body_hash = hashlib.sha256(b"").hexdigest()
canonical = f"{ts}\nGET\n{target}\n{body_hash}"
sig = hmac.new(secret.encode(), canonical.encode(), hashlib.sha256).hexdigest()

req = Request(
    base_url + target,
    headers={"X-Deploy-Timestamp": ts, "X-Deploy-Signature": sig},
    method="GET",
)
with urlopen(req, timeout=10) as resp:
    data = json.loads(resp.read().decode("utf-8"))
    git = data.get("git", {})
    print(f"  Host check OK: branch={git.get('branch')}, commit={git.get('local_short')}, clean={git.get('is_clean')}")
PYEOF

echo ""
echo "=================================================="
echo "  SELESAI! Mitsuri Deploy Runner aktif."
echo "  Buka Filament Admin (user is_admin=true):"
echo "  Menu: System -> Pull & Deploy"
echo "=================================================="
