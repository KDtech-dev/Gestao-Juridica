<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegraDeSenhaUnicaTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('senhasFracas')]
    public function test_senha_fraca_e_recusada_em_todos_os_caminhos(string $senha): void
    {
        $admin = User::factory()->create(['password' => Hash::make('senha-atual1')]);
        $admin->syncRoles(['admin']);
        $alvo = User::factory()->create(['email' => 'alvo@example.com']);

        $this->postJson('/api/auth/reset-password', [
            'token' => Password::createToken($alvo), 'email' => 'alvo@example.com', 'password' => $senha, 'password_confirmation' => $senha,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/auth/definir-senha', ['token' => 'x', 'password' => $senha, 'password_confirmation' => $senha])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->actingAs($admin, 'sanctum');
        $this->putJson("/api/users/{$alvo->id}/reset-password", [
            'admin_password' => 'senha-atual1', 'new_password' => $senha, 'new_password_confirmation' => $senha,
        ])->assertUnprocessable()->assertJsonValidationErrors('new_password');
        $resposta = $this->putJson('/api/profile/password', [
            'current_password' => 'senha-atual1', 'new_password' => $senha, 'new_password_confirmation' => $senha,
        ])->assertUnprocessable()->assertJsonValidationErrors('new_password');

        foreach ($resposta->json('errors.new_password') as $mensagem) {
            $this->assertMatchesRegularExpression('/^validation\.new_password\.(min|letters|numbers)$/', $mensagem);
        }
        $this->assertTrue(Hash::check('senha-atual1', $admin->fresh()->password));
    }

    public static function senhasFracas(): array
    {
        return ['so letras' => ['aaaaaaaa'], 'so numeros' => ['12345678'], 'curta' => ['abc123']];
    }
}
