# Mitsuri AI Local Deploy Runner (Opsi 1)

Komponen ini memungkinkan admin (`is_admin = true`) melakukan **Git Pull & Deploy** langsung dari menu **System → Pull & Deploy** di Filament Admin, tanpa memberikan akses SSH key atau Docker socket ke dalam container PHP/Laravel.

## Prinsip Keamanan

- **Hanya 2 endpoint tetap:** `GET /status` dan `POST /deploy`. Tidak menerima perintah shell, nama branch, atau path dari HTTP.
- **Autentikasi HMAC-SHA256 + Timestamp (±60 detik):** Setiap request dari container Laravel ke host Ubuntu wajib bertanda tangan `DEPLOY_RUNNER_SECRET` (minimal 32 karakter).
- **Bind internal only:** Runner menolak bind ke `0.0.0.0`. Bind hanya ke IP gateway bridge Docker `mitsuri-network`.
- **Fast-forward only & clean tree check:** Jika `/opt/mitsuri-ai` memiliki perubahan lokal yang belum bersih, deploy otomatis dibatalkan agar tidak menimpa apa pun.
- **Aman untuk data sensitif:** Tidak pernah mengubah `.env`, `N8N_ENCRYPTION_KEY`, volume PostgreSQL, atau volume n8n.
- **Migrasi database opsional:** `php artisan migrate --force` hanya dijalankan jika admin secara eksplisit mencentang opsi migrasi di modal konfirmasi.

## Deploy & Migrasi Cepat via Terminal Ubuntu

Jika ingin menjalankan pull + backup PostgreSQL otomatis + `composer install` (bila perlu) + `php artisan migrate --force` + clear cache + restart queue dalam satu perintah dari terminal Ubuntu:

```bash
bash /opt/mitsuri-ai/deploy/deploy-and-migrate.sh
```

Backup database disimpan di `~/mitsuri-backups/` (di luar folder repo Git, izin `chmod 600`).

## Instalasi di Ubuntu Server

### Cara Cepat (Otomatis — Direkomendasikan)

Setelah melakukan 1 kali `git pull origin main` di `/opt/mitsuri-ai`, cukup jalankan:

```bash
sudo bash /opt/mitsuri-ai/deploy/install-ubuntu-runner.sh
```

Script ini aman dan otomatis:
- Mendeteksi IP gateway & subnet `mitsuri-network`, pemilik repo, serta SSH key `mitsuri_github` (jika ada).
- Membuat `DEPLOY_RUNNER_SECRET` 64 karakter acak di `/etc/mitsuri-deploy-runner.env` (`chmod 640`).
- Memasang dan mengaktifkan service systemd `mitsuri-deploy-runner`.
- Menambahkan rule UFW khusus subnet Docker jika UFW aktif.
- Membuat backup `.env` di `/var/lib/mitsuri-deploy/` (di luar repo) lalu hanya menambahkan/memperbarui 3 baris `DEPLOY_RUNNER_*` di `app/.env` tanpa mengubah isi `.env` lainnya.
- Menjalankan `php artisan optimize:clear` dan verifikasi koneksi HMAC ke runner.

### Cara Manual (Satu Langkah per Waktu)

1. Cek IP gateway bridge Docker `mitsuri-network`:

   ```bash
   docker network inspect $(docker network ls --filter name=mitsuri-network --format '{{.Name}}' | head -n 1) --format '{{(index .IPAM.Config 0).Gateway}}'
   ```

2. Buat secret acak 64 karakter (simpan untuk langkah 3 dan langkah 6):

   ```bash
   openssl rand -hex 32
   ```

3. Salin template env ke `/etc/mitsuri-deploy-runner.env` lalu kunci izinnya (`chmod 600`):

   ```bash
   sudo cp /opt/mitsuri-ai/deploy/mitsuri-deploy-runner.env.example /etc/mitsuri-deploy-runner.env && sudo chmod 600 /etc/mitsuri-deploy-runner.env
   ```

   Edit `/etc/mitsuri-deploy-runner.env`:
   - `DEPLOY_RUNNER_HOST` = IP gateway dari langkah 1 (contoh: `172.18.0.1`)
   - `DEPLOY_RUNNER_SECRET` = secret dari langkah 2
   - `DEPLOY_SSH_KEY` = path SSH key `mitsuri_github` di server (jika pakai remote SSH)

4. Pastikan `deploy.sh` executable dan aktifkan service systemd:

   ```bash
   sudo chmod +x /opt/mitsuri-ai/deploy/deploy.sh /opt/mitsuri-ai/deploy/deploy-runner.py
   ```

   ```bash
   sudo cp /opt/mitsuri-ai/deploy/mitsuri-deploy-runner.service.example /etc/systemd/system/mitsuri-deploy-runner.service && sudo systemctl daemon-reload && sudo systemctl enable --now mitsuri-deploy-runner
   ```

5. Cek service berjalan normal:

   ```bash
   sudo systemctl status mitsuri-deploy-runner --no-pager
   ```

   *(Jika UFW aktif di Ubuntu, izinkan port `9099` khusus dari subnet Docker `mitsuri-network`, bukan dari publik/LAN.)*

6. Tambahkan 3 baris berikut ke file `.env` Laravel (JANGAN jalankan ulang generator `.env`, cukup tambahkan di bagian bawah):

   ```dotenv
   DEPLOY_RUNNER_URL=http://<IP_GATEWAY_DOCKER>:9099
   DEPLOY_RUNNER_SECRET=<SECRET_YANG_SAMA_DARI_LANGKAH_2>
   DEPLOY_RUNNER_TIMEOUT=15
   ```

7. Bersihkan cache config Laravel:

   ```bash
   docker compose exec -T laravel php artisan optimize:clear
   ```

8. Login ke Filament sebagai user `is_admin = true`, lalu buka menu **System → Pull & Deploy**.
