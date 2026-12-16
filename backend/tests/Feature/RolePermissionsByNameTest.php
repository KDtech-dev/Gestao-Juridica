<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionsByNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);
        $this->actingAs($admin, 'sanctum');
    }

    public function test_role_permissions_can_be_read_by_name_or_id(): void
    {
        $esperadas = Role::findByName('advogado', 'api')->permissions->pluck('name')->sort()->values()->all();

        $porNome = $this->getJson('/api/access-control/roles/advogado/permissions')->assertOk();
        $porId = $this->getJson('/api/access-control/roles/'.Role::findByName('advogado', 'api')->id.'/permissions')->assertOk();

        $this->assertSame($esperadas, collect($porNome->json('data.permissions'))->pluck('name')->sort()->values()->all());
        $this->assertSame($porNome->json('data.permissions'), $porId->json('data.permissions'));
    }

    public function test_unknown_role_returns_not_found(): void
    {
        $this->getJson('/api/access-control/roles/inexistente/permissions')->assertNotFound();
    }

    public function test_user_without_permission_management_is_forbidden(): void
    {
        $funcionario = User::factory()->create();
        $funcionario->syncRoles(['funcionario']);

        $this->actingAs($funcionario, 'sanctum')
            ->getJson('/api/access-control/roles/advogado/permissions')
            ->assertForbidden();
    }
}
