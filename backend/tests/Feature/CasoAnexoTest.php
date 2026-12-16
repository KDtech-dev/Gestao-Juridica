<?php

namespace Tests\Feature;

use App\Models\Anexo;
use App\Models\Caso;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CasoAnexoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->user = User::factory()->create();
        foreach (['casos.visualizar', 'casos.criar', 'casos.editar'] as $permission) {
            $this->user->givePermissionTo(Permission::findOrCreate($permission, 'api'));
        }
        $this->actingAs($this->user, 'sanctum');
    }

    public function test_case_creation_stores_private_attachments_accessible_through_both_routes(): void
    {
        $response = $this->post('/api/casos', [
            'titulo' => 'Caso com anexo',
            'data_abertura' => '2026-09-17',
            'advogado_id' => $this->user->id,
            'anexos' => [UploadedFile::fake()->createWithContent('contrato.pdf', '%PDF-1.4 contrato')],
        ])->assertCreated()->assertJsonPath('anexos.0.nome', 'contrato.pdf');

        $anexo = Anexo::sole();
        $this->assertStringStartsWith('casos/'.$response->json('id').'/anexos/', $anexo->arquivo);
        Storage::disk('local')->assertExists($anexo->arquivo);
        Storage::disk('public')->assertMissing($anexo->arquivo);

        $url = '/api/casos/'.$response->json('id').'/anexos/'.$anexo->uuid;
        $inline = $this->get($url)->assertOk();
        $this->assertSame('%PDF-1.4 contrato', file_get_contents($inline->baseResponse->getFile()->getPathname()));
        $this->get($url.'/download')->assertOk()->assertDownload('contrato.pdf')->assertStreamedContent('%PDF-1.4 contrato');

        $this->get('/api/anexos/'.$anexo->uuid.'/visualizar')->assertOk()->assertStreamedContent('%PDF-1.4 contrato');
        $this->get('/api/anexos/'.$anexo->uuid.'/download')->assertOk()->assertDownload('contrato.pdf');
    }

    public function test_update_removes_attachment_by_uuid_and_adds_new_files(): void
    {
        $caso = Caso::factory()->create(['advogado_id' => $this->user->id, 'numero_processo' => null]);
        $anexo = $caso->anexos()->create([
            'arquivo' => "casos/{$caso->id}/anexos/antigo.pdf",
            'nome_arquivo' => 'antigo.pdf',
        ]);
        Storage::disk('local')->put($anexo->arquivo, 'conteudo original');

        $this->post('/api/casos/'.$caso->id, [
            '_method' => 'PUT',
            'anexos_remover' => [$anexo->uuid],
            'anexos' => [UploadedFile::fake()->create('novo.pdf', 10, 'application/pdf')],
        ])->assertOk()->assertJsonPath('anexos.0.nome', 'novo.pdf')->assertJsonCount(1, 'anexos');

        $this->assertSoftDeleted($anexo);
        Storage::disk('local')->assertMissing($anexo->arquivo);

        $url = '/api/casos/'.$caso->id.'/anexos/'.$anexo->uuid;
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'/download')->assertNotFound();
    }

    public function test_attachments_cannot_be_accessed_or_removed_through_another_case(): void
    {
        $caso = Caso::factory()->create(['advogado_id' => $this->user->id, 'numero_processo' => null]);
        $outro = Caso::factory()->create(['advogado_id' => $this->user->id, 'numero_processo' => null]);
        $anexo = $outro->anexos()->create([
            'arquivo' => "casos/{$outro->id}/anexos/outro.pdf",
            'nome_arquivo' => 'outro.pdf',
        ]);
        Storage::disk('local')->put($anexo->arquivo, 'outro caso');

        $url = '/api/casos/'.$caso->id.'/anexos/'.$anexo->uuid;
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'/download')->assertNotFound();

        $this->putJson('/api/casos/'.$caso->id, [
            'anexos_remover' => [$anexo->uuid],
        ])->assertOk();

        $this->assertNotSoftDeleted($anexo);
        Storage::disk('local')->assertExists($anexo->arquivo);
    }

    public function test_attachments_require_case_view_permission(): void
    {
        $caso = Caso::factory()->create(['advogado_id' => $this->user->id, 'numero_processo' => null]);
        $anexo = $caso->anexos()->create([
            'arquivo' => "casos/{$caso->id}/anexos/sigiloso.pdf",
            'nome_arquivo' => 'sigiloso.pdf',
        ]);
        Storage::disk('local')->put($anexo->arquivo, 'sigiloso');

        $this->actingAs(User::factory()->create(), 'sanctum');

        $this->getJson('/api/casos/'.$caso->id.'/anexos/'.$anexo->uuid.'/download')->assertForbidden();
        $this->getJson('/api/anexos/'.$anexo->uuid.'/download')->assertForbidden();
    }
}
