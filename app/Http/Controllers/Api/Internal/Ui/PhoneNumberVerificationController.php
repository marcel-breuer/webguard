<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Exceptions\NotificationQuotaExceeded;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserPhoneNumber;
use App\Services\Notifications\NotificationUsageService;
use App\Services\Notifications\SmsProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

final class PhoneNumberVerificationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $phone = UserPhoneNumber::query()->where('user_id', $request->user()?->id)->first();

        return response()->json(['data' => [
            'verified' => $phone?->verified_at !== null,
            'last_four' => $phone?->verified_at !== null ? mb_substr($phone->phone_number, -4) : null,
        ]]);
    }

    public function send(Request $request, SmsProvider $provider, NotificationUsageService $usage): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($response = $this->rateLimit($request, $user, 'send')) {
            return $response;
        }

        $validated = $request->validate(['phone' => ['required', 'string', 'regex:/^\+[1-9]\d{1,14}$/']]);
        if (! $provider->isConfigured()) {
            return response()->json(['message' => 'Phone notifications are unavailable.'], 503);
        }

        $phone = $validated['phone'];
        $phoneHash = hash_hmac('sha256', $phone, (string) config('app.key'));
        $recordForNumber = UserPhoneNumber::query()->where('phone_hash', $phoneHash)->first();
        if ($recordForNumber && $recordForNumber->verified_at === null && $recordForNumber->verification_expires_at?->isPast()) {
            $recordForNumber->delete();
            $recordForNumber = null;
        }
        if ($recordForNumber && $recordForNumber->user_id !== $user->id) {
            return response()->json(['message' => 'This phone number cannot be used.'], 422);
        }
        $record = $recordForNumber ?? UserPhoneNumber::query()->where('user_id', $user->id)->first();
        if ($record?->verified_at !== null) {
            return $record->phone_hash === $phoneHash
                ? response()->json(['data' => ['verified' => true]])
                : response()->json(['message' => 'Remove the verified number before adding another.'], 422);
        }

        $code = mb_str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $record ??= new UserPhoneNumber(['user_id' => $user->id]);
        $record->fill([
            'phone_number' => $phone,
            'phone_hash' => $phoneHash,
            'verification_code_hash' => Hash::make($code),
            'verification_expires_at' => now()->addMinutes(10),
            'verified_at' => null,
        ])->save();

        try {
            $usage->reserve($user, 'sms');
        } catch (NotificationQuotaExceeded) {
            $record->delete();

            return response()->json(['message' => 'The monthly SMS limit has been reached.'], 429);
        }

        try {
            $provider->send($phone, __('notifications.phone_verification_code', ['code' => $code], $user->locale ?? 'en'));
        } catch (Throwable) {
            $record->delete();

            return response()->json(['message' => 'The verification message could not be sent.'], 502);
        }

        return response()->json(['data' => ['sent' => true]], 202);
    }

    public function confirm(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($response = $this->rateLimit($request, $user, 'confirm')) {
            return $response;
        }

        $validated = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        $phone = UserPhoneNumber::query()->where('user_id', $user->id)->first();
        if (! $phone || $phone->verified_at !== null || ! $phone->verification_expires_at?->isFuture()
            || ! $phone->verification_code_hash
            || ! Hash::check($validated['code'], $phone->verification_code_hash)) {
            return response()->json(['message' => 'The verification code is invalid or expired.'], 422);
        }

        $phone->forceFill([
            'verified_at' => now(),
            'verification_code_hash' => null,
            'verification_expires_at' => null,
        ])->save();

        return response()->json(['data' => ['verified' => true]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        UserPhoneNumber::query()->where('user_id', $user->id)->delete();

        return response()->json(['data' => ['verified' => false]]);
    }

    private function rateLimit(Request $request, User $user, string $action): ?JsonResponse
    {
        $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        $keys = ["phone-verification:{$action}:user:{$user->id}", "phone-verification:{$action}:ip:{$ipHash}"];
        $maxAttempts = $action === 'send' ? 3 : 6;

        foreach ($keys as $key) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                return response()->json(['message' => 'Too many verification attempts.'], 429)
                    ->header('Retry-After', (string) RateLimiter::availableIn($key));
            }
        }
        foreach ($keys as $key) {
            RateLimiter::hit($key, 3600);
        }

        return null;
    }
}
