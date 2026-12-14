<?php

namespace Tests\Feature;

use App\Services\Deployment\DeployRunnerClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class DeployRunnerClientTest extends TestCase
{
    private const TEST_SECRET = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    public function test_it_reports_unconfigured_when_secret_is_too_short(): void
    {
        config()->set('services.deploy_runner.url', 'http://127.0.0.1:9099');
        config()->set('services.deploy_runner.secret', 'short-secret');

        $client = app(DeployRunnerClient::class);

        $this->assertFalse($client->isConfigured());

        $this->expectException(RuntimeException::class);
        $client->status();
    }

    public function test_it_sends_valid_hmac_signature_on_status_fetch(): void
    {
        config()->set('services.deploy_runner.url', 'http://127.0.0.1:9099');
        config()->set('services.deploy_runner.secret', self::TEST_SECRET);

        $client = app(DeployRunnerClient::class);

        Http::fake([
            'http://127.0.0.1:9099/status?fetch=1' => Http::response([
                'git' => ['branch' => 'main', 'behind_count' => 1, 'is_clean' => true],
                'deploy' => ['status' => 'idle'],
            ], 200),
        ]);

        $result = $client->status(fetch: true);

        $this->assertSame(1, $result['git']['behind_count']);

        Http::assertSent(function (Request $request) use ($client): bool {
            $timestamp = (int) $request->header('X-Deploy-Timestamp')[0];
            $signature = $request->header('X-Deploy-Signature')[0];
            $expected = $client->buildSignature(
                self::TEST_SECRET,
                $timestamp,
                'GET',
                '/status?fetch=1',
                ''
            );

            return $request->url() === 'http://127.0.0.1:9099/status?fetch=1'
                && hash_equals($expected, $signature);
        });
    }

    public function test_it_sends_valid_hmac_signature_on_deploy_trigger(): void
    {
        config()->set('services.deploy_runner.url', 'http://127.0.0.1:9099');
        config()->set('services.deploy_runner.secret', self::TEST_SECRET);

        $client = app(DeployRunnerClient::class);

        Http::fake([
            'http://127.0.0.1:9099/deploy' => Http::response([
                'message' => 'Deploy dimulai.',
                'deploy' => ['status' => 'running'],
            ], 202),
        ]);

        $result = $client->triggerDeploy(true, 'Admin Mitsuri <admin@example.com>');

        $this->assertSame('running', $result['deploy']['status']);

        Http::assertSent(function (Request $request) use ($client): bool {
            $timestamp = (int) $request->header('X-Deploy-Timestamp')[0];
            $signature = $request->header('X-Deploy-Signature')[0];
            $rawBody = $request->body();
            $expected = $client->buildSignature(
                self::TEST_SECRET,
                $timestamp,
                'POST',
                '/deploy',
                $rawBody
            );

            $decoded = json_decode($rawBody, true);

            return $request->url() === 'http://127.0.0.1:9099/deploy'
                && ($decoded['run_migrations'] ?? null) === true
                && ($decoded['requested_by'] ?? null) === 'Admin Mitsuri <admin@example.com>'
                && hash_equals($expected, $signature);
        });
    }

    public function test_it_throws_runner_message_on_conflict(): void
    {
        config()->set('services.deploy_runner.url', 'http://127.0.0.1:9099');
        config()->set('services.deploy_runner.secret', self::TEST_SECRET);

        Http::fake([
            'http://127.0.0.1:9099/deploy' => Http::response([
                'error' => 'deploy_in_progress',
                'message' => 'Proses deploy lain sedang berjalan.',
            ], 409),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Proses deploy lain sedang berjalan.');

        app(DeployRunnerClient::class)->triggerDeploy(false, 'Admin');
    }
}
