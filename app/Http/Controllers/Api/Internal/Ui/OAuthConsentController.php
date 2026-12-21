<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Models\OAuthAuthorizationCode;
use App\Models\User;
use App\Services\OAuth\OAuthAuthorizationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class OAuthConsentController extends Controller
{
    private const CODE_TTL_SECONDS = 60;

    public function show(Request $request): JsonResponse
    {
        $authorization = OAuthAuthorizationRequest::fromInput($request->query());

        return response()->json(['data' => [
            'client' => ['id' => $authorization->client->id, 'name' => $authorization->client->name],
            'scopes' => array_map(static fn (string $scope): array => ['scope' => $scope, 'description' => OAuthAuthorizationRequest::SCOPES[$scope]], $authorization->scopes),
            'state' => $authorization->state,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $request->validate(['approve' => ['required', 'boolean'], 'scopes' => ['nullable', 'array'], 'scopes.*' => ['string']]);
        $authorization = OAuthAuthorizationRequest::fromInput($request->all());

        $query = ['state' => $authorization->state];
        if (! $request->boolean('approve')) {
            $query['error'] = 'access_denied';

            return $this->redirect($authorization->redirectUri, $query);
        }

        // The user may only narrow the requested scopes, never widen them.
        $granted = OAuthAuthorizationRequest::normalizeScopes(array_values(array_intersect(
            $authorization->scopes,
            array_map('strval', (array) $request->input('scopes', $authorization->scopes)),
        )));
        abort_if($granted === [], 422, 'Select at least one permission.');

        $code = Str::random(64);
        OAuthAuthorizationCode::query()->create([
            'code_hash' => hash('sha256', $code),
            'client_id' => $authorization->client->id,
            'user_id' => $user->id,
            'redirect_uri' => $authorization->redirectUri,
            'code_challenge' => $authorization->codeChallenge,
            'scopes' => $granted,
            'resource' => $authorization->resource,
            'expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS),
        ]);

        return $this->redirect($authorization->redirectUri, $query + ['code' => $code]);
    }

    /** @param array<string, string|null> $query */
    private function redirect(string $uri, array $query): JsonResponse
    {
        $separator = str_contains($uri, '?') ? '&' : '?';

        return response()->json(['data' => ['redirect_url' => $uri.$separator.http_build_query(array_filter($query, static fn (?string $value): bool => $value !== null))]]);
    }
}
