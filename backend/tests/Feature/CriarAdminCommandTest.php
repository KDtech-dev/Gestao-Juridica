<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CriarAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();
    }

    public function test_creates_a_verified_admin_that_can_log_in(): void
    {
        $this->seed(RolesSeeder::class);

        $this->artisan('usuarios:criar-admin', ['--name' => 'Pessoa Admin', '--email' => 'admin@example.test', '--cpf' => '529.982.247-25'])
            ->expectsQuestion('Senha (mínimo 8 caracteres, com letras e números)', 'senhaForte1')
            ->expectsQuestion('Confirme a senha', 'senhaForte1')
            ->expectsOutputToContain('Administrador criado: admin@example.test')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('admin'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('52998224725', $user->cpf);
        $this->assertNotNull($user->cor_perfil);
        $this->assertTrue(Hash::check('senhaForte1', $user->password));

        $this->postJson('/api/auth/login', ['identifier' => 'admin@example.test', 'password' => 'senhaForte1'])->assertOk();
    }

    public function test_asks_for_missing_fields_and_rejects_invalid_data(): void
    {
        $this->seed(RolesSeeder::class);

        $this->artisan('usuarios:criar-admin')
            ->expectsQuestion('Nome completo', 'Pessoa Admin')
            ->expectsQuestion('E-mail', 'admin@example.test')
            ->expectsQuestion('CPF', '111.111.111-11')
            ->expectsQuestion('Senha (mínimo 8 caracteres, com letras e números)', 'curta')
            ->expectsQuestion('Confirme a senha', 'outra')
            ->expectsOutputToContain('CPF inválido.')
            ->expectsOutputToContain('A senha precisa ter pelo menos 8 caracteres.')
            ->expectsOutputToContain('A confirmação não confere com a senha.')
            ->expectsOutputToContain('A senha precisa ter letras e números.')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_requires_the_roles_to_be_seeded_first(): void
    {
        $this->artisan('usuarios:criar-admin')
            ->expectsOutputToContain('php artisan db:seed')
            ->assertFailed();
    }
}
