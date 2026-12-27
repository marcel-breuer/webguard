<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::where('email', 'admin@example.com')->first();

        if ($user) {
            $user->delete();
        }

        $user = User::factory()->create([
            'name' => 'Marcel Breuer',
            'password' => 'password',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN->value,
        ]);

        User::query()->updateOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Demo User',
                'password' => 'password',
                'role' => UserRole::DEMO->value,
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'member@example.com'],
            [
                'name' => 'Member User',
                'password' => 'password',
                'role' => UserRole::REGULAR->value,
            ]
        );
    }
}
