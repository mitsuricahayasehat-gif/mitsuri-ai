<?php

namespace App\Filament\Pages;

use App\Services\Deployment\DeployRunnerClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use RuntimeException;
use UnitEnum;

class SystemDeploy extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cloud-arrow-down';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Pull & Deploy';

    protected static ?string $title = 'Pull & Deploy Server';

    protected static ?int $navigationSort = 99;

    protected string $view = 'filament.pages.system-deploy';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $statusData = null;

    public ?string $errorMessage = null;

    public bool $isConfigured = false;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);

        $client = app(DeployRunnerClient::class);
        $this->isConfigured = $client->isConfigured();

        if ($this->isConfigured) {
            $this->loadStatus(fetch: false);
        }
    }

    public function pollStatus(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);

        if (! $this->isConfigured) {
            return;
        }

        $this->loadStatus(fetch: false);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkUpdate')
                ->label('Cek Update GitHub')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->disabled(fn (): bool => ! $this->isConfigured || $this->isDeployRunning())
                ->action(function (): void {
                    abort_unless((bool) auth()->user()?->is_admin, 403);

                    $this->loadStatus(fetch: true);

                    if ($this->errorMessage !== null) {
                        Notification::make()
                            ->title('Gagal memeriksa update GitHub')
                            ->body($this->errorMessage)
                            ->danger()
                            ->send();

                        return;
                    }

                    $git = $this->statusData['git'] ?? [];
                    if (! empty($git['fetch_error'])) {
                        Notification::make()
                            ->title('Fetch GitHub gagal')
                            ->body((string) $git['fetch_error'])
                            ->warning()
                            ->send();

                        return;
                    }

                    $behind = (int) ($git['behind_count'] ?? 0);

                    Notification::make()
                        ->title($behind > 0 ? "Tersedia {$behind} commit baru di GitHub" : 'Server sudah up to date')
                        ->body(
                            $behind > 0
                                ? 'Klik "Pull & Deploy" untuk memperbarui kode di server Ubuntu.'
                                : 'Commit lokal sudah sama dengan origin/' . ($git['expected_branch'] ?? 'main') . '.'
                        )
                        ->color($behind > 0 ? 'info' : 'success')
                        ->send();
                }),

            Action::make('pullAndDeploy')
                ->label('Pull & Deploy')
                ->icon('heroicon-o-cloud-arrow-down')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Pull & Deploy dari GitHub?')
                ->modalDescription(
                    'Server Ubuntu akan menjalankan git pull --ff-only dari branch main, install Composer jika composer.lock berubah, clear cache Laravel, dan restart queue worker. File .env, database, dan volume n8n tidak akan diubah.'
                )
                ->modalSubmitActionLabel('Ya, Jalankan Deploy')
                ->schema([
                    Checkbox::make('run_migrations')
                        ->label('Jalankan php artisan migrate --force')
                        ->helperText('Aktifkan hanya jika commit terbaru membawa migrasi database baru dan backup sudah siap.')
                        ->default(false),
                ])
                ->disabled(fn (): bool => ! $this->isConfigured || $this->isDeployRunning() || ! $this->isWorkingTreeClean())
                ->action(function (array $data): void {
                    abort_unless((bool) auth()->user()?->is_admin, 403);

                    $user = auth()->user();
                    $actor = trim(($user?->name ?? 'Admin') . ($user?->email ? " <{$user->email}>" : ''));
                    $runMigrations = (bool) ($data['run_migrations'] ?? false);

                    try {
                        app(DeployRunnerClient::class)->triggerDeploy($runMigrations, $actor);

                        $this->loadStatus(fetch: false);

                        Notification::make()
                            ->title('Deploy dimulai di server Ubuntu')
                            ->body('Halaman ini akan memperbarui status dan log secara otomatis setiap 3 detik.')
                            ->success()
                            ->send();
                    } catch (RuntimeException $exception) {
                        $this->loadStatus(fetch: false);

                        Notification::make()
                            ->title('Deploy tidak dapat dijalankan')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    public function isDeployRunning(): bool
    {
        return ($this->statusData['deploy']['status'] ?? null) === 'running';
    }

    public function isWorkingTreeClean(): bool
    {
        if ($this->statusData === null) {
            return true;
        }

        return (bool) ($this->statusData['git']['is_clean'] ?? false);
    }

    private function loadStatus(bool $fetch): void
    {
        try {
            $this->statusData = app(DeployRunnerClient::class)->status($fetch);
            $this->errorMessage = null;
        } catch (RuntimeException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }
}
