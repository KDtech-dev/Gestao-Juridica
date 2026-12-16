<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompromissoResponsaveisTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $advogado;

    private User $funcionario;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Ana Admin']);
        $this->admin->syncRoles(['admin']);
        $this->advogado = User::factory()->create(['name' => 'Bruno Advogado']);
        $this->advogado->syncRoles(['advogado']);
        $this->funcionario = User::factory()->create(['name' => 'Carla Funcionária']);
        $this->funcionario->syncRoles(['funcionario']);
    }

    public static function papeis(): array
    {
        return [
            'admin' => ['admin'],
            'advogado' => ['advogado'],
            'funcionario' => ['funcionario'],
        ];
    }

    #[DataProvider('papeis')]
    public function test_role_lists_every_user_including_itself_with_id_and_name_only(string $papel): void
    {
        $usuario = $this->{$papel};

        $response = $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/compromissos/responsaveis')
            ->assertOk();

        $data = $response->json('data');

        $this->assertSame(
            ['Ana Admin', 'Bruno Advogado', 'Carla Funcionária'],
            array_column($data, 'name'),
        );
        $this->assertContains($usuario->id, array_column($data, 'id'));

        foreach ($data as $item) {
            $this->assertSame(['id', 'name'], array_keys($item));
        }
    }

    public function test_user_without_create_or_edit_permission_is_forbidden(): void
    {
        $semPermissao = User::factory()->create();
        $semPermissao->syncRoles([]);

        $this->actingAs($semPermissao, 'sanctum')
            ->getJson('/api/compromissos/responsaveis')
            ->assertForbidden();
    }

    public function test_guest_is_unauthorized(): void
    {
        $this->getJson('/api/compromissos/responsaveis')->assertUnauthorized();
    }
}
