<?php

namespace App\Services;

use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class AccessControlService
{
    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function permissionCatalog(): array
    {
        return array_map(
            static fn (PermissionEnum $permission): array => $permission->toArray(),
            PermissionEnum::cases(),
        );
    }

    public function roles(): array
    {
        return Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions
                    ->map(fn ($permission) => PermissionEnum::tryFrom($permission->name)?->toArray())
                    ->filter()
                    ->values(),
            ])
            ->all();
    }

    public function rolePermissions(Role $role): array
    {
        return $role->getAllPermissions()
            ->map(fn ($permission) => PermissionEnum::tryFrom($permission->name)?->toArray())
            ->filter()
            ->values()
            ->all();
    }

    public function syncRolePermissions(Role $role, array $permissionNames): array
    {
        $this->impedirEscaladaNoPapel($role, $this->diferencas($role->permissions->pluck('name')->all(), $permissionNames), 'permissions');

        $todas = array_map(static fn (PermissionEnum $permission): string => $permission->value, PermissionEnum::cases());

        if (array_diff($todas, $permissionNames) !== []) {
            $this->recusarRemocaoNoAdmin($role, 'permissions');
        }

        $role->syncPermissions($permissionNames);
        $this->permissionRegistrar->forgetCachedPermissions();
        $this->activityLogger->record(
            'permissions_updated',
            'access_control',
            $role,
            ['permissions'],
            details: ['permissions' => $permissionNames],
        );

        return $this->rolePermissions($role->fresh());
    }

    public function grantRolePermission(Role $role, PermissionEnum $permission): array
    {
        $this->impedirEscaladaNoPapel($role, [$permission->value], 'permission');

        $role->givePermissionTo($permission->value);
        $this->permissionRegistrar->forgetCachedPermissions();
        $this->activityLogger->record(
            'permission_granted',
            'access_control',
            $role,
            ['permissions'],
            details: ['permission' => $permission->value],
        );

        return $this->rolePermissions($role->fresh());
    }

    public function revokeRolePermission(Role $role, PermissionEnum $permission): array
    {
        $this->recusarRemocaoNoAdmin($role, 'permission');
        $this->impedirEscaladaNoPapel($role, [$permission->value], 'permission');

        $role->revokePermissionTo($permission->value);
        $this->permissionRegistrar->forgetCachedPermissions();
        $this->activityLogger->record(
            'permission_revoked',
            'access_control',
            $role,
            ['permissions'],
            details: ['permission' => $permission->value],
        );

        return $this->rolePermissions($role->fresh());
    }

    private function recusarRemocaoNoAdmin(Role $role, string $campo): void
    {
        if ($role->name === RoleEnum::ADMIN->value) {
            throw ValidationException::withMessages([
                $campo => 'validation.permissions.adminLocked',
            ]);
        }
    }

    private function diferencas(array $atuais, array $novas): array
    {
        return array_values(array_merge(array_diff($novas, $atuais), array_diff($atuais, $novas)));
    }

    private function impedirEscaladaNoPapel(Role $role, array $alteradas, string $campo): void
    {
        $autor = Auth::user();

        $this->impedirEscalada($autor instanceof User && $autor->hasRole($role), $alteradas, $campo);
    }

    private function impedirEscaladaNoUsuario(User $alvo, array $alteradas, string $campo): void
    {
        $this->impedirEscalada($alvo->is(Auth::user()), $alteradas, $campo);
    }

    private function impedirEscalada(bool $proprias, array $alteradas, string $campo): void
    {
        $autor = Auth::user();

        if ($alteradas === [] || ! $autor instanceof User || $autor->hasRole(RoleEnum::ADMIN->value)) {
            return;
        }

        if ($proprias) {
            throw ValidationException::withMessages([$campo => 'validation.permissions.self']);
        }

        if (array_diff($alteradas, $autor->getAllPermissions()->pluck('name')->all()) !== []) {
            throw ValidationException::withMessages([$campo => 'validation.permissions.beyondOwn']);
        }
    }

    private function recusarForaDosExtras(PermissionEnum $permission, string $campo): void
    {
        if (! $permission->podeSerExtra()) {
            throw ValidationException::withMessages([
                $campo => 'validation.permissions.notExtra',
            ]);
        }
    }

    public function userPermissions(User $user): array
    {
        return $user->getDirectPermissions()
            ->map(fn ($permission) => PermissionEnum::tryFrom($permission->name)?->toArray())
            ->filter()
            ->values()
            ->all();
    }

    public function syncUserPermissions(User $user, array $permissionNames): array
    {
        $viaRoles = $user->getPermissionsViaRoles()->pluck('name')->all();
        $permissionNames = array_values(array_diff($permissionNames, $viaRoles));

        foreach ($permissionNames as $permissionName) {
            $this->recusarForaDosExtras(PermissionEnum::from($permissionName), 'permissions');
        }

        $this->impedirEscaladaNoUsuario($user, $this->diferencas($user->getDirectPermissions()->pluck('name')->all(), $permissionNames), 'permissions');

        DB::transaction(function () use ($user, $permissionNames): void {
            $user->syncPermissions($permissionNames);
            $this->permissionRegistrar->forgetCachedPermissions();
        });
        $this->activityLogger->record(
            'permissions_updated',
            'access_control',
            $user,
            ['permissions'],
            details: ['permissions' => $permissionNames],
        );

        return $this->userPermissions($user->fresh());
    }

    public function grantUserPermission(User $user, PermissionEnum $permission): array
    {
        if ($user->getPermissionsViaRoles()->contains('name', $permission->value)) {
            return $this->userPermissions($user);
        }

        $this->recusarForaDosExtras($permission, 'permission');
        $this->impedirEscaladaNoUsuario($user, [$permission->value], 'permission');

        $user->givePermissionTo($permission->value);
        $this->permissionRegistrar->forgetCachedPermissions();
        $this->activityLogger->record(
            'permission_granted',
            'access_control',
            $user,
            ['permissions'],
            details: ['permission' => $permission->value],
        );

        return $this->userPermissions($user->fresh());
    }

    public function revokeUserPermission(User $user, PermissionEnum $permission): array
    {
        $this->impedirEscaladaNoUsuario($user, [$permission->value], 'permission');

        $user->revokePermissionTo($permission->value);
        $this->permissionRegistrar->forgetCachedPermissions();
        $this->activityLogger->record(
            'permission_revoked',
            'access_control',
            $user,
            ['permissions'],
            details: ['permission' => $permission->value],
        );

        return $this->userPermissions($user->fresh());
    }
}
