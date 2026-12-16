<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\User;
use App\Rules\Cnpj;
use App\Rules\Cpf;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentoValidacaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $admin->syncRoles(['admin']);
        $this->actingAs($admin, 'sanctum');
    }

    public static function cpfs(): array
    {
        return [
            'válido com máscara' => ['529.982.247-25', true],
            'válido sem máscara' => ['52998224725', true],
            'sequência repetida' => ['111.111.111-11', false],
            'dígito errado' => ['529.982.247-24', false],
            'curto' => ['5299822472', false],
        ];
    }

    #[DataProvider('cpfs')]
    public function test_cpf_rule(string $cpf, bool $valido): void
    {
        $this->assertSame($valido, Cpf::isValid($cpf));
    }

    public function test_cnpj_rule(): void
    {
        $this->assertTrue(Cnpj::isValid('11.222.333/0001-81'));
        $this->assertFalse(Cnpj::isValid('11.222.333/0001-80'));
        $this->assertFalse(Cnpj::isValid('00.000.000/0000-00'));
        $this->assertFalse(Cnpj::isValid('1122233300018'));
    }

    private function userPayload(string $cpf): array
    {
        return [
            'name' => 'Pessoa',
            'email' => 'pessoa@example.test',
            'cpf' => $cpf,
            'password' => 'senha1234',
            'password_confirmation' => 'senha1234',
            'role' => 'funcionario',
            'cor_perfil' => ProfileColors::OPTIONS[1],
        ];
    }

    public function test_user_creation_rejects_invalid_cpf(): void
    {
        $this->postJson('/api/users', $this->userPayload('111.111.111-11'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.cpf.0', 'validation.cpf.invalid');

        $this->postJson('/api/users', $this->userPayload('529.982.247-24'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.cpf.0', 'validation.cpf.invalid');
    }

    public function test_user_update_rejects_invalid_cpf(): void
    {
        $user = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[2]]);

        $this->putJson("/api/users/{$user->id}", ['cpf' => '22222222222'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cpf.0', 'validation.cpf.invalid');
    }

    private function clientePayload(string $documento): array
    {
        return [
            'name' => 'Cliente',
            'cpf_cnpj' => $documento,
            'email' => 'cliente@gmail.com',
        ];
    }

    public function test_client_rejects_invalid_cpf_or_cnpj(): void
    {
        $this->postJson('/api/clientes', $this->clientePayload('11.222.333/0001-80'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.cpf_cnpj.0', 'validation.cpf_cnpj.invalid');

        $this->postJson('/api/clientes', $this->clientePayload('123456789012'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.cpf_cnpj.0', 'validation.cpf_cnpj.invalid');

        $cliente = Cliente::factory()->create();
        $this->putJson("/api/clientes/{$cliente->id}", ['cpf_cnpj' => '333.333.333-33'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cpf_cnpj.0', 'validation.cpf_cnpj.invalid');
    }
}
