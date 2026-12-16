<?php

namespace Tests\Concerns;

use App\Models\User;
use Database\Seeders\RolesSeeder;

trait CriaUsuariosComPapel
{
    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
    }

    protected function usuarioComPapel(?string $papel, array $atributos = []): User
    {
        $user = User::factory()->create($atributos);

        $user->syncRoles($papel === null ? [] : [$papel]);

        return $user;
    }

    protected function entrarComo(?string $papel, array $atributos = []): User
    {
        $user = $this->usuarioComPapel($papel, $atributos);
        $this->actingAs($user, 'sanctum');

        return $user;
    }
}
