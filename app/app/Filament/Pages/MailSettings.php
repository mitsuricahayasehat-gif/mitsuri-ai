<?php

namespace App\Filament\Pages;

use App\Services\Mail\MailConfigService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;
use UnitEnum;

class MailSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Mail Settings';

    protected static ?string $title = 'Pengaturan Email (SMTP)';

    protected static ?int $navigationSort = 98;

    protected string $view = 'filament.pages.mail-settings';

    public bool $tableReady = false;

    public bool $is_active = false;

    public string $mailer = 'smtp';

    public string $scheme = 'smtps';

    public string $host = 'smtp.gmail.com';

    public int|string $port = 465;

    public string $username = '';

    public string $password = '';

    public string $from_address = '';

    public string $from_name = 'Mitsuri AI';

    public bool $hasStoredPassword = false;

    public ?string $lastUpdatedAt = null;

    public ?string $lastUpdatedBy = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);

        $this->tableReady = Schema::hasTable('mail_settings');

        if (! $this->tableReady) {
            return;
        }

        $this->loadFromDatabase();
    }

    public function applyGmailPreset(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);

        $this->mailer = 'smtp';
        $this->scheme = 'smtps';
        $this->host = 'smtp.gmail.com';
        $this->port = 465;
        $this->is_active = true;

        Notification::make()
            ->title('Preset Gmail (SSL 465) diterapkan')
            ->body('Lengkapi Username, App Password 16 karakter, dan From Address lalu klik Simpan.')
            ->info()
            ->send();
    }

    public function save(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);

        if (! $this->tableReady) {
            Notification::make()
                ->title('Tabel mail_settings belum tersedia')
                ->body('Jalankan php artisan migrate terlebih dahulu (atau aktifkan opsi migrasi saat Pull & Deploy).')
                ->danger()
                ->send();

            return;
        }

        $validated = $this->validate([
            'is_active' => ['boolean'],
            'mailer' => ['required', 'in:smtp,log'],
            'scheme' => ['nullable', 'in:smtps,smtp,'],
            'host' => ['required_if:mailer,smtp', 'nullable', 'string', 'max:255'],
            'port' => ['required_if:mailer,smtp', 'nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['required_if:is_active,true', 'nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
        ], [
            'host.required_if' => 'SMTP Host wajib diisi jika driver adalah SMTP.',
            'port.required_if' => 'SMTP Port wajib diisi jika driver adalah SMTP.',
            'from_address.required_if' => 'From Address wajib diisi saat pengaturan email diaktifkan.',
            'from_address.email' => 'Format From Address harus berupa alamat email yang valid.',
        ]);

        if (
            $this->is_active
            && $this->mailer === 'smtp'
            && trim($this->username) !== ''
            && $this->password === ''
            && ! $this->hasStoredPassword
        ) {
            $this->addError('password', 'SMTP Password / App Password wajib diisi untuk pertama kali.');

            return;
        }

        app(MailConfigService::class)->save($validated, auth()->id());

        $this->password = '';
        $this->loadFromDatabase();

        Notification::make()
            ->title('Pengaturan email berhasil disimpan')
            ->body(
                $this->is_active
                    ? 'Konfigurasi SMTP dari dashboard sekarang aktif dan langsung dipakai untuk Forgot Password & email sistem.'
                    : 'Pengaturan disimpan dalam status nonaktif (sistem masih memakai konfigurasi .env).'
            )
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTestEmail')
                ->label('Kirim Email Test')
                ->icon('heroicon-o-paper-airplane')
                ->color('info')
                ->disabled(fn (): bool => ! $this->tableReady)
                ->modalHeading('Kirim Email Test')
                ->modalDescription('Mengirim email uji menggunakan konfigurasi yang saat ini tersimpan di Mail Settings.')
                ->modalSubmitActionLabel('Kirim Sekarang')
                ->schema([
                    TextInput::make('recipient')
                        ->label('Email Tujuan')
                        ->email()
                        ->required()
                        ->default(fn (): string => (string) (auth()->user()?->email ?? '')),
                ])
                ->action(function (array $data): void {
                    abort_unless((bool) auth()->user()?->is_admin, 403);

                    $service = app(MailConfigService::class);
                    $setting = $service->current(fresh: true);

                    if (! $setting) {
                        Notification::make()
                            ->title('Belum ada pengaturan tersimpan')
                            ->body('Simpan pengaturan SMTP terlebih dahulu sebelum mengirim email test.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $service->apply($setting, force: true);

                    $recipient = trim((string) $data['recipient']);

                    try {
                        Mail::raw(
                            "Halo,\n\nIni adalah email uji dari Mitsuri AI Admin Panel.\n"
                            . 'Waktu kirim: ' . now('Asia/Jakarta')->format('d M Y H:i:s') . " WIB\n"
                            . 'Mailer: ' . $setting->mailer . "\n\n"
                            . 'Jika email ini masuk ke inbox Anda, fitur Forgot Password sudah siap digunakan.',
                            static function ($message) use ($recipient): void {
                                $message->to($recipient)
                                    ->subject('[Mitsuri AI] Test Pengaturan Email SMTP');
                            }
                        );

                        Notification::make()
                            ->title('Email test berhasil dikirim')
                            ->body("Silakan periksa inbox/spam pada {$recipient}.")
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        $rawMessage = $exception->getMessage();
                        if (filled($setting->password)) {
                            $rawMessage = str_replace((string) $setting->password, '***', $rawMessage);
                        }
                        $safeMessage = mb_substr($rawMessage, 0, 300);

                        Notification::make()
                            ->title('Gagal mengirim email test')
                            ->body($safeMessage ?: 'Terjadi kesalahan saat menghubungi server SMTP.')
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    private function loadFromDatabase(): void
    {
        $setting = app(MailConfigService::class)->current(fresh: true);

        if (! $setting) {
            $this->hasStoredPassword = false;
            $this->from_address = (string) config('mail.from.address', '');
            $this->from_name = (string) config('mail.from.name', 'Mitsuri AI');

            return;
        }

        $setting->loadMissing('updatedBy');

        $this->is_active = (bool) $setting->is_active;
        $this->mailer = (string) ($setting->mailer ?: 'smtp');
        $this->scheme = (string) ($setting->scheme ?? 'smtps');
        $this->host = (string) ($setting->host ?? 'smtp.gmail.com');
        $this->port = (int) ($setting->port ?: 465);
        $this->username = (string) ($setting->username ?? '');
        $this->from_address = (string) ($setting->from_address ?? '');
        $this->from_name = (string) ($setting->from_name ?? 'Mitsuri AI');
        $this->hasStoredPassword = $setting->hasStoredPassword();
        $this->lastUpdatedAt = $setting->updated_at?->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB';
        $this->lastUpdatedBy = $setting->updatedBy?->name;
    }
}
