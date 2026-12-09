<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'logo_path',
        'primary_color',
        'secondary_color',
        'accent_color',
        'website',
        'email',
        'phone',
        'whatsapp',
        'address',
        'instagram_username',
        'threads_username',
        'brand_voice',
        'target_audience',
        'content_guidelines',
        'timezone',
        'language',
        'settings',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function contentPlans(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContentPlan::class);
    }

    public function aiGenerationJobs(): HasMany
    {
        return $this->hasMany(
            AIGenerationJob::class,
            'brand_id'
        );
    }
}
