<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MonitoringStatus;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonitoringResponse> */
class MonitoringResponseFactory extends Factory
{
    protected $model = MonitoringResponse::class;

    public function definition(): array
    {
        return [
            'monitoring_id' => Monitoring::factory(),
            'status' => MonitoringStatus::UP,
            'response_time' => fake()->randomFloat(2, 1, 1000),
            'observed_at' => now(),
        ];
    }
}
