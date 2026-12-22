<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StatusPage;
use App\Models\StatusPageWebhook;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StatusPageWebhook> */
class StatusPageWebhookFactory extends Factory
{
    protected $model = StatusPageWebhook::class;

    public function definition(): array
    {
        return ['status_page_id' => StatusPage::factory(), 'url' => 'https://example.com/webhook', 'secret' => $this->faker->sha256(), 'events' => ['incident.created'], 'enabled' => true];
    }
}
