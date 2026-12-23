<?php

namespace Tests\Feature;

use App\Models\Anexo;
use App\Models\Caso;
use App\Models\Categoria;
use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CasoEdicaoUnicaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_caso_clientes_e_advogado_sao_gravados_juntos(): void
    {
        $this->entrarComo('admin');
        $advogado = $this->usuarioComPapel('advogado');
        $caso = Caso::factory()->create();
        $cliente = Cliente::factory()->create();

        $this->post("/api/casos/{$caso->id}", [
            '_method' => 'PUT',
            'titulo' => 'Novo título',
            'advogado_id' => $advogado->id,
            'clientes' => [['id' => $cliente->id, 'papel' => 'réu']],
        ])->assertOk()
            ->assertJsonPath('advogado.id', $advogado->id)
            ->assertJsonPath('clientes.0.papel', 'réu');
    }

    public function test_falha_no_meio_da_edicao_nao_deixa_metade_salva(): void
    {
        Storage::fake('local');
        $this->entrarComo('admin');
        $antigo = Cliente::factory()->create();
        $caso = Caso::factory()->create(['titulo' => 'Original']);
        $caso->clientes()->attach($antigo->id, ['papel' => 'autor']);
        Anexo::created(fn () => throw new RuntimeException('falha simulada'));

        $this->post("/api/casos/{$caso->id}", [
            '_method' => 'PUT',
            'titulo' => 'Alterado',
            'clientes' => [['id' => Cliente::factory()->create()->id]],
            'anexos' => [UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')],
        ])->assertStatus(500);

        $this->assertSame('Original', $caso->fresh()->titulo);
        $this->assertSame([$antigo->id], $caso->clientes()->pluck('clientes.id')->all());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_campos_vazios_do_formulario_limpam_os_valores(): void
    {
        $this->entrarComo('admin');
        $caso = Caso::factory()->create(['advogado_id' => $this->usuarioComPapel('advogado')->id, 'descricao' => 'Texto']);
        $caso->clientes()->attach(Cliente::factory()->create()->id, ['papel' => 'autor']);
        $caso->categorias()->attach(Categoria::factory()->create()->id);

        $this->post("/api/casos/{$caso->id}", ['_method' => 'PUT', 'titulo' => 'Só o título'])->assertOk();
        $this->assertSame([1, 1], [$caso->clientes()->count(), $caso->categorias()->count()]);
        $this->assertNotNull($caso->fresh()->advogado_id);

        $this->post("/api/casos/{$caso->id}", [
            '_method' => 'PUT', 'advogado_id' => '', 'descricao' => '', 'clientes' => '', 'categorias' => '',
        ])->assertOk();

        $this->assertSame([0, 0], [$caso->clientes()->count(), $caso->categorias()->count()]);
        $this->assertNull($caso->fresh()->advogado_id);
        $this->assertNull($caso->fresh()->descricao);
    }

    public function test_responsaveis_lista_ativos_e_o_valor_atual(): void
    {
        $ativo = $this->usuarioComPapel('advogado', ['name' => 'Ana']);
        $inativo = $this->usuarioComPapel('advogado', ['name' => 'Bia', 'desativado_em' => now()]);
        $this->entrarComo('admin', ['name' => 'Caio']);

        $this->assertSame(['Ana', 'Caio'], array_column($this->getJson('/api/casos/responsaveis')->assertOk()->json('data'), 'name'));
        $this->getJson("/api/casos/responsaveis?incluir={$inativo->id}")
            ->assertJsonPath('data.0.id', $ativo->id)
            ->assertJsonPath('data.1.desativado', true);

        $this->entrarComo(null);
        $this->getJson('/api/casos/responsaveis')->assertForbidden();
    }
}
