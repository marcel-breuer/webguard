<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OAuthGrant;
use App\Models\PersonalAccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RFC 7009 token revocation. Always answers 200 so callers cannot probe which tokens exist.
 */
final class OAuthRevocationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) $request->input('token');
        $clientId = (string) $request->input('client_id');

        if ($token !== '' && $clientId !== '') {
            $this->findGrant($token, $clientId)?->revoke();
        }

        return response()->json((object) [])->withHeaders(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    private function findGrant(string $token, string $clientId): ?OAuthGrant
    {
        $hash = hash('sha256', $token);
        $grant = OAuthGrant::query()->where('client_id', $clientId)->where(function ($query) use ($hash): void {
            $query->where('refresh_token_hash', $hash)->orWhere('previous_refresh_token_hash', $hash);
        })->first();

        if ($grant instanceof OAuthGrant) {
            return $grant;
        }

        $accessToken = PersonalAccessToken::findToken($token);

        return $accessToken instanceof PersonalAccessToken
            ? OAuthGrant::query()->where('client_id', $clientId)->where('personal_access_token_id', $accessToken->getKey())->first()
            : null;
    }
}
