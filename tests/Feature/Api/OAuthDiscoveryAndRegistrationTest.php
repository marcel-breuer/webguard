<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Package;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OAuthDiscoveryAndRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_documents_describe_the_mcp_resource_and_pkce(): void
    {
        $base = rtrim((string) config('app.url'), '/');

        $this->getJson('/.well-known/oauth-protected-resource')
            ->assertOk()
            ->assertJsonPath('resource', $base.'/api/mcp')
            ->assertJsonPath('authorization_servers.0', $base);
        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('code_challenge_methods_supported', ['S256'])
            ->assertJsonPath('registration_endpoint', $base.'/oauth/register')
            ->assertJsonPath('token_endpoint', $base.'/oauth/token');
    }

    public function test_unauthenticated_mcp_requests_point_to_the_resource_metadata(): void
    {
        $response = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();

        self::assertStringContainsString('resource_metadata="', (string) $response->headers->get('WWW-Authenticate'));
        self::assertStringContainsString('/.well-known/oauth-protected-resource', (string) $response->headers->get('WWW-Authenticate'));
    }

    public function test_existing_api_keys_still_authenticate_against_mcp(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $token = $user->createToken('key', ['management:read'])->plainTextToken;

        $status = $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode();

        self::assertNotContains($status, [401, 403]);
    }

    public function test_dynamic_registration_accepts_https_and_loopback_redirects_only(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'Claude <b>Desktop</b>', 'redirect_uris' => ['https://client.example.test/cb', 'http://127.0.0.1:8123/cb']])
            ->assertCreated()
            ->assertJsonPath('client_name', 'Claude Desktop')
            ->assertJsonPath('token_endpoint_auth_method', 'none')
            ->assertJsonStructure(['client_id']);
        $this->assertDatabaseCount('oauth_clients', 1);

        foreach (['http://client.example.test/cb', 'javascript:alert(1)', 'ftp://client.example.test/cb'] as $uri) {
            $this->postJson('/oauth/register', ['client_name' => 'Bad', 'redirect_uris' => [$uri]])->assertUnprocessable();
        }
        $this->postJson('/oauth/register', ['client_name' => 'Many', 'redirect_uris' => array_fill(0, 11, 'https://client.example.test/cb')])->assertUnprocessable();
        $this->assertDatabaseCount('oauth_clients', 1);
    }
}
