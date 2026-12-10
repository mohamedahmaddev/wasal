<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // The real rule is alpha_dash, and faker's userName() can contain a dot.
            'username' => Str::of(fake()->unique()->userName())->replaceMatches('/[^A-Za-z0-9_-]/', '')->lower()->limit(24, '')->value(),
            // Not @example.com: that address is what marks a throwaway account
            // we made while building, so a factory person must not look like one.
            'email' => Str::of(fake()->unique()->userName())->lower()->append('@wasal.test')->value(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
