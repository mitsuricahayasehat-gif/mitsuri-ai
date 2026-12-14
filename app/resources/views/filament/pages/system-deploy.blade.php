<x-filament-panels::page>
    @php
        $git = $statusData['git'] ?? null;
        $deploy = $statusData['deploy'] ?? null;
        $deployStatus = $deploy['status'] ?? 'idle';
        $isRunning = $deployStatus === 'running';
        $behindCount = (int) ($git['behind_count'] ?? 0);
        $isClean = (bool) ($git['is_clean'] ?? true);
    @endphp

    <style>
        .mitsuri-deploy {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .mitsuri-deploy .deploy-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 20px;
        }

        .mitsuri-deploy .deploy-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
        }

        .dark .mitsuri-deploy .deploy-card {
            background: #18181b;
            border-color: #3f3f46;
        }

        .mitsuri-deploy .deploy-card-title {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .mitsuri-deploy .deploy-meta {
            display: grid;
            grid-template-columns: 140px 1fr;
            gap: 8px 12px;
            font-size: 13px;
        }

        .mitsuri-deploy .deploy-meta-label {
            opacity: 0.7;
            font-weight: 600;
        }

        .mitsuri-deploy .deploy-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 700;
        }

        .mitsuri-deploy .badge-success {
            background: #dcfce7;
            color: #166534;
        }

        .mitsuri-deploy .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .mitsuri-deploy .badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .mitsuri-deploy .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }

        .mitsuri-deploy .badge-gray {
            background: #f3f4f6;
            color: #374151;
        }

        .mitsuri-deploy .deploy-alert {
            border-radius: 10px;
            padding: 14px 16px;
            font-size: 13px;
            border: 1px solid transparent;
        }

        .mitsuri-deploy .alert-warning {
            background: #fef3c7;
            border-color: #f59e0b;
            color: #92400e;
        }

        .mitsuri-deploy .alert-danger {
            background: #fee2e2;
            border-color: #ef4444;
            color: #991b1b;
        }

        .mitsuri-deploy .deploy-log {
            background: #09090b;
            color: #e4e4e7;
            border-radius: 10px;
            padding: 16px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 12px;
            line-height: 1.55;
            max-height: 420px;
            overflow: auto;
            white-space: pre-wrap;
            word-break: break-word;
        }
    </style>

    <div
        class="mitsuri-deploy"
        @if ($isRunning) wire:poll.3s="pollStatus" @endif
    >
        @if (! $isConfigured)
            <div class="deploy-alert alert-warning">
                <strong>Deploy Runner belum dikonfigurasi.</strong><br>
                Tambahkan <code>DEPLOY_RUNNER_URL</code> dan <code>DEPLOY_RUNNER_SECRET</code> (minimal 32 karakter) pada file <code>.env</code> Laravel serta aktifkan service <code>mitsuri-deploy-runner</code> di host Ubuntu (lihat <code>deploy/README.md</code>).
            </div>
        @endif

        @if ($errorMessage)
            <div class="deploy-alert alert-danger">
                <strong>Koneksi ke Deploy Runner bermasalah:</strong> {{ $errorMessage }}
            </div>
        @endif

        @if ($git && ! $isClean)
            <div class="deploy-alert alert-danger">
                <strong>Working tree di server Ubuntu tidak bersih.</strong>
                Tombol Pull &amp; Deploy dinonaktifkan otomatis untuk mencegah konflik atau kehilangan perubahan lokal.
                @if (! empty($git['dirty_files']))
                    <pre style="margin-top: 8px; font-size: 12px;">{{ implode("\n", $git['dirty_files']) }}</pre>
                @endif
            </div>
        @endif

        @if ($git && ! empty($git['fetch_error']))
            <div class="deploy-alert alert-warning">
                <strong>Git fetch terakhir gagal:</strong> {{ $git['fetch_error'] }}
            </div>
        @endif

        <div class="deploy-grid">
            <div class="deploy-card">
                <div class="deploy-card-title">
                    <span>Status Repository Server</span>
                    @if ($git)
                        @if (! $isClean)
                            <span class="deploy-badge badge-danger">Dirty</span>
                        @elseif ($behindCount > 0)
                            <span class="deploy-badge badge-info">{{ $behindCount }} commit baru</span>
                        @else
                            <span class="deploy-badge badge-success">Up to date</span>
                        @endif
                    @endif
                </div>

                @if ($git)
                    <div class="deploy-meta">
                        <div class="deploy-meta-label">Branch</div>
                        <div>
                            <code>{{ $git['branch'] ?: '-' }}</code>
                            @if (($git['branch'] ?? '') !== ($git['expected_branch'] ?? 'main'))
                                <span class="deploy-badge badge-danger">Harus {{ $git['expected_branch'] ?? 'main' }}</span>
                            @endif
                        </div>

                        <div class="deploy-meta-label">Commit Lokal</div>
                        <div>
                            <code>{{ $git['local_short'] ?: '-' }}</code>
                            @if (! empty($git['local_subject']))
                                — {{ $git['local_subject'] }}
                            @endif
                        </div>

                        <div class="deploy-meta-label">Tanggal Lokal</div>
                        <div>{{ $git['local_date'] ?: '-' }}</div>

                        <div class="deploy-meta-label">Commit GitHub</div>
                        <div>
                            <code>{{ $git['remote_short'] ?? '-' }}</code>
                            @if (! empty($git['remote_subject']))
                                — {{ $git['remote_subject'] }}
                            @endif
                        </div>

                        <div class="deploy-meta-label">Status Working Tree</div>
                        <div>{{ $isClean ? 'Bersih (aman untuk pull)' : 'Ada perubahan lokal' }}</div>
                    </div>
                @else
                    <p style="font-size: 13px; opacity: 0.7;">Belum ada data status repository.</p>
                @endif
            </div>

            <div class="deploy-card">
                <div class="deploy-card-title">
                    <span>Status Deploy Terakhir</span>
                    @if ($deployStatus === 'running')
                        <span class="deploy-badge badge-warning">Running...</span>
                    @elseif ($deployStatus === 'success')
                        <span class="deploy-badge badge-success">Success</span>
                    @elseif ($deployStatus === 'failed')
                        <span class="deploy-badge badge-danger">Failed</span>
                    @else
                        <span class="deploy-badge badge-gray">Idle</span>
                    @endif
                </div>

                @if ($deploy)
                    <div class="deploy-meta">
                        <div class="deploy-meta-label">Dijalankan oleh</div>
                        <div>{{ $deploy['requested_by'] ?? '-' }}</div>

                        <div class="deploy-meta-label">Mulai</div>
                        <div>{{ $deploy['started_at'] ?? '-' }}</div>

                        <div class="deploy-meta-label">Selesai</div>
                        <div>{{ $deploy['finished_at'] ?? ($isRunning ? 'Sedang berjalan...' : '-') }}</div>

                        <div class="deploy-meta-label">Migrasi DB</div>
                        <div>{{ ! empty($deploy['run_migrations']) ? 'Ya (migrate --force)' : 'Tidak' }}</div>

                        <div class="deploy-meta-label">Perubahan Commit</div>
                        <div>
                            @if (! empty($deploy['from_commit']) || ! empty($deploy['to_commit']))
                                <code>{{ substr((string) ($deploy['from_commit'] ?? '-'), 0, 7) }}</code>
                                &rarr;
                                <code>{{ substr((string) ($deploy['to_commit'] ?? '-'), 0, 7) }}</code>
                            @else
                                -
                            @endif
                        </div>

                        <div class="deploy-meta-label">Exit Code</div>
                        <div>{{ $deploy['exit_code'] !== null ? $deploy['exit_code'] : '-' }}</div>
                    </div>
                @else
                    <p style="font-size: 13px; opacity: 0.7;">Belum pernah menjalankan deploy dari web.</p>
                @endif
            </div>
        </div>

        <div class="deploy-card">
            <div class="deploy-card-title">
                <span>Log Output Deploy Terakhir</span>
                @if ($isRunning)
                    <span class="deploy-badge badge-warning">Auto-refresh 3 detik</span>
                @endif
            </div>

            <div class="deploy-log">{{ ! empty($deploy['log_tail']) ? $deploy['log_tail'] : 'Belum ada log deploy.' }}</div>
        </div>
    </div>
</x-filament-panels::page>
