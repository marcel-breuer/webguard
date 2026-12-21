<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use App\Models\OAuthClient;
use Illuminate\Validation\ValidationException;

/** Validated authorization request for the MCP resource (authorization code + PKCE S256). */
final readonly class OAuthAuthorizationRequest
{
    public const SCOPES = [
        'analytics:read' => 'View analytics and uptime data.',
        'management:read' => 'View monitorings, incidents, status pages and settings.',
        'management:write' => 'Create, change and delete monitorings, incidents, status pages and settings.',
    ];

    /**
     * @param  list<string>  $scopes
     */
    private function __construct(
        public OAuthClient $client,
        public string $redirectUri,
        public array $scopes,
        public ?string $state,
        public string $codeChallenge,
        public string $resource,
    ) {}

    public static function resource(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/mcp';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        $client = OAuthClient::query()->find((string) ($input['client_id'] ?? ''));
        $redirectUri = (string) ($input['redirect_uri'] ?? '');

        // Never continue with an unknown client or an unregistered redirect URI.
        if (! $client instanceof OAuthClient || ! in_array($redirectUri, $client->redirect_uris, true)) {
            throw ValidationException::withMessages(['redirect_uri' => ['The client or redirect URI is not registered.']]);
        }

        $challenge = (string) ($input['code_challenge'] ?? '');
        if (($input['code_challenge_method'] ?? null) !== 'S256' || preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge) !== 1) {
            throw ValidationException::withMessages(['code_challenge' => ['A PKCE S256 code challenge is required.']]);
        }

        $resource = (string) ($input['resource'] ?? self::resource());
        if (! hash_equals(self::resource(), $resource)) {
            throw ValidationException::withMessages(['resource' => ['Unknown resource.']]);
        }

        $requested = array_values(array_filter(explode(' ', trim((string) ($input['scope'] ?? '')))));
        $requested = $requested === [] ? ['analytics:read', 'management:read'] : $requested;
        if (array_diff($requested, array_keys(self::SCOPES)) !== []) {
            throw ValidationException::withMessages(['scope' => ['Unknown scope requested.']]);
        }

        $state = isset($input['state']) && is_string($input['state']) ? mb_substr($input['state'], 0, 512) : null;

        return new self($client, $redirectUri, self::normalizeScopes($requested), $state, $challenge, $resource);
    }

    /**
     * Write access always comes with read access.
     *
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public static function normalizeScopes(array $scopes): array
    {
        if (in_array('management:write', $scopes, true) && ! in_array('management:read', $scopes, true)) {
            $scopes[] = 'management:read';
        }

        return array_values(array_unique($scopes));
    }
}
