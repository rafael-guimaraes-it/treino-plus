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
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Personal já aprovado, com código de convite (para testes e demonstração). */
    public function personalAprovado(): static
    {
        return $this->state(fn () => [
            'role' => User::PERSONAL,
            'personal_status' => User::APROVADO,
            'personal_reviewed_at' => now(),
        ])->afterCreating(fn (User $u) => $u->regenerateInviteCode());
    }

    /** Personal que acabou de se cadastrar: aguardando aprovação, sem código. */
    public function personalPendente(): static
    {
        return $this->state(fn () => [
            'role' => User::PERSONAL,
            'personal_status' => User::PENDENTE,
        ]);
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
