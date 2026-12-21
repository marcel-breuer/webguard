<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\OAuthClient;
use App\Models\OAuthGrant;
use App\Models\Package;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

class OAuthTokenFlowTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://client.example.test/callback';

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    protected function setUp(): void
    {
        parent::setUp();
        Package::factory()->create();
    }

    private function forgetAuth(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    private function challenge(string $verifier = self::VERIFIER): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private function client(): OAuthClient
    {
        return OAuthClient::factory()->create(['name' => 'Claude', 'redirect_uris' => [self::REDIRECT]]);
    }

    /** @return array<string, mixed> */
    private function authorizationParams(OAuthClient $client, string $scope = ''): array
    {
        return array_filter([
            'client_id' => $client->id, 'redirect_uri' => self::REDIRECT, 'scope' => $scope, 'state' => 'xyz',
            'code_challenge' => $this->challenge(), 'code_challenge_method' => 'S256',
        ], static fn (string $value): bool => $value !== '');
    }

    /** @param array<string, mixed> $extra */
    private function authorize(User $user, OAuthClient $client, string $scope = '', array $extra = []): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/oauth/authorize', $this->authorizationParams($client, $scope) + ['approve' => true] + $extra);
    }

    private function codeFrom(TestResponse $response): string
    {
        parse_str((string) parse_url((string) $response->json('data.redirect_url'), PHP_URL_QUERY), $query);

        return (string) $query['code'];
    }

    /** @param array<string, mixed> $extra */
    private function exchange(OAuthClient $client, string $code, array $extra = []): TestResponse
    {
        return $this->post('/oauth/token', $extra + [
            'grant_type' => 'authorization_code', 'client_id' => $client->id, 'code' => $code,
            'redirect_uri' => self::REDIRECT, 'code_verifier' => self::VERIFIER,
        ], ['Accept' => 'application/json']);
    }

    /** @return array<string, mixed> */
    private function tokens(User $user, OAuthClient $client, string $scope = ''): array
    {
        $code = $this->codeFrom($this->authorize($user, $client, $scope));

        return $this->exchange($client, $code)->assertOk()->json();
    }

    /** @return list<string> */
    private function mcpToolNames(string $accessToken): array
    {
        $this->forgetAuth();
        $headers = ['Authorization' => 'Bearer '.$accessToken, 'Accept' => 'application/json, text/event-stream'];
        $init = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'clientInfo' => ['name' => 'c', 'version' => '1'], 'capabilities' => new stdClass()]], $headers)->assertOk();
        $session = ['Mcp-Session-Id' => (string) $init->headers->get('Mcp-Session-Id'), 'Mcp-Protocol-Version' => '2025-11-25'] + $headers;
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $session)->assertAccepted();

        return $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $session)->assertOk()->json('result.tools.*.name');
    }

    public function test_full_flow_issues_a_mcp_only_token_with_least_privilege_by_default(): void
    {
        $user = User::factory()->create();
        $client = $this->client();

        $this->actingAs($user)->getJson('/api/oauth/authorization-request?'.http_build_query($this->authorizationParams($client)))
            ->assertOk()
            ->assertJsonPath('data.client.name', 'Claude')
            ->assertJsonPath('data.scopes.0.scope', 'analytics:read')
            ->assertJsonPath('data.scopes.1.scope', 'management:read')
            ->assertJsonCount(2, 'data.scopes');

        $tokens = $this->tokens($user, $client);
        self::assertSame('Bearer', $tokens['token_type']);
        self::assertSame('analytics:read management:read', $tokens['scope']);

        $names = $this->mcpToolNames($tokens['access_token']);
        self::assertContains('list_monitorings', $names);
        self::assertNotContains('create_monitoring', $names);

        $this->forgetAuth();
        $this->withToken($tokens['access_token'])->getJson('/api/monitorings')->assertForbidden();
        $this->withToken($tokens['access_token'])->getJson('/api/api-keys')->assertForbidden();
    }

    public function test_write_scope_must_be_requested_and_implies_read(): void
    {
        $user = User::factory()->create();
        $client = $this->client();

        $tokens = $this->tokens($user, $client, 'management:write');

        self::assertSame('management:write management:read', $tokens['scope']);
        self::assertContains('create_monitoring', $this->mcpToolNames($tokens['access_token']));
    }

    public function test_user_can_narrow_but_not_widen_scopes_and_can_deny(): void
    {
        $user = User::factory()->create();
        $client = $this->client();

        $code = $this->codeFrom($this->authorize($user, $client, 'analytics:read management:read', ['scopes' => ['analytics:read', 'management:write']]));
        $this->exchange($client, $code)->assertOk()->assertJsonPath('scope', 'analytics:read');

        $denied = $this->actingAs($user)->postJson('/api/oauth/authorize', $this->authorizationParams($client) + ['approve' => false])->assertOk();
        self::assertStringContainsString('error=access_denied', (string) $denied->json('data.redirect_url'));
        self::assertStringContainsString('state=xyz', (string) $denied->json('data.redirect_url'));
    }

    public function test_authorization_request_rejects_unregistered_redirects_weak_pkce_and_foreign_resources(): void
    {
        $user = User::factory()->create();
        $client = $this->client();
        $good = $this->authorizationParams($client);

        foreach ([['redirect_uri' => 'https://evil.example.test/callback'], ['code_challenge_method' => 'plain'], ['code_challenge' => 'short'], ['resource' => 'https://other.example.test/mcp'], ['scope' => 'admin'], ['client_id' => 'unknown']] as $override) {
            $this->actingAs($user)->postJson('/api/oauth/authorize', array_merge($good, $override, ['approve' => true]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('oauth_authorization_codes', 0);
    }

    public function test_demo_users_cannot_authorize(): void
    {
        $demo = User::factory()->create(['role' => 'demo']);

        $this->authorize($demo, $this->client())->assertForbidden();
    }

    public function test_token_exchange_enforces_pkce_redirect_client_and_single_use(): void
    {
        $user = User::factory()->create();
        $client = $this->client();

        $this->exchange($client, $this->codeFrom($this->authorize($user, $client)), ['code_verifier' => $this->challenge('another-verifier-another-verifier-another-verifier')])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $code = $this->codeFrom($this->authorize($user, $client));
        $this->exchange($client, $code, ['redirect_uri' => 'https://client.example.test/other'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $otherClient = $this->client();
        $this->exchange($otherClient, $this->codeFrom($this->authorize($user, $client)))->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->exchange($client, 'unknown-code')->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => 'nope'], ['Accept' => 'application/json'])->assertUnauthorized()->assertJsonPath('error', 'invalid_client');
        $this->post('/oauth/token', ['grant_type' => 'password', 'client_id' => $client->id], ['Accept' => 'application/json'])->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');

        $code = $this->codeFrom($this->authorize($user, $client));
        $first = $this->exchange($client, $code)->assertOk()->json();
        $this->exchange($client, $code)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        // Replaying a code revokes what it produced.
        $this->forgetAuth();
        $this->withToken($first['access_token'])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $this->assertDatabaseHas('oauth_grants', ['user_id' => $user->id, 'refresh_token_hash' => null]);
    }

    public function test_expired_codes_are_rejected(): void
    {
        $user = User::factory()->create();
        $client = $this->client();
        $code = $this->codeFrom($this->authorize($user, $client));

        Carbon::setTestNow(now()->addSeconds(61));
        $this->exchange($client, $code)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        Carbon::setTestNow();
    }

    public function test_refresh_rotates_tokens_and_reuse_revokes_the_grant(): void
    {
        $user = User::factory()->create();
        $client = $this->client();
        $first = $this->tokens($user, $client);

        $refresh = fn (string $token): TestResponse => $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $token], ['Accept' => 'application/json']);

        $second = $refresh($first['refresh_token'])->assertOk()->json();
        self::assertNotSame($first['refresh_token'], $second['refresh_token']);
        self::assertNotSame($first['access_token'], $second['access_token']);
        $this->forgetAuth();
        $this->withToken($first['access_token'])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();

        $refresh($first['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->forgetAuth();
        $this->withToken($second['access_token'])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $refresh($second['refresh_token'])->assertStatus(400);
        self::assertNotNull(OAuthGrant::query()->firstOrFail()->revoked_at);
    }

    public function test_access_tokens_expire_after_one_hour_and_refresh_tokens_after_thirty_days(): void
    {
        $user = User::factory()->create();
        $client = $this->client();
        $tokens = $this->tokens($user, $client);

        Carbon::setTestNow(now()->addMinutes(61));
        $this->forgetAuth();
        $this->withToken($tokens['access_token'])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        Carbon::setTestNow(now()->addDays(31));
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $tokens['refresh_token']], ['Accept' => 'application/json'])->assertStatus(400);
        Carbon::setTestNow();
    }

    public function test_codes_and_tokens_are_stored_hashed_and_never_logged(): void
    {
        Log::spy();
        $user = User::factory()->create();
        $client = $this->client();
        $code = $this->codeFrom($this->authorize($user, $client));
        $tokens = $this->exchange($client, $code)->assertOk()->json();

        $this->assertDatabaseMissing('oauth_authorization_codes', ['code_hash' => $code]);
        $this->assertDatabaseMissing('oauth_grants', ['refresh_token_hash' => $tokens['refresh_token']]);
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_revoke_endpoint_kills_the_grant_for_refresh_and_access_tokens_and_ignores_other_clients(): void
    {
        $user = User::factory()->create();
        $client = $this->client();
        $revoke = fn (string $token, string $clientId): TestResponse => $this->post('/oauth/revoke', ['token' => $token, 'client_id' => $clientId], ['Accept' => 'application/json']);

        $tokens = $this->tokens($user, $client);
        $revoke($tokens['refresh_token'], $this->client()->id)->assertOk();
        $revoke('unknown-token', $client->id)->assertOk();
        self::assertNull(OAuthGrant::query()->firstOrFail()->revoked_at);

        $revoke($tokens['refresh_token'], $client->id)->assertOk();
        self::assertNotNull(OAuthGrant::query()->firstOrFail()->revoked_at);
        $this->forgetAuth();
        $this->withToken($tokens['access_token'])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();

        $second = $this->tokens($user, $client);
        $revoke($second['access_token'], $client->id)->assertOk();
        $this->forgetAuth();
        $this->withToken($second['access_token'])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $second['refresh_token']], ['Accept' => 'application/json'])->assertStatus(400);
    }

    public function test_users_list_and_revoke_only_their_own_connected_apps(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $client = $this->client();
        $mine = $this->tokens($user, $client);
        $this->tokens($other, $client);

        $list = $this->actingAs($user)->getJson('/api/oauth/grants')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.client_name', 'Claude');
        $json = (string) $list->getContent();
        self::assertStringNotContainsString($mine['refresh_token'], $json);
        self::assertStringNotContainsString('hash', $json);

        $foreign = OAuthGrant::query()->where('user_id', $other->id)->firstOrFail();
        $this->actingAs($user)->deleteJson('/api/oauth/grants/'.$foreign->id)->assertNoContent();
        self::assertNull($foreign->fresh()->revoked_at);

        $own = OAuthGrant::query()->where('user_id', $user->id)->firstOrFail();
        $this->actingAs($user)->deleteJson('/api/oauth/grants/'.$own->id)->assertNoContent();
        $this->actingAs($user)->getJson('/api/oauth/grants')->assertOk()->assertJsonCount(0, 'data');
        $this->forgetAuth();
        $this->withToken($mine['access_token'])->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
    }

    public function test_authorize_entry_point_sends_guests_through_login_and_users_to_the_consent_screen(): void
    {
        $query = 'client_id=abc&state=xyz';

        $this->get('/oauth/authorize?'.$query)->assertRedirect('/login');
        self::assertSame('/oauth/consent?'.$query, session('url.intended'));

        $this->actingAs(User::factory()->create())->get('/oauth/authorize?'.$query)->assertRedirect('/oauth/consent?'.$query);
    }
}
