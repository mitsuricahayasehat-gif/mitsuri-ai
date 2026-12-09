<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIGenerationLog extends Model
{
    protected $table = 'ai_generation_logs';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'request_id',
        'brand_id',
        'content_id',
        'content_version_id',
        'user_id',
        'provider',
        'model',
        'model_source',
        'prompt_version',
        'workflow_version',
        'status',
        'http_status',
        'duration_ms',
        'input_tokens',
        'output_tokens',
        'total_tokens',
        'estimated_cost',
        'currency',
        'error_type',
        'error_message',
        'metadata',
        'started_at',
        'completed_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PROCESSING,
        'currency' => 'IDR',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'generation_job_id' => 'integer',
            'attempt_number' => 'integer',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'total_tokens' => 'integer',
            'estimated_cost' => 'decimal:6',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function contentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeProcessing(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            self::STATUS_PROCESSING
        );
    }

    public function scopeSuccessful(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            self::STATUS_SUCCESS
        );
    }

    public function scopeFailed(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            self::STATUS_FAILED
        );
    }

    public function scopeForProvider(
        Builder $query,
        string $provider
    ): Builder {
        return $query->where(
            'provider',
            $provider
        );
    }

    public function scopeForBrand(
        Builder $query,
        int $brandId
    ): Builder {
        return $query->where(
            'brand_id',
            $brandId
        );
    }

    public function scopeToday(
        Builder $query,
        string $timezone = 'Asia/Jakarta'
    ): Builder {
        $start = now($timezone)->startOfDay();

        $end = $start->copy()->addDay();

        return $query
            ->where('started_at', '>=', $start->utc())
            ->where('started_at', '<', $end->utc());
    }

    public function scopeThisMonth(
        Builder $query,
        string $timezone = 'Asia/Jakarta'
    ): Builder {
        $start = now($timezone)->startOfMonth();

        $end = $start->copy()->addMonth();

        return $query
            ->where('started_at', '>=', $start->utc())
            ->where('started_at', '<', $end->utc());
    }

    public function isProcessing(): bool
    {
        return $this->status === self::STATUS_PROCESSING;
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function generationJob(): BelongsTo
    {
        return $this->belongsTo(
            AIGenerationJob::class,
            'generation_job_id'
        );
    }
}
