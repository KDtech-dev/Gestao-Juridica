<?php

namespace Tests\Feature;

use App\Models\Compromisso;
use App\Models\Notificacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CompromissoCrudTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge([
            'titulo' => 'Audiência de instrução',
            'descricao' => 'Levar documentos.',
            'data' => now()->addDays(3)->toDateString(),
            'hora' => '14:30',
            'tipo' => 'AUDIENCIA',
        ], $extra);
    }

    public function test_sem_autenticacao_recebe_401(): void
    {
        $this->getJson('/api/compromissos')->assertUnauthorized();
    }

    public function test_usuario_sem_papel_nao_acessa_compromissos(): void
    {
        $this->entrarComo(null);

        $this->getJson('/api/compromissos')->assertForbidden();
        $this->postJson('/api/compromissos', $this->payload())->assertForbidden();
    }

    public function test_funcionario_cria_compromisso_para_si(): void
    {
        $user = $this->entrarComo('funcionario');

        $id = $this->postJson('/api/compromissos', $this->payload())
            ->assertOk()
            ->assertJsonPath('data.titulo', 'Audiência de instrução')
            ->json('data.id');

        $this->assertDatabaseHas('compromissos', [
            'id' => $id,
            'user_id' => $user->id,
            'tipo' => 'AUDIENCIA',
            'status' => 'PENDENTE',
        ]);
    }

    public function test_advogado_cria_compromisso_para_outro_responsavel(): void
    {
        $responsavel = $this->usuarioComPapel('funcionario');
        $this->entrarComo('advogado');

        $id = $this->postJson('/api/compromissos', $this->payload(['user_id' => $responsavel->id]))
            ->assertOk()
            ->json('data.id');

        $this->assertDatabaseHas('compromissos', ['id' => $id, 'user_id' => $responsavel->id]);
    }

    public function test_campos_obrigatorios_e_tipo_sao_validados(): void
    {
        $this->entrarComo('advogado');

        $this->postJson('/api/compromissos', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['titulo', 'data', 'tipo']);

        $this->postJson('/api/compromissos', $this->payload(['tipo' => 'FESTA']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo']);

        $this->postJson('/api/compromissos', $this->payload(['user_id' => '01a00000-0000-7000-8000-000000000000']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseCount('compromissos', 0);
    }

    public function test_visao_pessoal_lista_so_os_compromissos_do_usuario(): void
    {
        $user = $this->entrarComo('advogado');
        $outro = $this->usuarioComPapel('funcionario');
        $meu = Compromisso::factory()->create(['user_id' => $user->id]);
        $alheio = Compromisso::factory()->create(['user_id' => $outro->id]);

        $pessoal = collect($this->getJson('/api/compromissos?visao=pessoal')->assertOk()->json('data'))->pluck('id');
        $publica = collect($this->getJson('/api/compromissos')->assertOk()->json('data'))->pluck('id');

        $this->assertSame([$meu->id], $pessoal->all());
        $this->assertEqualsCanonicalizing([$meu->id, $alheio->id], $publica->all());
    }

    public function test_advogado_consulta_e_edita_compromisso(): void
    {
        $user = $this->entrarComo('advogado');
        $compromisso = Compromisso::factory()->create([
            'user_id' => $user->id,
            'data' => now()->addDays(2)->toDateString(),
        ]);

        $this->getJson("/api/compromissos/{$compromisso->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $compromisso->id);

        $this->putJson("/api/compromissos/{$compromisso->id}", [
            'titulo' => 'Reunião remarcada',
            'status' => 'CONCLUIDO',
        ])->assertOk()->assertJsonPath('data.titulo', 'Reunião remarcada');

        $this->assertDatabaseHas('compromissos', [
            'id' => $compromisso->id,
            'titulo' => 'Reunião remarcada',
            'status' => 'CONCLUIDO',
        ]);
    }

    public function test_agenda_compartilhada_permite_editar_compromisso_de_outra_pessoa(): void
    {
        $compromisso = Compromisso::factory()->create([
            'user_id' => $this->usuarioComPapel('advogado')->id,
            'data' => now()->addDays(2)->toDateString(),
        ]);

        foreach (['advogado', 'funcionario', 'admin'] as $papel) {
            $this->entrarComo($papel);
            $this->putJson("/api/compromissos/{$compromisso->id}", ['titulo' => "Alterado por {$papel}"])
                ->assertOk()
                ->assertJsonPath('data.titulo', "Alterado por {$papel}");
        }
    }

    public function test_advogado_e_funcionario_nao_excluem_compromisso(): void
    {
        $compromisso = Compromisso::factory()->create(['user_id' => $this->usuarioComPapel('advogado')->id]);

        foreach (['advogado', 'funcionario'] as $papel) {
            $this->entrarComo($papel);
            $this->deleteJson("/api/compromissos/{$compromisso->id}")->assertForbidden();
        }

        $this->assertDatabaseHas('compromissos', ['id' => $compromisso->id]);
    }

    public function test_admin_exclui_compromisso_e_as_notificacoes_dele(): void
    {
        $responsavel = $this->usuarioComPapel('advogado');
        $compromisso = Compromisso::factory()->create([
            'user_id' => $responsavel->id,
            'data' => now()->toDateString(),
        ]);
        Notificacao::create([
            'usuario_id' => $responsavel->id,
            'compromisso_id' => $compromisso->id,
            'tipo' => 'COMPROMISSO_HOJE',
            'titulo' => 'Compromisso para hoje',
            'mensagem' => 'Teste',
            'dados' => ['compromisso_id' => $compromisso->id, 'janela' => 'hoje'],
        ]);
        $this->entrarComo('admin');

        $this->deleteJson("/api/compromissos/{$compromisso->id}")->assertOk();

        $this->assertDatabaseMissing('compromissos', ['id' => $compromisso->id]);
        $this->assertDatabaseMissing('notificacoes', ['compromisso_id' => $compromisso->id]);
    }

    public function test_compromisso_inexistente_retorna_404(): void
    {
        $this->entrarComo('advogado');

        $this->getJson('/api/compromissos/01a00000-0000-7000-8000-000000000000')->assertNotFound();
    }
}
