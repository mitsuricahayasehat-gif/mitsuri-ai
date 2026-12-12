
#!/usr/bin/env bash
set -euo pipefail

REPO="/opt/mitsuri-ai"
BRANCH="main"

cd "$REPO"

echo "=================================="
echo "       MITSURI AI GIT PUSH"
echo "=================================="

# Pastikan repository Git tersedia
git rev-parse --is-inside-work-tree >/dev/null

# Pastikan remote origin tersedia
git remote get-url origin >/dev/null

echo ""
echo "=== STATUS GIT ==="
git status --short

echo ""
echo "=== CHECK SENSITIVE FILES ==="

git add -A

BLOCKED=$(git diff --cached --name-only | grep -Ei '(^|/)\.env($|\.)|\.sql$|\.bak($|\.)|n8n_backup|id_rsa|\.pem$|\.key$' || true)

if [ -n "$BLOCKED" ]; then
    echo "ERROR: File sensitif terdeteksi:"
    echo "$BLOCKED"
    echo ""
    echo "Commit dibatalkan. Periksa file tersebut."
    exit 1
fi

if git diff --cached --quiet; then
    echo "Tidak ada perubahan untuk di-commit."
    exit 0
fi

echo ""
echo "=== CHECK DIFF ==="
git diff --cached --check

echo ""
echo "=== FILE YANG AKAN DI-COMMIT ==="
git diff --cached --stat

echo ""
read -r -p "Masukkan commit message: " MESSAGE

if [ -z "$MESSAGE" ]; then
    echo "Commit message tidak boleh kosong."
    exit 1
fi

echo ""
echo "=== COMMIT ==="
git commit -m "$MESSAGE"

echo ""
echo "=== PUSH TO GITHUB ==="
git push origin "$BRANCH"

echo ""
echo "SUCCESS: Commit dan push selesai!"
