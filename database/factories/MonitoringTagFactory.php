<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MonitoringTag;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonitoringTag> */
class MonitoringTagFactory extends Factory
{
    protected $model = MonitoringTag::class;

    public function definition(): array
    {
        return ['user_id' => User::factory(), 'name' => fake()->unique()->word(), 'color' => '#2563EB'];
    }
}
