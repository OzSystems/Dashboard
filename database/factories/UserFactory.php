<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id' => fake()->unique()->numberBetween(800000, 1999999), // VATSIM CID
            'fname' => fake()->firstName(),
            'lname' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'remember_token' => Str::random(10),
        ];
    }

    public function withDiscord(): static
    {
        return $this->state(fn () => [
            'discord_user_id' => (string) fake()->unique()->numberBetween(100000000000000000, 999999999999999999),
            'discord_username' => fake()->userName(),
        ]);
    }
}
