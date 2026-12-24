<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginRobustoTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('formasDoCpf')]
    public function test_cpf_entra_com_ou_sem_pontuacao(string $cpf): void
    {
        User::factory()->create(['cpf' => '11144477735', 'password' => Hash::make('senha-correta1')]);

        $this->postJson('/api/auth/login', ['identifier' => $cpf, 'password' => 'senha-correta1'])->assertOk();
    }

    public static function formasDoCpf(): array
    {
        return ['digitos' => ['11144477735'], 'pontuado' => ['111.444.777-35'], 'com espacos' => [' 111.444.777-35 ']];
    }

    public function test_pontuacao_diferente_nao_contorna_o_limite_de_tentativas(): void
    {
        foreach (['11144477735', '111.444.777-35', '111444777-35', '111.444777-35', '111.444.77735'] as $forma) {
            $this->postJson('/api/auth/login', ['identifier' => $forma, 'password' => 'errada'])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', ['identifier' => '11144477735', 'password' => 'errada'])->assertTooManyRequests();
    }

    #[DataProvider('identificadoresInvalidos')]
    public function test_identificador_malformado_responde_422(mixed $identificador): void
    {
        $this->postJson('/api/auth/login', ['identifier' => $identificador, 'password' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');
    }

    public static function identificadoresInvalidos(): array
    {
        return ['lista' => [['a']], 'objeto' => [['a' => 'b']], 'numero' => [123], 'texto' => ['abc'], 'nulo' => [null]];
    }

    public function test_senha_e_verificada_mesmo_sem_usuario(): void
    {
        $hash = Hash::spy();
        $hash->shouldReceive('make')->andReturn('hash-ficticio');
        $hash->shouldReceive('check')->once()->andReturnFalse();

        $this->postJson('/api/auth/login', ['identifier' => 'ninguem@example.com', 'password' => 'qualquer1'])
            ->assertUnprocessable();
    }
}
