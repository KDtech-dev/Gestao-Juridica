<?php

namespace Tests\Feature;

use App\Models\Advogado;
use App\Models\Categoria;
use App\Models\UserEmailToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AdvogadoPublicoVisibilidadeTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function advogado(string $oab, array $atributos = [], ?string $token = null): Advogado
    {
        $user = $this->usuarioComPapel('advogado', $atributos);

        if ($token) {
            $user->emailTokens()->create([
                'tipo' => $token,
                'email' => $user->email,
                'token_hash' => hash('sha256', $oab),
                'expires_at' => now()->addDay(),
            ]);
        }

        return Advogado::create(['user_id' => $user->id, 'oab_numero' => $oab, 'oab_uf' => 'MG']);
    }

    public function test_site_publico_lista_so_advogados_ativos_com_email_confirmado(): void
    {
        $categoria = Categoria::factory()->create();
        $convitePendente = $this->advogado('100001', ['email_verified_at' => null], UserEmailToken::CONVITE);
        $confirmacaoPendente = $this->advogado('100002', ['email_verified_at' => null], UserEmailToken::CONFIRMACAO);
        $desativado = $this->advogado('100003', ['desativado_em' => now()->subDay()]);
        $ativo = $this->advogado('100004');

        foreach ([$convitePendente, $confirmacaoPendente, $desativado, $ativo] as $advogado) {
            $advogado->categorias()->attach($categoria->id);
        }

        $this->assertSame(
            [$ativo->user_id],
            array_column($this->getJson('/api/advogados')->assertOk()->json('data'), 'uuid'),
        );

        $this->assertSame(
            [$ativo->user_id],
            array_column($this->getJson("/api/advogados?categoria={$categoria->id}")->assertOk()->json('data'), 'uuid'),
        );
    }
}
