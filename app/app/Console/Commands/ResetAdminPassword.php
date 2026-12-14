<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ResetAdminPassword extends Command
{
    protected $signature = 'admin:reset-password {email : Email akun admin yang akan di-reset}';

    protected $description = 'Reset password akun admin Filament secara aman melalui terminal interaktif';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (! $user) {
            $this->error("User dengan email '{$email}' tidak ditemukan.");

            return self::FAILURE;
        }

        if (! $user->is_admin) {
            $this->warn("Perhatian: akun '{$user->email}' bukan admin (is_admin = false).");
            if (! $this->confirm('Tetap lanjutkan reset password untuk akun ini?', false)) {
                return self::INVALID;
            }
        }

        $password = (string) $this->secret('Masukkan password baru (minimal 8 karakter)');
        if (strlen($password) < 8) {
            $this->error('Password baru minimal harus 8 karakter.');

            return self::FAILURE;
        }

        $confirmation = (string) $this->secret('Ulangi password baru');
        if ($password !== $confirmation) {
            $this->error('Konfirmasi password tidak cocok.');

            return self::FAILURE;
        }

        $user->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();

        // Invalidate existing database sessions for this user so old sessions are logged out.
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->getKey())->delete();
        }

        $this->info("Password untuk '{$user->email}' berhasil diperbarui dan sesi lama telah dihapus.");

        return self::SUCCESS;
    }
}
