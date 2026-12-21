<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Models\OAuthGrant;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\ApiKeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OAuthTokenController extends Controller
{
    private const ACCESS_TOKEN_TTL_SECONDS = 3600;

    private const REFRESH_TOKEN_TTL_DAYS = 30;

    public function __invoke(Request $request): JsonResponse
    {
        $client = OAuthClient::query()->find((string) $request->input('client_id'));
        if (! $client instanceof OAuthClient) {
            return $this->error('invalid_client', 401);
        }

        return match ($request->input('grant_type')) {
            'authorization_code' => $this->authorizationCode($request, $client),
            'refresh_token' => $this->refreshToken($request, $client),
            default => $this->error('unsupported_grant_type'),
        };
    }

    private function authorizationCode(Request $request, OAuthClient $client): JsonResponse
    {
        $code = (string) $request->input('code');
        $verifier = (string) $request->input('code_verifier');
        if ($code === '' || preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) !== 1) {
            return $this->error('invalid_request');
        }

        return DB::transaction(function () use ($request, $client, $code, $verifier): JsonResponse {
            $stored = OAuthAuthorizationCode::query()->lockForUpdate()->find(hash('sha256', $code));
            if (! $stored instanceof OAuthAuthorizationCode || $stored->client_id !== $client->id) {
                return $this->error('invalid_grant');
            }

            if ($stored->used_at !== null) {
                // A replayed code means it may have leaked: revoke what it produced.
                $this->revokeGrant(OAuthGrant::query()->find((string) $stored->grant_id));

                return $this->error('invalid_grant');
            }

            // The code is burned by any exchange attempt that reaches this point.
            $stored->forceFill(['used_at' => now()])->save();

            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            if ($stored->expires_at->isPast()
                || ! hash_equals($stored->redirect_uri, (string) $request->input('redirect_uri'))
                || ! hash_equals($stored->code_challenge, $challenge)) {
                return $this->error('invalid_grant');
            }

            $user = User::query()->find($stored->user_id);
            if (! $user instanceof User) {
                return $this->error('invalid_grant');
            }

            $grant = OAuthGrant::query()->create(['user_id' => $user->id, 'client_id' => $client->id, 'scopes' => $stored->scopes]);
            $stored->forceFill(['grant_id' => $grant->id])->save();

            return $this->issue($grant, $user, $client);
        });
    }

    private function refreshToken(Request $request, OAuthClient $client): JsonResponse
    {
        $hash = hash('sha256', (string) $request->input('refresh_token'));

        return DB::transaction(function () use ($client, $hash): JsonResponse {
            $grant = OAuthGrant::query()->lockForUpdate()->where('client_id', $client->id)->where(function ($query) use ($hash): void {
                $query->where('refresh_token_hash', $hash)->orWhere('previous_refresh_token_hash', $hash);
            })->first();

            if (! $grant instanceof OAuthGrant) {
                return $this->error('invalid_grant');
            }

            if ($grant->revoked_at !== null) {
                return $this->error('invalid_grant');
            }

            if ($grant->refresh_token_hash !== $hash) {
                // An already rotated refresh token was presented again: treat the grant as stolen.
                $this->revokeGrant($grant);

                return $this->error('invalid_grant');
            }

            $user = User::query()->find($grant->user_id);
            if ($grant->refresh_expires_at === null || $grant->refresh_expires_at->isPast() || ! $user instanceof User) {
                return $this->error('invalid_grant');
            }

            PersonalAccessToken::query()->whereKey($grant->personal_access_token_id)->delete();

            return $this->issue($grant, $user, $client);
        });
    }

    private function issue(OAuthGrant $grant, User $user, OAuthClient $client): JsonResponse
    {
        $accessToken = $user->createToken(
            ApiKeyService::OAUTH_TOKEN_NAME_PREFIX.mb_substr($client->name, 0, 120),
            $grant->scopes,
            now()->addSeconds(self::ACCESS_TOKEN_TTL_SECONDS),
        );
        $refreshToken = Str::random(64);

        $grant->forceFill([
            'previous_refresh_token_hash' => $grant->refresh_token_hash,
            'refresh_token_hash' => hash('sha256', $refreshToken),
            'refresh_expires_at' => now()->addDays(self::REFRESH_TOKEN_TTL_DAYS),
            'personal_access_token_id' => $accessToken->accessToken->getKey(),
            'last_used_at' => now(),
        ])->save();
        $client->forceFill(['last_used_at' => now()])->save();

        return response()->json([
            'access_token' => $accessToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TOKEN_TTL_SECONDS,
            'refresh_token' => $refreshToken,
            'scope' => implode(' ', $grant->scopes),
        ])->withHeaders(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    private function revokeGrant(?OAuthGrant $grant): void
    {
        if (! $grant instanceof OAuthGrant) {
            return;
        }

        $grant->forceFill(['revoked_at' => now(), 'refresh_token_hash' => null, 'previous_refresh_token_hash' => null])->save();
        PersonalAccessToken::query()->whereKey($grant->personal_access_token_id)->delete();
    }

    private function error(string $error, int $status = 400): JsonResponse
    {
        return response()->json(['error' => $error], $status)->withHeaders(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}
