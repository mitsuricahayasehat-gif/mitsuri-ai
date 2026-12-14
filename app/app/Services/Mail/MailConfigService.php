<?php

namespace App\Services\Mail;

use App\Models\MailSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MailConfigService
{
    public const CACHE_KEY = 'mitsuri:mail_settings:current';

    public function current(bool $fresh = false): ?MailSetting
    {
        try {
            if (! Schema::hasTable('mail_settings')) {
                return null;
            }

            if ($fresh) {
                return MailSetting::query()->latest('id')->first();
            }

            return Cache::remember(
                self::CACHE_KEY,
                now()->addMinutes(10),
                static fn (): ?MailSetting => MailSetting::query()->latest('id')->first()
            );
        } catch (Throwable) {
            return null;
        }
    }

    public function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Ignore cache errors during CLI/bootstrap.
        }
    }

    public function apply(?MailSetting $setting = null, bool $force = false): void
    {
        try {
            $setting ??= $this->current();

            if (! $setting) {
                return;
            }

            if (! $force && ! $setting->is_active) {
                return;
            }

            $mailer = in_array($setting->mailer, ['smtp', 'log'], true)
                ? $setting->mailer
                : 'smtp';

            $overrides = [
                'mail.default' => $mailer,
            ];

            if ($mailer === 'smtp') {
                $overrides['mail.mailers.smtp.scheme'] = filled($setting->scheme) ? $setting->scheme : null;
                $overrides['mail.mailers.smtp.host'] = $setting->host;
                $overrides['mail.mailers.smtp.port'] = $setting->port ?: 465;
                $overrides['mail.mailers.smtp.username'] = $setting->username;
                $overrides['mail.mailers.smtp.password'] = $setting->password;
            }

            if (filled($setting->from_address)) {
                $overrides['mail.from.address'] = $setting->from_address;
            }

            if (filled($setting->from_name)) {
                $overrides['mail.from.name'] = $setting->from_name;
            }

            config($overrides);

            Mail::purge('smtp');
            Mail::purge($mailer);
        } catch (Throwable) {
            // Never break app boot if mail settings cannot be decrypted or loaded.
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, ?int $userId = null): MailSetting
    {
        $setting = MailSetting::query()->latest('id')->first() ?? new MailSetting();

        $setting->is_active = (bool) ($data['is_active'] ?? false);
        $setting->mailer = in_array($data['mailer'] ?? 'smtp', ['smtp', 'log'], true)
            ? (string) $data['mailer']
            : 'smtp';
        $setting->scheme = filled($data['scheme'] ?? null) ? (string) $data['scheme'] : null;
        $setting->host = filled($data['host'] ?? null) ? trim((string) $data['host']) : null;
        $setting->port = (int) ($data['port'] ?? 465);
        $setting->username = filled($data['username'] ?? null) ? trim((string) $data['username']) : null;
        $setting->from_address = filled($data['from_address'] ?? null) ? trim((string) $data['from_address']) : null;
        $setting->from_name = filled($data['from_name'] ?? null) ? trim((string) $data['from_name']) : null;
        $setting->updated_by = $userId;

        $newPassword = (string) ($data['password'] ?? '');
        if ($newPassword !== '') {
            $setting->password = $newPassword;
        }

        $setting->save();

        $this->clearCache();
        $this->apply($setting);

        return $setting->fresh();
    }
}
