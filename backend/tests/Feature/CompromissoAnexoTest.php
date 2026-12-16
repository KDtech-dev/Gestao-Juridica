<?php

namespace Tests\Feature;

use App\Models\Compromisso;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompromissoAnexoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        Queue::fake();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $this->user = User::factory()->create();
        foreach (['compromissos.visualizar', 'compromissos.criar', 'compromissos.editar'] as $permission) {
            $this->user->givePermissionTo(Permission::findOrCreate($permission, 'api'));
        }
        $this->actingAs($this->user, 'sanctum');
    }

    private function payload(UploadedFile $anexo): array
    {
        return [
            'titulo' => 'Audiência',
            'tipo' => 'AUDIENCIA',
            'status' => 'PENDENTE',
            'data' => '2026-12-20',
            'hora' => '09:00',
            'starts_at' => '2026-12-20 09:00:00',
            'user_id' => $this->user->id,
            'anexo' => $anexo,
        ];
    }

    public function test_accepts_documents_and_images_up_to_10mb(): void
    {
        $this->post('/api/compromissos', $this->payload(UploadedFile::fake()->create('pauta.pdf', 2048, 'application/pdf')), ['Accept' => 'application/json'])
            ->assertSuccessful();

        $this->assertDatabaseCount('compromissos', 1);
    }

    public function test_rejects_other_file_types_and_large_files(): void
    {
        $this->post('/api/compromissos', $this->payload(UploadedFile::fake()->create('script.sh', 1, 'application/x-sh')), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.anexo.0', 'validation.anexos.arquivo.mimes');

        $this->post('/api/compromissos', $this->payload(UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf')), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.anexo.0', 'validation.anexos.arquivo.max');

        $this->assertDatabaseCount('compromissos', 0);
    }

    public function test_update_applies_the_same_rule(): void
    {
        $compromisso = Compromisso::factory()->paraUsuario($this->user)->create(['data' => '2026-12-20', 'hora' => '09:00']);

        $this->post("/api/compromissos/{$compromisso->id}", array_merge(
            $this->payload(UploadedFile::fake()->create('virus.exe', 1, 'application/x-msdownload')),
            ['_method' => 'PUT'],
        ), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.anexo.0', 'validation.anexos.arquivo.mimes');
    }
}
