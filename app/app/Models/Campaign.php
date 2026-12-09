<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Campaign extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'brand_id',
        'name',
        'slug',
        'description',
        'objective',
        'campaign_type',
        'promotion_details',
        'terms_conditions',
        'target_audience',
        'call_to_action',
        'start_date',
        'end_date',
        'platforms',
        'budget',
        'currency',
        'status',
        'schedule_type',
        'active_days',
        'start_time',
        'end_time',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'platforms' => 'array',
            'budget' => 'decimal:2',
            'active_days' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Campaign $campaign): void {

            if ($campaign->schedule_type === null ||
                $campaign->schedule_type === 'daily') {
                $campaign->active_days = null;
                $campaign->start_time = null;
                $campaign->end_time = null;
            }

            if ($campaign->schedule_type === 'days') {
                $campaign->start_time = null;
                $campaign->end_time = null;
            }

            if (is_array($campaign->active_days)) {
                $days = array_unique(
                    array_map('intval', $campaign->active_days)
                );

                sort($days);

                $campaign->active_days = array_values($days);
            }
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
