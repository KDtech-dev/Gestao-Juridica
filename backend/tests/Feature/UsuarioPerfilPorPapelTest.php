<?php

namespace Tests\Feature;

use App\Models\Advogado;
use App\Models\User;
use App\Services\ProfileColorService;
use App\Support\ProfileColors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class UsuarioPerfilPorPapelTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private const ENDERECO = ['logradouro' => 'Rua A', 'numero' => '12345678901234567890', 'bairro' => 'Centro', 'cidade' => 'Cidade', 'uf' => 'MG', 'cep' => '39000000'];

    private function dados(array $extra = []): array
    {
        return array_replace([
            'name' => 'Pessoa Nova', 'email' => 'nova@example.test', 'cpf' => '111.444.777-35', 'role' => 'advogado',
            'cor_perfil' => ProfileColors::OPTIONS[5],
            'advogado' => ['oab_numero' => '5555', 'oab_uf' => 'SP', 'data_nascimento' => '1990-05-20'],
        ], $extra);
    }

    public function test_decimo_nono_usuario_pode_ser_criado_repetindo_cor(): void
    {
        Notification::fake();
        $this->entrarComo('admin');
        User::factory()->count(17)->create();

        $this->postJson('/api/users', $this->dados())->assertCreated();
        $this->assertSame(19, User::count());
        $this->assertContains(app(ProfileColorService::class)->nextAvailable(), ProfileColors::OPTIONS);
    }

    public function test_cor_em_uso_e_recusada_enquanto_houver_livre_e_desativado_nao_ocupa(): void
    {
        Notification::fake();
        $this->entrarComo('admin');
        $outro = $this->usuarioComPapel('funcionario', ['cor_perfil' => ProfileColors::OPTIONS[5]]);

        $this->postJson('/api/users', $this->dados())->assertUnprocessable()->assertJsonValidationErrors(['cor_perfil' => 'validation.cor_perfil.unique']);
        $outro->forceFill(['desativado_em' => now()])->save();
        $this->postJson('/api/users', $this->dados())->assertCreated();
    }

    public function test_mesma_oab_em_ufs_diferentes_e_aceita_e_na_mesma_uf_nao(): void
    {
        Notification::fake();
        $this->entrarComo('admin');
        $outro = $this->usuarioComPapel('advogado');
        Advogado::create(['user_id' => $outro->id, 'oab_numero' => '5555', 'oab_uf' => 'MG']);

        $id = $this->postJson('/api/users', $this->dados())->assertCreated()->json('data.id') ?? User::where('email', 'nova@example.test')->value('id');
        $this->putJson("/api/users/{$id}", ['advogado' => ['oab_uf' => 'MG']])->assertUnprocessable()->assertJsonValidationErrors('advogado.oab_uf');
        $this->putJson("/api/users/{$id}", ['advogado' => ['oab_numero' => '5555', 'oab_uf' => 'MG']])->assertUnprocessable()->assertJsonValidationErrors('advogado.oab_numero');
    }

    public function test_data_do_advogado_e_gravada_e_campos_podem_ser_limpos(): void
    {
        Notification::fake();
        $this->entrarComo('admin');
        $this->postJson('/api/users', $this->dados())->assertCreated();
        $user = User::where('email', 'nova@example.test')->firstOrFail();
        $this->assertSame('1990-05-20', $user->advogado->data_nascimento->toDateString());

        $user->advogado->update(['celular' => '33999990000', 'resumo_pessoal' => 'texto']);
        $this->putJson("/api/users/{$user->id}", ['advogado' => ['celular' => null, 'resumo_pessoal' => '']])->assertOk();

        $perfil = $user->fresh()->advogado;
        $this->assertNull($perfil->celular);
        $this->assertNull($perfil->resumo_pessoal);
        $this->assertSame('5555', $perfil->oab_numero);
    }

    public function test_perfil_usado_segue_o_papel_atual(): void
    {
        $this->entrarComo('admin');
        $user = $this->usuarioComPapel('advogado');
        $user->funcionario()->create(['celular' => '33911111111']);
        Advogado::create(['user_id' => $user->id, 'oab_numero' => '777', 'oab_uf' => 'MG', 'celular' => '33922222222']);

        $this->assertSame('33922222222', $user->fresh()->celularWhatsApp());
        $this->putJson("/api/users/{$user->id}", ['endereco' => self::ENDERECO])->assertOk();

        $this->assertNull($user->fresh()->funcionario->endereco_id);
        $this->assertSame('12345678901234567890', $user->fresh()->advogado->endereco->numero);
    }

    public function test_endereco_enviado_na_troca_de_papel_vai_para_o_perfil_novo(): void
    {
        $this->entrarComo('admin');
        $user = $this->usuarioComPapel('funcionario');
        $user->funcionario()->create([]);

        $this->putJson("/api/users/{$user->id}", ['role' => 'advogado', 'endereco' => self::ENDERECO])->assertUnprocessable();
        $this->putJson("/api/users/{$user->id}", ['role' => 'advogado', 'advogado' => ['oab_numero' => '88', 'oab_uf' => 'MG'], 'endereco' => self::ENDERECO])->assertOk();

        $this->assertNotNull($user->fresh()->advogado->endereco_id);
        $this->assertNull($user->fresh()->funcionario->endereco_id);
    }

    public function test_quem_deixou_de_ser_advogado_sai_do_site_e_do_djen(): void
    {
        $user = $this->usuarioComPapel('advogado');
        Advogado::create(['user_id' => $user->id, 'oab_numero' => '999', 'oab_uf' => 'MG']);
        $this->assertCount(1, $this->getJson('/api/advogados')->assertOk()->json('data'));

        $user->syncRoles(['funcionario']);

        $this->assertCount(0, $this->getJson('/api/advogados')->json('data'));
        $this->assertSame(0, Advogado::query()->comUsuario()->count());
    }
}
