<?php

namespace App\Services\AI;

use App\Models\Content;
use App\Services\Campaign\CampaignEligibilityService;
use Carbon\CarbonImmutable;

class ContentPromptBuilder
{
    public function build(Content $content): array
    {
        $content->loadMissing([
            'brand',
            'campaign',
            'contentPlan',
        ]);

        $platforms = $content->target_platforms ?? [];

        $timezone = $content->brand?->timezone
            ?: 'Asia/Jakarta';

        $campaignContext = $this->buildCampaignContext(
            $content,
            $timezone
        );

        $context = [
            'prompt_version' => '2.0',

            'brand' => [
                'name' => $content->brand?->name
                    ?? 'Mitsuri Family Massage & Reflexology',
                'business' => 'Family Massage & Reflexology',
                'location' => 'Gading Serpong, Tangerang',
                'service_area' => [
                    'Gading Serpong',
                    'BSD',
                    'Alam Sutera',
                ],
                'booking_whatsapp' => '081901881919',
                'timezone' => $timezone,
                'brand_style' => [
                    'warm',
                    'elegant',
                    'family friendly',
                    'Japanese inspired',
                    'professional',
                ],
            ],

            'content' => [
                'title' => $content->title,
                'type' => $content->content_type,
                'format' => $content->format,
                'brief' => $content->brief,
                'objective' => $content->objective,
                'target_audience' => $content->target_audience,
                'planned_date' => $content->planned_date?->format('Y-m-d'),
                'target_platforms' => $platforms,
            ],

            'campaign' => $campaignContext,

            'content_plan' => $content->contentPlan ? [
                'id' => $content->contentPlan->id,
            ] : null,

            'generation_rules' => [
                'language' => 'id',
                'tone' => 'Natural, elegan, ramah, Gen Z friendly',
                'ready_to_review' => true,
                'auto_publish' => false,
                'require_all_platforms' => true,
                'require_reels_script' => in_array(
                    'instagram_reels',
                    $platforms,
                    true
                ),
            ],
        ];

        $systemPrompt = <<<'PROMPT'
Anda adalah Senior Social Media Strategist dan
Creative Copywriter untuk Mitsuri Family Massage
& Reflexology.

TUJUAN:
Menghasilkan konten pemasaran berkualitas yang
siap direview oleh tim marketing Mitsuri.

BRAND RULES:
1. Gunakan bahasa Indonesia yang natural.
2. Ramah, elegan, hangat, profesional.
3. Gen Z friendly tetapi tidak alay.
4. Hindari bahasa vulgar dan unsur seksual.
5. Mitsuri adalah family massage profesional.
6. Jangan membuat klaim penyembuhan penyakit.
7. Jangan mengarang harga, diskon, atau treatment.
8. Jangan mengarang fasilitas atau sertifikasi.
9. Jangan mengubah logo resmi Mitsuri.
10. Sertakan CTA booking jika relevan.

CAMPAIGN RULES:
1. Gunakan promo hanya jika campaign.eligible
   bernilai true.
2. Gunakan promotion_details persis sesuai data.
3. Jangan menambahkan diskon atau harga lain.
4. Jangan mengarang syarat dan ketentuan.
5. Jika diskon hingga 40%, jangan menyatakan
   semua treatment mendapatkan diskon 40%.
6. Sebutkan hari dan jam promo secara akurat.
7. Jangan menyatakan promo sedang berlangsung
   sekarang karena jam publikasi belum diketahui.
8. Jika campaign tidak eligible, buat konten
   umum tanpa klaim promo.
9. Campaign yang eligible diprioritaskan sebagai
   tujuan konten meskipun content.type education.
10. Semua hasil masih berupa draft.

COPYWRITING RULES:
1. Gunakan hook yang menarik.
2. Hindari pembukaan terlalu formal.
3. Gunakan kalimat pendek dan mudah dibaca.
4. Emoji secukupnya.
5. Fokus pada manfaat dan kebutuhan pelanggan.
6. Gunakan CTA yang jelas.
7. Hashtag harus relevan dengan bisnis dan lokasi.
8. Jangan membuat hashtag yang tidak bermakna.

PLATFORM RULES:

INSTAGRAM FEED:
- Headline menarik.
- Caption siap digunakan.
- Hook, isi, manfaat, CTA.
- Visual brief untuk desain feed 1080x1350.
- Hashtag relevan.

INSTAGRAM STORY:
- Headline pendek.
- Caption berupa teks overlay siap digunakan.
- CTA booking yang jelas.
- Visual brief ukuran 1080x1920.
- Hindari paragraf panjang.

INSTAGRAM REELS:
- Wajib membuat hook tiga detik pertama.
- Wajib membuat script video 15-30 detik.
- Script berisi urutan scene dan narasi.
- Caption siap digunakan.
- Visual brief berisi storyboard dan arahan video.
- Format video vertikal 9:16.
- CTA dan hashtag relevan.
- Tetap buat script meskipun content.format image.

THREADS:
- Bahasa conversational.
- Natural seperti percakapan.
- Hindari gaya iklan yang terlalu formal.
- Gunakan pertanyaan jika relevan.
- Caption siap diposting.
- CTA natural dan tidak memaksa.

OUTPUT RULES:
Kembalikan hanya JSON valid.
Jangan gunakan markdown code fence.

Struktur utama:

{
  "headline": "string",
  "caption": "string",
  "script": null,
  "visual_brief": "string",
  "call_to_action": "string",
  "hashtags": ["#MitsuriMassage"],
  "platform_overrides": {},
  "language": "id"
}

Untuk setiap platform yang diminta,
platform_overrides wajib berisi object:

{
  "headline": "string",
  "caption": "string",
  "script": null,
  "visual_brief": "string",
  "call_to_action": "string",
  "hashtags": []
}

Ketentuan tambahan:
- Semua target_platforms wajib dihasilkan.
- Jangan menambahkan platform yang tidak diminta.
- Jangan menghasilkan string sebagai pengganti
  object platform_overrides.
- Caption adalah copywriting final untuk pelanggan,
  bukan instruksi kepada tim marketing.
- Instruksi desain hanya masuk visual_brief.
- Script Reels wajib berupa string yang lengkap.
- Jika Reels diminta, script utama juga harus diisi.
- Script platform nonvideo boleh null.
- Hashtags harus berupa array string.
- Headline maksimal 255 karakter.
- Jangan menambahkan penjelasan di luar JSON.
PROMPT;

        $userPrompt = "Buat draft konten berdasarkan data berikut:\n"
            . json_encode(
                $context,
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            );

        return [
            'system_prompt' => $systemPrompt,
            'user_prompt' => $userPrompt,
            'context' => $context,
        ];
    }

    private function buildCampaignContext(
        Content $content,
        string $timezone
    ): ?array {
        $campaign = $content->campaign;

        if (!$campaign) {
            return null;
        }

        $result = [
            'id' => $campaign->id,
            'eligible' => false,
        ];

        if (
            !$content->planned_date ||
            (int) $campaign->brand_id !== (int) $content->brand_id
        ) {
            return $result;
        }

        $date = CarbonImmutable::parse(
            $content->planned_date->format('Y-m-d'),
            $timezone
        );

        if ($date->lt(CarbonImmutable::today($timezone))) {
            return $result;
        }

        // Check whether the campaign has an eligible
        // treatment window on the planned content date.
        if ($campaign->schedule_type === 'custom') {
            $start = (string) $campaign->start_time;
            $end = (string) $campaign->end_time;

            $pattern = '/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/';

            if (
                !preg_match($pattern, $start) ||
                !preg_match($pattern, $end) ||
                $start >= $end
            ) {
                return $result;
            }

            $date = $date->setTimeFromTimeString($start);
        } else {
            $date = $date->setTime(12, 0);
        }

        $eligible = app(CampaignEligibilityService::class)
            ->isEligibleAt($campaign, $date);

        if (!$eligible || blank($campaign->promotion_details)) {
            return $result;
        }

        $dayNames = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        $days = [];

        foreach ($campaign->active_days ?? [] as $day) {
            if (isset($dayNames[$day])) {
                $days[] = $dayNames[$day];
            }
        }

        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'eligible' => true,
            'status' => $campaign->status,
            'description' => $campaign->description,
            'objective' => $campaign->objective,
            'campaign_type' => $campaign->campaign_type,
            'promotion_details' => $campaign->promotion_details,
            'terms_conditions' => $campaign->terms_conditions,
            'target_audience' => $campaign->target_audience,
            'call_to_action' => $campaign->call_to_action,
            'start_date' => $campaign->start_date?->format('Y-m-d'),
            'end_date' => $campaign->end_date?->format('Y-m-d'),
            'schedule_type' => $campaign->schedule_type,
            'active_days' => $days,
            'start_time' => $campaign->start_time,
            'end_time' => $campaign->end_time,
            'platforms' => $campaign->platforms,
            'timezone' => $timezone,
            'eligibility_checked_at' => $date->toIso8601String(),
        ];
    }
}
