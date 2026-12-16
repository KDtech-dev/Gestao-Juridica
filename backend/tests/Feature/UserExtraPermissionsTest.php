<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserExtraPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $funcionario;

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

        $this->funcionario = User::factory()->create();
        $this->funcionario->syncRoles(['funcionario']);
    }

    public function test_permissions_already_granted_by_role_are_not_stored_as_extras(): void
    {
        $response = $this->putJson("/api/access-control/users/{$this->funcionario->id}/permissions", [
            'permissions' => ['casos.visualizar', 'djen.sincronizar'],
        ])->assertOk();

        $this->assertSame(['djen.sincronizar'], collect($response->json('data.permissions'))->pluck('name')->all());
        $this->assertSame(['djen.sincronizar'], $this->funcionario->fresh()->getDirectPermissions()->pluck('name')->all());
        $this->assertTrue($this->funcionario->fresh()->can('casos.visualizar'));
    }

    public function test_existing_duplicate_is_removed_on_next_sync(): void
    {
        $this->funcionario->givePermissionTo('casos.visualizar');

        $this->putJson("/api/access-control/users/{$this->funcionario->id}/permissions", [
            'permissions' => ['casos.visualizar'],
        ])->assertOk()->assertJsonPath('data.permissions', []);

        $this->assertCount(0, $this->funcionario->fresh()->getDirectPermissions());
    }

    public function test_extras_follow_the_role_after_a_role_change(): void
    {
        $this->funcionario->syncRoles(['advogado']);

        $this->putJson("/api/access-control/users/{$this->funcionario->id}/permissions", [
            'permissions' => ['djen.sincronizar', 'usuarios.visualizar'],
        ])->assertOk();

        $this->assertSame(['usuarios.visualizar'], $this->funcionario->fresh()->getDirectPermissions()->pluck('name')->all());
    }
}
