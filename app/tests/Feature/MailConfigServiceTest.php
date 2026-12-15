<?php

namespace Tests\Feature;

use App\Models\MailSetting;
use App\Services\Mail\MailConfigService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MailConfigServiceTest extends TestCase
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

    public function test_it_encrypts_password_and_preserves_it_when_blank_on_update(): void
    {
        $service = app(MailConfigService::class);

        $saved = $service->save([
            'is_active' => true,
            'mailer' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'smtp.gmail.com',
            'port' => 465,
            'username' => 'mitsuri@example.com',
            'password' => 'abcd efgh ijkl mnop',
            'from_address' => 'mitsuri@example.com',
            'from_name' => 'Mitsuri AI',
        ]);

        $rawPassword = DB::table('mail_settings')->where('id', $saved->id)->value('password');
        $this->assertNotSame('abcd efgh ijkl mnop', $rawPassword);
        $this->assertSame('abcd efgh ijkl mnop', $saved->password);

        // Saving again with empty password must keep the existing encrypted password.
        $updated = $service->save([
            'is_active' => true,
            'mailer' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'smtp.gmail.com',
            'port' => 465,
            'username' => 'mitsuri@example.com',
            'password' => '',
            'from_address' => 'mitsuri@example.com',
            'from_name' => 'Mitsuri AI Updated',
        ]);

        $this->assertSame('abcd efgh ijkl mnop', $updated->password);
        $this->assertSame('Mitsuri AI Updated', $updated->from_name);
        $this->assertSame(1, MailSetting::query()->count());
    }

    public function test_it_applies_runtime_config_only_when_active(): void
    {
        config([
            'mail.default' => 'log',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.from.address' => 'fallback@example.com',
        ]);

        $service = app(MailConfigService::class);

        $inactive = $service->save([
            'is_active' => false,
            'mailer' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'smtp.gmail.com',
            'port' => 465,
            'username' => 'mitsuri@example.com',
            'password' => 'secret-app-password',
            'from_address' => 'mitsuri@example.com',
            'from_name' => 'Mitsuri AI',
        ]);

        $service->apply($inactive);
        $this->assertSame('log', config('mail.default'));
        $this->assertSame('127.0.0.1', config('mail.mailers.smtp.host'));

        $active = $service->save([
            'is_active' => true,
            'mailer' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'smtp.gmail.com',
            'port' => 465,
            'username' => 'mitsuri@example.com',
            'password' => '',
            'from_address' => 'mitsuri@example.com',
            'from_name' => 'Mitsuri AI',
        ]);

        $service->apply($active);
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('smtp.gmail.com', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('mitsuri@example.com', config('mail.mailers.smtp.username'));
        $this->assertSame('secret-app-password', config('mail.mailers.smtp.password'));
        $this->assertSame('mitsuri@example.com', config('mail.from.address'));
        $this->assertSame('Mitsuri AI', config('mail.from.name'));
    }
}
