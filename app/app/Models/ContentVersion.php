<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
    ];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'platform_overrides' => 'array',
            'ai_metadata' => 'array',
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

    public function aiGenerationJob(): HasOne
    {
        return $this->hasOne(
            AIGenerationJob::class,
            'content_version_id'
        );
    }
}
