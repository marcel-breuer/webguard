<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Package;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Tests\TestCase;

class AuthMailDesignTest extends TestCase
{
    public function test_framework_notification_mails_use_corporate_mail_design(): void
    {
        Package::factory()->create();

        $user = User::factory()->create();

        $html = (string) (new ResetPassword('reset-token'))->toMail($user)->render();

        $this->assertStringContainsString('font-family: Sen', $html);
        $this->assertStringContainsString('background-color: #f5f3fa', $html);
        $this->assertStringContainsString('background-color: #1d2036', $html);
        $this->assertStringContainsString('class="mail-logo-mark"', $html);
        $this->assertStringContainsString(e(__('mail.general.brand_subtitle')), $html);
        $this->assertStringContainsString('border-radius: 0 0 14px 14px', $html);
        $this->assertStringContainsString('background-color: #7e22ce', $html);
        $this->assertStringContainsString('border: 1px solid #7e22ce', $html);
        $this->assertStringNotContainsString('monitoring-locations', $html);
        $this->assertStringContainsString('http://localhost:4321/terms-of-use', $html);
    }

    public function test_mail_button_label_color_outranks_the_link_color_without_important(): void
    {
        Package::factory()->create();

        $user = User::factory()->create();

        $html = (string) (new VerifyEmail)->toMail($user)->render();

        $this->assertMatchesRegularExpression('/\.mail-content \.mail-button \{[^}]*\scolor: #ffffff;/', $html);
        $this->assertStringContainsString(e(__('mail.account_email.verification.action')), $html);
    }
}
