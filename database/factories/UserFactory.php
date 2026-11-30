<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),

            'name' => fake()->name(),

            'email' => fake()->unique()->safeEmail(),

            'nisn' => null,

            'role' => UserRole::Teacher,

            'email_verified_at' => now(),

            'password' => static::$password ??=
                Hash::make('password'),

            'remember_token' => Str::random(10),

            'is_active' => true,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::Admin,
        ]);
    }

    public function teacher(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::Teacher,
        ]);
    }

    public function student(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::Student,

            'email' => null,

            'nisn' => fake()->unique()->numerify(
                '##########'
            ),

            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }
}