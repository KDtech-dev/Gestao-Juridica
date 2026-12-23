<?php

namespace Database\Factories;

use App\Enums\RoleEnum;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;


class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'cpf' => fake()->unique()->numerify('###########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }
    
    public function configure()
    {
        return $this->afterCreating(function (User $user) {

            $roles = [
                RoleEnum::ADMIN->value,
                RoleEnum::ADVOGADO->value,
                RoleEnum::FUNCIONARIO->value,
            ];

            foreach ($roles as $role) {
                Role::firstOrCreate([
                    'name' => $role,
                    'guard_name' => 'api',
                ]);
            }

            $user->assignRole(fake()->randomElement($roles));
        });
    }

    public function comPapel(RoleEnum $papel): static
    {
        return $this->afterCreating(fn (User $user) => $user->syncRoles([$papel->value]));
    }

    public function unverified(): static
    {
        return $this->state(fn(array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
