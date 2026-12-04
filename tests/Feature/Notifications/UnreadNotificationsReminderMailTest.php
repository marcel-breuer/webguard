<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Mail\UnreadNotificationsReminderMail;
use App\Models\Package;
use App\Models\User;
use Tests\TestCase;

class UnreadNotificationsReminderMailTest extends TestCase
{
    public function test_unread_notifications_reminder_uses_corporate_mail_design(): void
    {
        Package::factory()->create();

        $user = User::factory()->create([
            'name' => 'Mara Monitor',
        ]);

        $html = (new UnreadNotificationsReminderMail(7, $user))->render();

        $this->assertStringContainsString('font-family: Sen, Arial, sans-serif', $html);
        $this->assertStringContainsString('background-color: #f5f3fa', $html);
        $this->assertStringContainsString('background-color: #1d2036', $html);
        $this->assertStringContainsString('class="mail-logo-mark"', $html);
        $this->assertStringContainsString(e(__('mail.general.brand_subtitle')), $html);
        $this->assertStringContainsString('class="mail-content-cell"', $html);
        $this->assertStringContainsString('class="mail-eyebrow"', $html);
        $this->assertStringContainsString('background-color: #7e22ce', $html);
        $this->assertStringContainsString('color: #c5c3d6', $html);
        $this->assertStringContainsString('You have 7 unread notifications on the WebGuard platform.', $html);
        $this->assertStringNotContainsString('class="mail-card"', $html);
        $this->assertStringNotContainsString('class="mail-card-value">7</p>', $html);
        $this->assertStringNotContainsString('Unread notifications</p>', $html);
        $this->assertStringContainsString('class="mail-button"', $html);
        $this->assertStringContainsString(mb_rtrim((string) config('app.url'), '/') . '/notifications', $html);
        $this->assertStringNotContainsString('monitoring-locations', $html);
        $this->assertStringContainsString('http://localhost:4321/terms-of-use', $html);
        $this->assertStringContainsString('Mara Monitor', $html);
    }
}
