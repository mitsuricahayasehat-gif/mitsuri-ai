<x-filament-panels::page>
    <style>
        .mitsuri-mail-settings {
            display: flex;
            flex-direction: column;
            gap: 20px;
            max-width: 920px;
        }

        .mitsuri-mail-settings .mail-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 22px;
        }

        .dark .mitsuri-mail-settings .mail-card {
            background: #18181b;
            border-color: #3f3f46;
        }

        .mitsuri-mail-settings .mail-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }

        .mitsuri-mail-settings .mail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 16px;
        }

        .mitsuri-mail-settings .field-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .mitsuri-mail-settings .field-group label {
            font-size: 13px;
            font-weight: 600;
        }

        .mitsuri-mail-settings .field-group input,
        .mitsuri-mail-settings .field-group select {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #ffffff;
            color: #111827;
            font-size: 14px;
        }

        .dark .mitsuri-mail-settings .field-group input,
        .dark .mitsuri-mail-settings .field-group select {
            background: #27272a;
            border-color: #52525b;
            color: #f4f4f5;
        }

        .mitsuri-mail-settings .field-help {
            font-size: 12px;
            opacity: 0.72;
        }

        .mitsuri-mail-settings .field-error {
            font-size: 12px;
            color: #dc2626;
            font-weight: 600;
        }

        .mitsuri-mail-settings .toggle-row {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 14px;
            border-radius: 10px;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            margin-bottom: 18px;
        }

        .dark .mitsuri-mail-settings .toggle-row {
            background: #27272a;
            border-color: #3f3f46;
        }

        .mitsuri-mail-settings .mail-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 700;
        }

        .mitsuri-mail-settings .badge-success {
            background: #dcfce7;
            color: #166534;
        }

        .mitsuri-mail-settings .badge-gray {
            background: #f3f4f6;
            color: #374151;
        }

        .mitsuri-mail-settings .mail-alert {
            border-radius: 10px;
            padding: 14px 16px;
            font-size: 13px;
            background: #fef3c7;
            border: 1px solid #f59e0b;
            color: #92400e;
        }

        .mitsuri-mail-settings .form-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid #e5e7eb;
        }

        .dark .mitsuri-mail-settings .form-actions {
            border-color: #3f3f46;
        }
    </style>

    <div class="mitsuri-mail-settings">
        @if (! $tableReady)
            <div class="mail-alert">
                <strong>Tabel <code>mail_settings</code> belum ada di database.</strong><br>
                Jalankan migrasi database terlebih dahulu (centang opsi <em>Jalankan php artisan migrate --force</em> di menu <strong>System → Pull &amp; Deploy</strong>, atau jalankan <code>php artisan migrate --force</code> di server).
            </div>
        @endif

        <form wire:submit="save" class="mail-card">
            <div class="mail-card-header">
                <div>
                    <h2 style="font-size: 17px; font-weight: 700;">Konfigurasi Server SMTP</h2>
                    <p class="field-help" style="margin-top: 4px;">
                        Password SMTP disimpan terenkripsi di database (menggunakan <code>APP_KEY</code>) tanpa perlu mengubah file <code>.env</code>.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 10px;">
                    @if ($is_active)
                        <span class="mail-badge badge-success">Aktif dari Dashboard</span>
                    @else
                        <span class="mail-badge badge-gray">Fallback ke .env</span>
                    @endif

                    <x-filament::button
                        type="button"
                        color="gray"
                        size="sm"
                        wire:click="applyGmailPreset"
                    >
                        Preset Gmail (SSL 465)
                    </x-filament::button>
                </div>
            </div>

            <label class="toggle-row">
                <input
                    type="checkbox"
                    wire:model.live="is_active"
                    style="width: 18px; height: 18px; margin-top: 2px;"
                >
                <div>
                    <div style="font-weight: 700; font-size: 14px;">
                        Aktifkan Pengaturan Email dari Dashboard
                    </div>
                    <div class="field-help">
                        Jika aktif, seluruh email sistem (termasuk link <strong>Forgot Password</strong>) menggunakan pengaturan di bawah ini, menggantikan konfigurasi <code>MAIL_*</code> di <code>.env</code>.
                    </div>
                </div>
            </label>

            <div class="mail-grid">
                <div class="field-group">
                    <label for="mail-mailer">Mail Driver</label>
                    <select id="mail-mailer" wire:model.live="mailer">
                        <option value="smtp">SMTP (Kirim email asli)</option>
                        <option value="log">Log (Hanya catat ke laravel.log)</option>
                    </select>
                    @error('mailer') <div class="field-error">{{ $message }}</div> @enderror
                </div>

                <div class="field-group">
                    <label for="mail-scheme">Enkripsi / Scheme</label>
                    <select id="mail-scheme" wire:model="scheme">
                        <option value="smtps">SMTPS — SSL/TLS (Port 465, Gmail)</option>
                        <option value="smtp">SMTP — STARTTLS (Port 587)</option>
                        <option value="">Tanpa enkripsi (tidak disarankan)</option>
                    </select>
                    @error('scheme') <div class="field-error">{{ $message }}</div> @enderror
                </div>

                <div class="field-group">
                    <label for="mail-host">SMTP Host</label>
                    <input
                        id="mail-host"
                        type="text"
                        wire:model="host"
                        placeholder="smtp.gmail.com"
                    >
                    @error('host') <div class="field-error">{{ $message }}</div> @enderror
                </div>

                <div class="field-group">
                    <label for="mail-port">SMTP Port</label>
                    <input
                        id="mail-port"
                        type="number"
                        wire:model="port"
                        placeholder="465"
                        min="1"
                        max="65535"
                    >
                    @error('port') <div class="field-error">{{ $message }}</div> @enderror
                </div>

                <div class="field-group">
                    <label for="mail-username">SMTP Username</label>
                    <input
                        id="mail-username"
                        type="text"
                        wire:model="username"
                        placeholder="email-anda@gmail.com"
                        autocomplete="off"
                    >
                    @error('username') <div class="field-error">{{ $message }}</div> @enderror
                </div>

                <div class="field-group">
                    <label for="mail-password">
                        SMTP Password / App Password
                        @if ($hasStoredPassword)
                            <span class="mail-badge badge-success" style="margin-left: 6px;">Tersimpan</span>
                        @endif
                    </label>
                    <input
                        id="mail-password"
                        type="password"
                        wire:model="password"
                        placeholder="{{ $hasStoredPassword ? 'Kosongkan jika tidak ingin mengganti' : 'App Password 16 karakter' }}"
                        autocomplete="new-password"
                    >
                    <div class="field-help">
                        @if ($hasStoredPassword)
                            Password lama tetap aman tersimpan jika kolom ini dikosongkan.
                        @else
                            Untuk Gmail, gunakan <strong>App Password</strong> (bukan password login akun Google biasa).
                        @endif
                    </div>
                    @error('password') <div class="field-error">{{ $message }}</div> @enderror
                </div>

                <div class="field-group">
                    <label for="mail-from-address">From Address</label>
                    <input
                        id="mail-from-address"
                        type="email"
                        wire:model="from_address"
                        placeholder="email-anda@gmail.com"
                    >
                    @error('from_address') <div class="field-error">{{ $message }}</div> @enderror
                </div>

                <div class="field-group">
                    <label for="mail-from-name">From Name</label>
                    <input
                        id="mail-from-name"
                        type="text"
                        wire:model="from_name"
                        placeholder="Mitsuri AI"
                    >
                    @error('from_name') <div class="field-error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="form-actions">
                <div class="field-help">
                    @if ($lastUpdatedAt)
                        Terakhir diperbarui: {{ $lastUpdatedAt }}
                        @if ($lastUpdatedBy)
                            oleh <strong>{{ $lastUpdatedBy }}</strong>
                        @endif
                    @else
                        Belum ada pengaturan email yang disimpan di database.
                    @endif
                </div>

                <x-filament::button
                    type="submit"
                    color="primary"
                    :disabled="! $tableReady"
                >
                    Simpan Pengaturan Email
                </x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
