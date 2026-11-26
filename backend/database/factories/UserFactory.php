<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'prenom' => fake()->firstName(),
            'nom' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'telephone' => fake()->numerify('06########'),
            'password' => static::$password ??= Hash::make('password123'),
            'role' => 'CLIENT',
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'ADMIN']);
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => ['role' => 'SUPER_ADMIN']);
    }
}
