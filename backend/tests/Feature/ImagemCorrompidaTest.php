<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\Publicacao;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ImagemCorrompidaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolesSeeder::class);
        Sanctum::actingAs($this->admin = User::factory()->comPapel(RoleEnum::ADMIN)->create());
    }

    public function test_banner_corrompido_responde_erro_de_validacao(): void
    {
        $publicacao = Publicacao::factory()->create(['user_id' => $this->admin->id]);

        $this->postJson("/api/publicacoes/{$publicacao->id}/banner", ['imagem' => $this->corrompida()])
            ->assertUnprocessable()
            ->assertJsonPath('errors.imagem.0', 'validation.imagem.file');
    }

    public function test_foto_corrompida_nao_troca_a_atual(): void
    {
        $this->admin->update(['foto_perfil' => 'usuarios/atual.jpg']);

        $this->postJson('/api/profile/foto', ['foto_perfil' => $this->corrompida()])
            ->assertUnprocessable()
            ->assertJsonPath('errors.foto_perfil.0', 'validation.imagem.file');
        $this->assertSame('usuarios/atual.jpg', $this->admin->fresh()->foto_perfil);
    }

    private function corrompida(): UploadedFile
    {
        $imagem = (string) UploadedFile::fake()->image('a.png', 60, 60)->get();

        return UploadedFile::fake()->createWithContent('a.png', substr($imagem, 0, 45));
    }
}
