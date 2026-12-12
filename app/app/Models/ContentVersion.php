<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentVersion extends Model
{
    protected $fillable = [
        'content_id',
        'version_number',
        'source',
        'headline',
        'caption',
        'script',
        'visual_brief',
        'call_to_action',
        'hashtags',
        'platform_overrides',
        'ai_metadata',
        'language',
        'created_by',
        'approval_status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'platform_overrides' => 'array',
            'ai_metadata' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ContentImage::class, 'content_version_id');
    }

    public function aiGenerationJob(): HasOne
    {
        return $this->hasOne(
            AIGenerationJob::class,
            'content_version_id'
        );
    }
}
