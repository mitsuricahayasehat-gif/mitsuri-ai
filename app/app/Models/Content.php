<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Content extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'brand_id',
        'content_plan_id',
        'campaign_id',
        'title',
        'slug',
        'content_type',
        'format',
        'brief',
        'objective',
        'target_audience',
        'target_platforms',
        'planned_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'target_platforms' => 'array',
            'planned_date' => 'date',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function contentPlan(): BelongsTo
    {
        return $this->belongsTo(ContentPlan::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContentVersion::class);
    }

    public function aiGenerationJobs(): HasMany
    {
        return $this->hasMany(
            AIGenerationJob::class,
            'content_id'
        );
    }
}
