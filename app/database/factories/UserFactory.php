<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Genera atributos de usuario para las pruebas que utilizan una fábrica.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Hash de la contraseña que comparten los usuarios creados por esta fábrica.
     */
    protected static ?string $password;

    /**
     * Genera datos de identidad y reutiliza el hash de la contraseña entre usuarios de prueba.
     *
     * @return array<string, mixed> Atributos que utilizará la fábrica.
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

    /**
     * Devuelve la fábrica con la fecha de verificación de correo vacía.
     *
     * @return static Fábrica con el correo pendiente de verificación.
     */
    public function unverified(): static
    {
        return $this->state([
            'email_verified_at' => null,
        ]);
    }
}
