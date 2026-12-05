<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Class VerifyEmailController
 *
 * Handles the email verification process for registered users.
 */
class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     *
     * @param  EmailVerificationRequest  $emailVerificationRequest  The email verification request instance.
     * @return RedirectResponse A redirect response after email verification.
     */
    public function __invoke(EmailVerificationRequest $emailVerificationRequest): RedirectResponse
    {
        /** @var User $user */
        $user = $emailVerificationRequest->user();
        $dashboardUrl = mb_rtrim((string) config('app.url'), '/') . '/dashboard?verified=1';

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended($dashboardUrl);
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->intended($dashboardUrl);
    }
}
