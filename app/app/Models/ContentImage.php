<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ContentImage extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'content_version_id',
        'provider',
        'model',
        'prompt',
        'disk',
        'path',
        'width',
        'height',
        'mime_type',
        'file_size',
        'status',
        'is_selected',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'file_size' => 'integer',
            'is_selected' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function contentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
        ]);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
        ], true);
    }

    public function hasFile(): bool
    {
        return is_string($this->path) && trim($this->path) !== '';
    }

    public function previewUrl(): ?string
    {
        if (! $this->hasFile()) {
            return null;
        }

        return route('admin.content-images.show', ['contentImage' => $this->getKey()]);
    }

    public function publicUrl(): ?string
    {
        if (! $this->hasFile()) {
            return null;
        }

        $disk = $this->disk ?: 'public';

        if ($disk === 'public') {
            return '/storage/' . ltrim($this->path, '/');
        }

        return Storage::disk($disk)->url($this->path);
    }
}
