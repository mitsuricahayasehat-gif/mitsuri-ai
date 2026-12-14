<?php

namespace Tests\Feature;

use Filament\Facades\Filament;
use Tests\TestCase;

class AdminPasswordResetTest extends TestCase
{
    public function test_admin_panel_has_password_reset_enabled(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasPasswordReset());
    }

    public function test_password_reset_request_page_is_accessible(): void
    {
        $response = $this->get('/admin/password-reset/request');

        $response->assertOk();
    }
}
