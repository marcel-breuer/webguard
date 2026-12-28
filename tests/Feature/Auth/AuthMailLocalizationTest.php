<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Package;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthMailLocalizationTest extends TestCase
{
    public function test_account_verification_and_password_reset_mails_use_each_users_mail_locale(): void
    {
        Notification::fake();
        Package::factory()->create();
        $originalLocale = app()->getLocale();

        foreach (['en', 'de', 'fr', 'es'] as $locale) {
            $user = User::factory()->create([
                'locale' => 'en',
                'mail_locale' => $locale,
            ]);

            $user->sendEmailVerificationNotification();
            $user->sendPasswordResetNotification('reset-token');

            Notification::assertSentTo($user, VerifyEmail::class, static fn (VerifyEmail $notification): bool => $notification->locale === $locale);
            Notification::assertSentTo($user, ResetPassword::class, static fn (ResetPassword $notification): bool => $notification->locale === $locale);

            app()->setLocale($locale);
            $verificationMail = (new VerifyEmail)->toMail($user);
            $passwordResetMail = (new ResetPassword('reset-token'))->toMail($user);

            $this->assertInstanceOf(MailMessage::class, $verificationMail);
            $this->assertInstanceOf(MailMessage::class, $passwordResetMail);
            $verificationHtml = (string) $verificationMail->render();
            $passwordResetHtml = (string) $passwordResetMail->render();

            $this->assertStringContainsString('<html lang="' . $locale . '">', $verificationHtml);
            $this->assertStringContainsString(__('mail.account_email.verification.action'), $verificationHtml);
            $this->assertStringContainsString('<html lang="' . $locale . '">', $passwordResetHtml);
            $this->assertStringContainsString(__('mail.account_email.password_reset.action'), $passwordResetHtml);
            $this->assertStringContainsString(__('mail.account_email.password_reset.expiry', [
                'count' => config('auth.passwords.' . config('auth.defaults.passwords') . '.expire'),
            ]), $passwordResetHtml);
        }

        app()->setLocale($originalLocale);
    }
}
