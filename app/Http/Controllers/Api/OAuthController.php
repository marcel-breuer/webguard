<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OAuthController extends Controller
{
    private const SCOPES = ['analytics:read', 'management:read', 'management:write'];

    private function resource(): string
    {
        return rtrim((string) config('app.url'), '/') . '/api/mcp';
    }

    /**
     * Entry point for clients: sends guests through login and then on to the consent screen.
     */
    public function authorizeStart(Request $request): RedirectResponse
    {
        $consent = '/oauth/consent' . ($request->getQueryString() !== null ? '?' . $request->getQueryString() : '');

        if (! Auth::check()) {
            $request->session()->put('url.intended', $consent);

            return redirect('/login');
        }

        return redirect($consent);
    }

    public function protectedResource(): JsonResponse
    {
        return response()->json(['resource' => $this->resource(), 'authorization_servers' => [rtrim((string) config('app.url'), '/')]]);
    }

    public function metadata(): JsonResponse
    {
        $base = rtrim((string) config('app.url'), '/');

        return response()->json([
            'issuer' => $base, 'authorization_endpoint' => $base . '/oauth/authorize',
            'token_endpoint' => $base . '/oauth/token', 'registration_endpoint' => $base . '/oauth/register',
            'revocation_endpoint' => $base . '/oauth/revoke', 'code_challenge_methods_supported' => ['S256'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post'], 'scopes_supported' => self::SCOPES,
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate(['client_name' => ['required', 'string', 'max:120'], 'redirect_uris' => ['required', 'array', 'min:1', 'max:10'], 'redirect_uris.*' => ['required', 'string', 'max:2048']]);
        foreach ($data['redirect_uris'] as $uri) {
            $parts = parse_url($uri);
            $host = strtolower((string) ($parts['host'] ?? ''));
            abort_unless(is_array($parts) && isset($parts['scheme'], $parts['host']) && (($parts['scheme'] === 'https' && $host !== '') || ($parts['scheme'] === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true))), 422, 'Invalid redirect URI.');
        }
        $id = (string) Str::ulid();
        DB::table('oauth_clients')->insert(['id' => $id, 'name' => mb_substr(trim(strip_tags($data['client_name'])), 0, 120), 'redirect_uris' => json_encode(array_values(array_unique($data['redirect_uris'])), JSON_THROW_ON_ERROR), 'client_secret_hash' => null, 'registered_at' => now()]);

        return response()->json(['client_id' => $id, 'client_name' => mb_substr(trim(strip_tags($data['client_name'])), 0, 120), 'redirect_uris' => array_values(array_unique($data['redirect_uris'])), 'token_endpoint_auth_method' => 'none'], 201);
    }

}
