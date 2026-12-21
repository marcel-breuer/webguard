<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OAuthClient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OAuthClient> */
class OAuthClientFactory extends Factory
{
    protected $model = OAuthClient::class;

    public function definition(): array
    {
        return ['name' => fake()->company(), 'redirect_uris' => ['https://client.example.test/callback'], 'client_secret_hash' => null, 'registered_at' => now()];
    }
}
