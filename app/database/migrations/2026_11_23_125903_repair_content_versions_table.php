<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('content_versions')->exists()) {
            throw new RuntimeException(
                'Tabel content_versions harus kosong sebelum diperbaiki.'
            );
        }

        Schema::table('content_versions', function (Blueprint $table) {
            $table->foreignId('content_id')
                ->constrained('contents')
                ->restrictOnDelete();

            $table->unsignedInteger('version_number');

            $table->string('source', 30)->default('manual');
            $table->string('headline')->nullable();
            $table->text('caption')->nullable();
            $table->text('script')->nullable();
            $table->text('visual_brief')->nullable();
            $table->text('call_to_action')->nullable();

            $table->jsonb('hashtags')->nullable();
            $table->jsonb('platform_overrides')->nullable();
            $table->jsonb('ai_metadata')->nullable();

            $table->string('language', 10)->default('id');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->unique(['content_id', 'version_number']);
            $table->index(['content_id', 'created_at']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Rollback otomatis dinonaktifkan untuk melindungi riwayat Content Versions.'
        );
    }
};
