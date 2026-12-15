<?php

namespace Tests\Feature;

use App\Exceptions\AI\AIRequestException;
use App\Jobs\GenerateContentImageJob;
use App\Models\Brand;
use App\Models\Content;
use App\Models\ContentImage;
use App\Models\ContentVersion;
use App\Models\User;
use App\Services\AI\ContentImageService;
use App\Services\AI\ContentImageStorageService;
use App\Services\AI\ImagePromptBuilder;
use App\Services\AI\N8nGeminiImageClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AIImageGenerationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $database = DB::connection()->getDatabaseName();

        if ($database !== 'mitsuri_test') {
            throw new \RuntimeException(
                "ABORT: PHPUnit terhubung ke {$database}, bukan mitsuri_test."
            );
        }

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    private function createContentVersion(): ContentVersion
    {
        $brand = Brand::query()->create([
            'name' => 'Mitsuri Family Massage & Reflexology',
            'slug' => 'mitsuri-img-test-' . Str::uuid(),
            'primary_color' => '#70263E',
            'secondary_color' => '#B58E59',
            'is_active' => true,
        ]);

        $content = Content::query()->create([
            'brand_id' => $brand->id,
            'title' => 'Happy Hour Mitsuri',
            'slug' => 'happy-hour-test-' . Str::uuid(),
            'content_type' => 'promotion',
            'format' => 'image',
            'brief' => 'Promo relaksasi keluarga di siang hari.',
            'status' => 'in_review',
            'target_platforms' => ['instagram_feed'],
        ]);

        return $content->versions()->create([
            'version_number' => 1,
            'source' => 'ai',
            'headline' => 'Saatnya Me-Time Tenang di Mitsuri',
            'caption' => 'Nikmati pijat refleksi keluarga yang hangat dan nyaman.',
            'visual_brief' => 'Ruang spa bergaya Jepang minimalis dengan cahaya hangat dan handuk rapi.',
            'call_to_action' => 'Booking via WhatsApp sekarang.',
            'hashtags' => ['#MitsuriMassage'],
            'platform_overrides' => [
                'instagram_feed' => [
                    'headline' => 'Relaksasi Elegan di Gading Serpong',
                    'visual_brief' => 'Interior spa Jepang tenang dengan aksen maroon dan emas lembut.',
                ],
            ],
            'language' => 'id',
        ]);
    }

    private function makeSamplePngBinary(int $width = 200, int $height = 200): string
    {
        $im = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($im, 112, 38, 62);
        imagefilledrectangle($im, 0, 0, $width, $height, $color);

        ob_start();
        imagepng($im);
        $bytes = ob_get_clean();
        imagedestroy($im);

        return (string) $bytes;
    }

    public function test_prompt_builder_includes_brand_visual_brief_and_safety_rules(): void
    {
        $version = $this->createContentVersion();

        $prompt = app(ImagePromptBuilder::class)->build(
            $version,
            ImagePromptBuilder::FORMAT_INSTAGRAM_FEED,
            'Fokus pada suasana rileks tanpa teks di gambar.'
        );

        $this->assertStringContainsString('Mitsuri Family Massage & Reflexology', $prompt);
        $this->assertStringContainsString('1080 × 1350 px (4:5)', $prompt);
        $this->assertStringContainsString('Interior spa Jepang tenang', $prompt);
        $this->assertStringContainsString('Fokus pada suasana rileks', $prompt);
        $this->assertStringContainsString('family-friendly', $prompt);
    }

    public function test_storage_service_converts_image_to_exact_1080x1350_jpeg(): void
    {
        Storage::fake('public');

        $version = $this->createContentVersion();
        $rawPng = $this->makeSamplePngBinary(300, 300);

        $stored = app(ContentImageStorageService::class)->processAndStore(
            $version,
            $rawPng,
            1080,
            1350,
            'public'
        );

        $this->assertSame('public', $stored['disk']);
        $this->assertSame(1080, $stored['width']);
        $this->assertSame(1350, $stored['height']);
        $this->assertSame('image/jpeg', $stored['mime_type']);
        $this->assertGreaterThan(1000, $stored['file_size']);
        Storage::disk('public')->assertExists($stored['path']);

        $savedBytes = Storage::disk('public')->get($stored['path']);
        $info = getimagesizefromstring($savedBytes);
        $this->assertSame(1080, $info[0]);
        $this->assertSame(1350, $info[1]);
        $this->assertSame('image/jpeg', $info['mime']);
    }

    public function test_n8n_client_validates_response_and_handles_http_errors(): void
    {
        $requestId = (string) Str::uuid();
        $pngBase64 = base64_encode($this->makeSamplePngBinary(120, 150));

        Http::fake([
            'http://n8n:5678/webhook/mitsuri-ai/generate-image-v1' => Http::sequence()
                ->push([
                    'data' => [
                        'mime_type' => 'image/png',
                        'image_base64' => $pngBase64,
                        'revised_note' => 'Warm spa lighting.',
                    ],
                    'metadata' => [
                        'schema_version' => '1.0',
                        'request_id' => $requestId,
                        'provider' => 'google',
                        'model' => 'gemini-2.5-flash-image',
                        'model_source' => 'provider',
                        'workflow_version' => 'image-v1',
                        'aspect_ratio' => '4:5',
                        'finish_reason' => 'STOP',
                        'input_tokens' => 110,
                        'output_tokens' => 1290,
                        'total_tokens' => 1400,
                    ],
                ], 200)
                ->push([
                    'error' => [
                        'type' => 'service_unavailable',
                        'message' => 'AI provider temporarily unavailable.',
                    ],
                ], 503),
        ]);

        $client = app(N8nGeminiImageClient::class);
        $result = $client->generate('Test prompt', 'gemini-2.5-flash-image', '4:5', $requestId);

        $this->assertNotEmpty($result['image_binary']);
        $this->assertSame('Warm spa lighting.', $result['revised_note']);
        $this->assertSame(1400, $result['metadata']['total_tokens']);

        $this->expectException(AIRequestException::class);
        $client->generate('Test prompt', 'gemini-2.5-flash-image', '4:5', (string) Str::uuid());
    }

    public function test_full_job_lifecycle_selection_and_approval_flow(): void
    {
        Storage::fake('public');
        Queue::fake();

        $admin = User::factory()->create(['is_admin' => true]);
        $version = $this->createContentVersion();
        $service = app(ContentImageService::class);

        $image = $service->queueGeneration($version, [
            'provider' => 'google',
            'model' => 'gemini-2.5-flash-image',
            'format_preset' => ImagePromptBuilder::FORMAT_INSTAGRAM_FEED,
        ], $admin->id);

        $this->assertSame(ContentImage::STATUS_PENDING, $image->status);
        Queue::assertPushed(GenerateContentImageJob::class);

        // Duplicate active request on same version must be blocked.
        $blocked = false;
        try {
            $service->queueGeneration($version, [], $admin->id);
        } catch (ValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked);

        // Execute job synchronously against faked n8n response.
        $requestId = $image->metadata['request_id'];
        $pngBase64 = base64_encode($this->makeSamplePngBinary(200, 250));

        Http::fake([
            'http://n8n:5678/webhook/mitsuri-ai/generate-image-v1' => Http::response([
                'data' => [
                    'mime_type' => 'image/png',
                    'image_base64' => $pngBase64,
                    'revised_note' => null,
                ],
                'metadata' => [
                    'schema_version' => '1.0',
                    'request_id' => $requestId,
                    'provider' => 'google',
                    'model' => 'gemini-2.5-flash-image',
                    'model_source' => 'provider',
                    'workflow_version' => 'image-v1',
                    'aspect_ratio' => '4:5',
                    'finish_reason' => 'STOP',
                    'input_tokens' => 100,
                    'output_tokens' => 1290,
                    'total_tokens' => 1390,
                ],
            ], 200),
        ]);

        (new GenerateContentImageJob($image->id))->handle(
            app(\App\Services\AI\ImageGeneratorManager::class),
            app(ContentImageStorageService::class)
        );

        $image->refresh();
        $this->assertSame(ContentImage::STATUS_READY, $image->status);
        $this->assertSame(1080, $image->width);
        $this->assertSame(1350, $image->height);
        $this->assertSame('image/jpeg', $image->mime_type);
        Storage::disk('public')->assertExists($image->path);

        // Preview route returns 200 image/jpeg for admin and 403 for non-admin.
        $nonAdmin = User::factory()->create(['is_admin' => false]);
        $this->actingAs($nonAdmin)
            ->get($image->previewUrl())
            ->assertForbidden();

        $this->actingAs($admin)
            ->get($image->previewUrl())
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Approve auto-selects when no primary exists yet.
        $approved = $service->approve($image, $admin->id);
        $this->assertSame(ContentImage::STATUS_APPROVED, $approved->status);
        $this->assertTrue($approved->is_selected);

        // Reject clears is_selected and saves reason.
        $rejected = $service->reject($approved, $admin->id, 'Pencahayaan terlalu gelap untuk IG Feed.');
        $this->assertSame(ContentImage::STATUS_REJECTED, $rejected->status);
        $this->assertFalse($rejected->is_selected);
        $this->assertSame(
            'Pencahayaan terlalu gelap untuk IG Feed.',
            $rejected->metadata['approval']['rejection_reason']
        );
    }
}
