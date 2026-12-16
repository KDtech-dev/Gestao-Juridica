<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\AccessControlService;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class UserSaveWithPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $this->admin->syncRoles(['admin']);
        $this->actingAs($this->admin, 'sanctum');
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Pessoa Nova',
            'email' => 'pessoa.nova@example.test',
            'cpf' => '52998224725',
            'password' => 'senha1234',
            'password_confirmation' => 'senha1234',
            'role' => 'funcionario',
            'cor_perfil' => ProfileColors::OPTIONS[1],
        ], $extra);
    }

    public function test_create_stores_extra_permissions_in_the_same_request(): void
    {
        $id = $this->postJson('/api/users', $this->payload([
            'permissions' => ['djen.sincronizar', 'casos.visualizar'],
        ]))->assertCreated()->json('data.id');

        $user = User::findOrFail($id);
        $this->assertSame(['djen.sincronizar'], $user->getDirectPermissions()->pluck('name')->all());
    }

    public function test_admin_created_with_empty_permissions_succeeds(): void
    {
        $this->postJson('/api/users', $this->payload(['role' => 'admin', 'permissions' => []]))
            ->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'pessoa.nova@example.test']);
    }

    public function test_nothing_is_created_when_saving_permissions_fails(): void
    {
        $this->withoutExceptionHandling();
        $this->mock(AccessControlService::class, function ($mock): void {
            $mock->shouldReceive('syncUserPermissions')->andThrow(new RuntimeException('falha simulada'));
        });

        try {
            $this->postJson('/api/users', $this->payload(['permissions' => ['djen.sincronizar']]));
            $this->fail('A falha simulada deveria interromper a criação.');
        } catch (RuntimeException $exception) {
            $this->assertSame('falha simulada', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'pessoa.nova@example.test']);
        $this->assertDatabaseCount('funcionarios', 0);
        $this->assertSame(1, User::query()->count());
    }

    public function test_update_stores_extra_permissions_atomically(): void
    {
        $user = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[2]]);
        $user->syncRoles(['funcionario']);

        $this->putJson("/api/users/{$user->id}", ['name' => 'Nome Novo', 'permissions' => ['usuarios.visualizar']])
            ->assertOk();

        $this->assertSame('Nome Novo', $user->fresh()->name);
        $this->assertSame(['usuarios.visualizar'], $user->fresh()->getDirectPermissions()->pluck('name')->all());
    }

    public function test_sending_permissions_requires_permission_management(): void
    {
        Role::findByName('admin', 'api')->revokePermissionTo('permissoes.gerenciar');

        $this->postJson('/api/users', $this->payload(['permissions' => []]))->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'pessoa.nova@example.test']);
    }

    public function test_sync_endpoint_accepts_an_empty_list_to_clear_extras(): void
    {
        $user = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[3]]);
        $user->syncRoles(['funcionario']);
        $user->givePermissionTo('djen.sincronizar');

        $this->putJson("/api/access-control/users/{$user->id}/permissions", ['permissions' => []])
            ->assertOk()
            ->assertJsonPath('data.permissions', []);

        $this->putJson("/api/access-control/users/{$user->id}/permissions", [])
            ->assertUnprocessable();
    }
}
