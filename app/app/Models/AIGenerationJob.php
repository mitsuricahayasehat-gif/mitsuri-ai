<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AIGenerationJob extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_RETRY_WAIT = 'retry_wait';

    public const STATUS_COOLDOWN_WAIT = 'cooldown_wait';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const ACTIVE_STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_PROCESSING,
        self::STATUS_RETRY_WAIT,
        self::STATUS_COOLDOWN_WAIT,
    ];

    public const TERMINAL_STATUSES = [
        self::STATUS_SUCCESS,
        self::STATUS_FAILED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'ai_generation_jobs';

    protected $attributes = [
        'status' => self::STATUS_QUEUED,
        'attempts' => 0,
        'max_attempts' => 2,
    ];

    protected $fillable = [
        'job_uuid',
        'content_id',
        'brand_id',
        'user_id',
        'provider',
        'model',
        'workflow_version',
        'queued_at',
        'deadline_at',
    ];

    protected $hidden = [
        'claim_token',
    ];

    protected function casts(): array
    {
        return [
            'content_id' => 'integer',
            'brand_id' => 'integer',
            'user_id' => 'integer',
            'content_version_id' => 'integer',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'last_http_status' => 'integer',
            'next_retry_at' => 'datetime',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'deadline_at' => 'datetime',
            'claim_expires_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(
            Content::class,
            'content_id'
        );
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(
            Brand::class,
            'brand_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id'
        );
    }

    public function contentVersion(): BelongsTo
    {
        return $this->belongsTo(
            ContentVersion::class,
            'content_version_id'
        );
    }

    public function generationLogs(): HasMany
    {
        return $this->hasMany(
            AIGenerationLog::class,
            'generation_job_id'
        )->orderBy('attempt_number');
    }

    public function scopeActive(
        Builder $query
    ): Builder {
        return $query->whereIn(
            'status',
            self::ACTIVE_STATUSES
        );
    }

    public function scopeTerminal(
        Builder $query
    ): Builder {
        return $query->whereIn(
            'status',
            self::TERMINAL_STATUSES
        );
    }

    public function scopeQueued(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            self::STATUS_QUEUED
        );
    }

    public function scopeProcessing(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            self::STATUS_PROCESSING
        );
    }

    public function scopeWaiting(
        Builder $query
    ): Builder {
        return $query->whereIn('status', [
            self::STATUS_RETRY_WAIT,
            self::STATUS_COOLDOWN_WAIT,
        ]);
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

    public function scopeForContent(
        Builder $query,
        int $contentId
    ): Builder {
        return $query->where(
            'content_id',
            $contentId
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

    public function scopeForProvider(
        Builder $query,
        string $provider
    ): Builder {
        return $query->where(
            'provider',
            strtolower(trim($provider))
        );
    }

    public function scopeDueForRetry(
        Builder $query
    ): Builder {
        return $query->waiting()
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->where('deadline_at', '>', now())
            ->whereColumn(
                'attempts',
                '<',
                'max_attempts'
            );
    }

    public function scopeExpired(
        Builder $query
    ): Builder {
        return $query->active()
            ->where('deadline_at', '<=', now());
    }

    public function scopeExpiredClaims(
        Builder $query
    ): Builder {
        return $query->processing()
            ->whereNotNull('claim_expires_at')
            ->where(
                'claim_expires_at',
                '<=',
                now()
            );
    }

    public function isActive(): bool
    {
        return in_array(
            $this->status,
            self::ACTIVE_STATUSES,
            true
        );
    }

    public function isTerminal(): bool
    {
        return in_array(
            $this->status,
            self::TERMINAL_STATUSES,
            true
        );
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    public function isExpired(): bool
    {
        return $this->deadline_at !== null
            && $this->deadline_at->lte(now());
    }

    public function hasRemainingAttempts(): bool
    {
        return $this->attempts < $this->max_attempts;
    }

    public function remainingAttempts(): int
    {
        return max(
            0,
            $this->max_attempts - $this->attempts
        );
    }

    public function hasValidClaim(): bool
    {
        return $this->status === self::STATUS_PROCESSING
            && $this->claim_token !== null
            && $this->claim_expires_at !== null
            && $this->claim_expires_at->gt(now());
    }
}
