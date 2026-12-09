<?php

namespace Tests\Unit\Campaign;

use App\Models\Brand;
use App\Models\Campaign;
use App\Services\Campaign\CampaignEligibilityService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CampaignEligibilityTest extends TestCase
{
    #[DataProvider('scenarios')]
    public function test_campaign_eligibility(
        string $dateTime,
        array $overrides,
        bool $brandActive,
        bool $expected
    ): void {
        $brand = new Brand();

        $brand->forceFill([
            'name' => 'Mitsuri Test',
            'is_active' => $brandActive,
            'timezone' => 'Asia/Jakarta',
        ]);

        $campaign = new Campaign();

        $campaign->forceFill(array_replace([
            'name' => 'Happy Hour Test',
            'status' => 'active',
            'schedule_type' => 'custom',
            'active_days' => [1, 2, 3, 4, 5],
            'start_time' => '10:00:00',
            'end_time' => '14:00:00',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ], $overrides));

        $campaign->setRelation('brand', $brand);

        $service = new CampaignEligibilityService();

        $result = $service->isEligibleAt(
            $campaign,
            CarbonImmutable::parse($dateTime, 'Asia/Jakarta')
        );

        $this->assertSame($expected, $result);
    }

    public static function scenarios(): array
    {
        return [
            'Monday 11 AM' => [
                '2026-11-23 11:00:00', [], true, true,
            ],

            'Monday before opening' => [
                '2026-11-23 09:59:59', [], true, false,
            ],

            'Monday start boundary' => [
                '2026-11-23 10:00:00', [], true, true,
            ],

            'Monday before closing' => [
                '2026-11-23 13:59:59', [], true, true,
            ],

            'Monday end boundary' => [
                '2026-11-23 14:00:00', [], true, false,
            ],

            'Saturday' => [
                '2026-11-21 11:00:00', [], true, false,
            ],

            'Sunday' => [
                '2026-11-22 11:00:00', [], true, false,
            ],

            'Draft campaign' => [
                '2026-11-23 11:00:00',
                ['status' => 'draft'], true, false,
            ],

            'Paused campaign' => [
                '2026-11-23 11:00:00',
                ['status' => 'paused'], true, false,
            ],

            'Inactive brand' => [
                '2026-11-23 11:00:00', [], false, false,
            ],

            'Expired campaign' => [
                '2026-12-01 11:00:00', [], true, false,
            ],

            'Before campaign starts' => [
                '2026-10-30 11:00:00', [], true, false,
            ],

            'Missing schedule' => [
                '2026-11-23 11:00:00',
                ['schedule_type' => null], true, false,
            ],

            'Daily campaign' => [
                '2026-11-22 15:00:00',
                ['schedule_type' => 'daily'], true, true,
            ],

            'Selected days all day' => [
                '2026-11-23 18:00:00',
                ['schedule_type' => 'days'], true, true,
            ],

            'Missing active days' => [
                '2026-11-23 11:00:00',
                ['active_days' => []], true, false,
            ],

            'Invalid time range' => [
                '2026-11-23 11:00:00',
                ['end_time' => '09:00:00'], true, false,
            ],

            'Missing start time' => [
                '2026-11-23 11:00:00',
                ['start_time' => null], true, false,
            ],

            'Deleted campaign' => [
                '2026-11-23 11:00:00',
                ['deleted_at' => '2026-11-22 12:00:00'],
                true, false,
            ],

            'Last campaign date' => [
                '2026-11-30 11:00:00', [], true, true,
            ],
        ];
    }
}
