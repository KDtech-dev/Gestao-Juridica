<?php

namespace Tests\Feature;

use App\Enums\StatusPublicacao;
use App\Models\Compromisso;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ListagensPaginadasTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function compromisso(User $user, string $data, string $hora = '10:00', array $extra = []): string
    {
        return Compromisso::factory()->create(['user_id' => $user->id, 'data' => $data, 'hora' => $hora, 'status' => 'PENDENTE'] + $extra)->id;
    }

    private function ids(string $consulta): array
    {
        return array_column($this->getJson('/api/compromissos?'.$consulta)->assertOk()->json('data'), 'id');
    }

    public function test_atrasados_mostra_so_pendentes_que_ja_passaram(): void
    {
        Carbon::setTestNow('2026-12-17 12:00:00');
        $user = $this->entrarComo('advogado');
        $antigo = $this->compromisso($user, '2026-12-14');
        $deManha = $this->compromisso($user, '2026-12-17', '11:59');
        $deTarde = $this->compromisso($user, '2026-12-17', '12:01');
        $concluido = Compromisso::factory()->create(['user_id' => $user->id, 'data' => '2026-12-10', 'status' => 'CONCLUIDO'])->id;
        $cancelado = Compromisso::factory()->create(['user_id' => $user->id, 'data' => '2026-12-09', 'status' => 'CANCELADO'])->id;

        $this->assertSame([$antigo, $deManha], $this->ids('periodo=overdue'));
        $this->assertSame([$deTarde, $deManha, $antigo, $concluido, $cancelado], $this->ids('periodo=all'));
    }

    public function test_agenda_filtra_por_intervalo_tipo_e_pagina(): void
    {
        $user = $this->entrarComo('advogado');
        $this->compromisso($user, '2026-11-30');
        $primeiro = $this->compromisso($user, '2026-12-01', extra: ['tipo' => 'PRAZO']);
        $ultimo = $this->compromisso($user, '2026-12-31', extra: ['tipo' => 'REUNIAO']);
        $this->compromisso($user, '2027-01-01');

        $this->assertSame([$primeiro, $ultimo], $this->ids('de=2026-12-01&ate=2026-12-31'));
        $this->assertSame([$ultimo], $this->ids('de=2026-12-01&ate=2026-12-31&tipo=REUNIAO'));

        $this->getJson('/api/compromissos?per_page=3&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/compromissos?per_page=999')->assertUnprocessable();
        $this->getJson('/api/compromissos?de=2026-12-31&ate=2026-12-01')->assertUnprocessable();
    }

    public function test_sem_parametros_a_lista_de_compromissos_tem_limite(): void
    {
        $user = $this->entrarComo('advogado');
        $modelo = Compromisso::factory()->raw(['user_id' => $user->id]);
        Compromisso::unguarded(fn () => Compromisso::query()->fillAndInsert(array_fill(0, 105, $modelo)));

        $this->getJson('/api/compromissos')->assertOk()->assertJsonCount(100, 'data')->assertJsonPath('meta.total', 105);
    }

    public function test_listas_de_publicacoes_omitem_o_texto_completo(): void
    {
        $user = $this->entrarComo('admin');
        $texto = '<p>Início</p><p>'.trim(str_repeat('palavra ', 400)).' fim&amp;</p>';
        $publicacao = Publicacao::factory()->create([
            'user_id' => $user->id,
            'conteudo' => $texto,
            'status' => StatusPublicacao::PUBLICADO,
            'publicado_em' => now(),
        ]);
        Publicacao::factory()->create([
            'user_id' => $user->id,
            'status' => StatusPublicacao::PUBLICADO,
            'publicado_em' => now()->subDay(),
        ]);

        foreach (['/api/publicacoes', '/api/posts'] as $rota) {
            $lista = $this->getJson($rota)->assertOk()->assertJsonPath('meta.total', 2);
            $item = collect($lista->json('data'))->firstWhere('id', $publicacao->id);

            $this->assertArrayNotHasKey('conteudo', $item);
            $this->assertStringStartsWith('Início palavra palavra', $item['trecho']);
            $this->assertSame(300, mb_strlen($item['trecho']));
            $this->assertSame(3, $item['tempo_leitura']);
            $this->getJson($rota.'?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data');
            $this->getJson("{$rota}/{$publicacao->id}")->assertOk()->assertJsonPath('data.conteudo', $texto);
        }

        $this->assertSame($texto, $publicacao->fresh()->conteudo);
    }
}
