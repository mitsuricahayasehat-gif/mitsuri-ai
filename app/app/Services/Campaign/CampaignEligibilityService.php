<?php

namespace App\Services\Campaign;

use App\Models\Campaign;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

class CampaignEligibilityService
{
    public function isEligibleAt(
        Campaign $campaign,
        CarbonInterface $dateTime
    ): bool {
        $brand = $campaign->brand;

        if (!$brand || !$brand->is_active || $brand->trashed()) {
            return false;
        }

        if ($campaign->status !== 'active' || $campaign->trashed()) {
            return false;
        }

        $time = CarbonImmutable::instance($dateTime)
            ->setTimezone($brand->timezone ?: 'Asia/Jakarta');

        $date = $time->toDateString();

        if (
            $campaign->start_date &&
            $date < $campaign->start_date->toDateString()
        ) {
            return false;
        }

        if (
            $campaign->end_date &&
            $date > $campaign->end_date->toDateString()
        ) {
            return false;
        }

        if ($campaign->schedule_type === 'daily') {
            return true;
        }

        if (!in_array(
            $campaign->schedule_type,
            ['days', 'custom'],
            true
        )) {
            return false;
        }

        $days = $campaign->active_days ?? [];

        if (
            empty($days) ||
            array_diff($days, [1, 2, 3, 4, 5, 6, 7])
        ) {
            return false;
        }

        if (!in_array(
            $time->dayOfWeekIso,
            array_map('intval', $days),
            true
        )) {
            return false;
        }

        if ($campaign->schedule_type === 'days') {
            return true;
        }

        if (!$campaign->start_time || !$campaign->end_time) {
            return false;
        }

        $current = $time->format('H:i:s');
        $start = substr((string) $campaign->start_time, 0, 8);
        $end = substr((string) $campaign->end_time, 0, 8);

        if ($start >= $end) {
            return false;
        }

        return $current >= $start && $current < $end;
    }

    public function isCurrentlyActive(
        Campaign $campaign
    ): bool {
        return $this->isEligibleAt(
            $campaign,
            CarbonImmutable::now()
        );
    }

    public function getActiveCampaigns(
        ?int $brandId = null,
        ?CarbonInterface $dateTime = null
    ): Collection {
        $dateTime ??= CarbonImmutable::now();

        return Campaign::query()
            ->with('brand')
            ->where('status', 'active')
            ->when(
                $brandId !== null,
                fn ($query) => $query->where('brand_id', $brandId)
            )
            ->get()
            ->filter(
                fn (Campaign $campaign) =>
                    $this->isEligibleAt($campaign, $dateTime)
            )
            ->values();
    }
}
