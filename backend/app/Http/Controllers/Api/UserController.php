<?php

namespace App\Http\Controllers\Api;

use App\Enums\PermissionEnum;
use App\Exceptions\InvalidCurrentPasswordException;
use App\Exceptions\LastAdminException;
use App\Exceptions\SelfDeactivationException;
use App\Exceptions\SelfDeletionException;
use App\Exceptions\SelfRoleChangeException;
use App\Exceptions\UserDeactivatedException;
use App\Exceptions\UserHasDataException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ResetUserPasswordRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateFotoPerfilRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserEmailToken;
use App\Services\ProfileColorService;
use App\Services\UserEmailVerificationService;
use App\Services\UserService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected UserService $userService,
        protected UserEmailVerificationService $emailVerification,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'role' => ['sometimes', 'nullable', 'in:admin,advogado,funcionario'],
            'desativados' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $users = $this->userService->listar(
            porPagina: (int) ($filters['per_page'] ?? 15),
            excluirUsuarioId: Auth::id(),
            filters: $filters,
        );

        return UserResource::collection($users);
    }

    public function availableColors(Request $request, ProfileColorService $colors): JsonResponse
    {
        return response()->json([
            'data' => $colors->choices($request->query('exclude_user_id')),
        ]);
    }

    public function show(User $user): UserResource
    {
        $user = $this->userService->buscar($user);

        return new UserResource($user);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->ensureCanManagePermissions($request);
        $user = $this->userService->criar($request->validated());
        $meta = $request->validated('modo_senha') === 'definir'
            ? ['confirmacao_enviada' => $this->emailVerification->enviarConfirmacaoSemFalhar($user)]
            : ['convite_enviado' => $this->emailVerification->enviarConviteSemFalhar($user)];

        return (new UserResource($user))
            ->additional(['meta' => $meta])
            ->response()
            ->setStatusCode(201);
    }

    public function reenviarConvite(User $user): JsonResponse
    {
        $tipo = $this->emailVerification->reenviar($user);

        return response()->json([
            'success' => true,
            'message' => match ($tipo) {
                UserEmailToken::CONVITE => 'internal.users.invite.resent',
                UserEmailToken::CONFIRMACAO => 'internal.users.invite.confirmationResent',
                default => 'internal.users.invite.emailChangeResent',
            },
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource|JsonResponse
    {
        $this->ensureCanManagePermissions($request);

        try {
            $user = $this->userService->atualizar($user, $request->validated());
        } catch (SelfRoleChangeException) {
            return response()->json([
                'error_code' => 'self_role_change',
                'message' => 'internal.users.errors.selfRoleChange',
            ], 403);
        }

        return new UserResource($user);
    }

    private function ensureCanManagePermissions(Request $request): void
    {
        abort_if(
            $request->has('permissions') && ! $request->user()?->can(PermissionEnum::PermissoesGerenciar->value),
            403,
            'Você não tem permissão para gerenciar acessos.',
        );
    }

    public function atualizarFoto(UpdateFotoPerfilRequest $request, User $user): UserResource
    {
        $user = $this->userService->atualizarFotoPerfil($user, $request->file('foto_perfil'));

        return new UserResource($user);
    }

    public function removerFoto(User $user): UserResource
    {
        $user = $this->userService->removerFotoPerfil($user);

        return new UserResource($user);
    }

    public function destroy(User $user)
    {
        try {
            $this->userService->deletar($user);

            return response()->json([
                'message' => 'Usuário removido com sucesso.',
            ]);
        } catch (SelfDeletionException) {
            return response()->json([
                'error_code' => 'self_deletion',
                'message' => 'internal.users.errors.selfDeletion',
            ], 403);
        } catch (LastAdminException) {
            return response()->json([
                'error_code' => 'last_admin',
            ], 422);
        } catch (UserHasDataException $e) {
            return response()->json([
                'error_code' => 'user_has_data',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function desativar(User $user): JsonResponse
    {
        try {
            $user = $this->userService->desativar($user);
        } catch (SelfDeactivationException $e) {
            return response()->json([
                'error_code' => 'self_deactivation',
                'message' => $e->getMessage(),
            ], 422);
        }

        return (new UserResource($user))
            ->additional(['message' => 'internal.users.deactivation.toast.deactivated'])
            ->response();
    }

    public function reativar(User $user): JsonResponse
    {
        return (new UserResource($this->userService->reativar($user)))
            ->additional(['message' => 'internal.users.deactivation.toast.reactivated'])
            ->response();
    }

    public function responsabilidades(User $user): JsonResponse
    {
        return response()->json([
            'data' => $this->userService->responsabilidades($user),
        ]);
    }

    public function resetPassword(ResetUserPasswordRequest $request, User $user): JsonResponse
    {
        try {
            $confirmacaoEnviada = $this->userService->resetarSenhaComoAdmin(
                Auth::user(),
                $user,
                $request->validated('admin_password'),
                $request->validated('new_password'),
            );

            return response()->json([
                'message' => match ($confirmacaoEnviada) {
                    null => 'internal.users.resetPasswordModal.toast.success',
                    true => 'internal.users.resetPasswordModal.toast.successConfirmationSent',
                    false => 'internal.users.resetPasswordModal.toast.successConfirmationFailed',
                },
                'data' => null,
                'meta' => ['confirmacao_enviada' => $confirmacaoEnviada],
            ]);
        } catch (InvalidCurrentPasswordException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } catch (UserDeactivatedException $e) {
            return response()->json([
                'error_code' => 'user_deactivated',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
