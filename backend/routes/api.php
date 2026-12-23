<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\Api\AccessControlController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AdvogadoPublicoController;
use App\Http\Controllers\Api\AnexoController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CasoController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\CompromissoController;
use App\Http\Controllers\Api\ComunicacaoDjenController;
use App\Http\Controllers\Api\NotificacaoController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PublicacaoController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserInviteController;
use App\Http\Controllers\Api\WhatsAppController;
use App\Http\Controllers\Auth\PasswordResetController;
use Illuminate\Support\Facades\Route;

Route::post('/internal/whatsapp/delivery', [WhatsAppController::class, 'deliveryUpdate'])
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:retorno-whatsapp');

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:auth-forgot-password');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:auth-reset-password');
    Route::post('definir-senha', [UserInviteController::class, 'definirSenha'])->middleware('throttle:auth-reset-password');
    Route::post('confirmar-email', [UserInviteController::class, 'confirmarEmail'])->middleware('throttle:auth-reset-password');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });
});

Route::get('categorias', [CategoriaController::class, 'index']);
Route::get('/advogados', [AdvogadoPublicoController::class, 'index']);

Route::prefix('posts')->group(function () {
    Route::get('/', [PostController::class, 'index']);
    Route::get('/{post}', [PostController::class, 'show']);
    Route::get('/{post}/anexos/{anexo}', [PostController::class, 'anexo'])->name('api.posts.anexos.show');
    Route::get('/{post}/anexos/{anexo}/download', [PostController::class, 'anexoDownload'])->name('api.posts.anexos.download');
});

Route::middleware('auth:sanctum')->group(function () {

    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->middleware('role:admin');

    Route::prefix('admin/whatsapp')->middleware('role:admin')->group(function () {
        Route::get('/settings', [WhatsAppController::class, 'settings']);
        Route::put('/settings', [WhatsAppController::class, 'updateSettings']);
        Route::get('/messages', [WhatsAppController::class, 'messageStatuses']);
        Route::post('/messages/{notificacao}/retry', [WhatsAppController::class, 'retryMessage']);
        Route::get('/status', [WhatsAppController::class, 'status']);
        Route::get('/qr', [WhatsAppController::class, 'qr']);
        Route::post('/test-message', [WhatsAppController::class, 'enviarTeste']);
        Route::post('/disconnect', [WhatsAppController::class, 'disconnect']);
    });

    Route::prefix('access-control')
        ->middleware('permission.manage')
        ->group(function () {
            Route::get('/permissions', [AccessControlController::class, 'permissions']);
            Route::get('/roles', [AccessControlController::class, 'roles']);
            Route::get('/roles/{role}/permissions', [AccessControlController::class, 'rolePermissions']);
            Route::put('/roles/{role}/permissions', [AccessControlController::class, 'syncRolePermissions']);
            Route::post('/roles/{role}/permissions', [AccessControlController::class, 'grantRolePermission']);
            Route::delete('/roles/{role}/permissions/{permission}', [AccessControlController::class, 'revokeRolePermission']);
            Route::get('/users/{user}/permissions', [AccessControlController::class, 'userPermissions']);
            Route::put('/users/{user}/permissions', [AccessControlController::class, 'syncUserPermissions']);
            Route::post('/users/{user}/permissions', [AccessControlController::class, 'grantUserPermission']);
            Route::delete('/users/{user}/permissions/{permission}', [AccessControlController::class, 'revokeUserPermission']);
        });

    Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])
        ->middleware(['role:admin', 'throttle:troca-de-senha']);

    Route::get('/anexos/{anexo}/visualizar', [AnexoController::class, 'visualizar']);
    Route::get('/anexos/{anexo}/download', [AnexoController::class, 'download']);

    Route::prefix('profile')->group(function () {
        Route::get('/available-colors', [ProfileController::class, 'availableColors']);
        Route::get('/', [ProfileController::class, 'show']);
        Route::post('/foto', [ProfileController::class, 'updatePhoto']);
        Route::put('/', [ProfileController::class, 'update']);
        Route::put('/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:troca-de-senha');
    });

    Route::prefix('clientes')->group(function () {
        Route::get('/', [ClienteController::class, 'index'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::ClientesVisualizar));
        Route::post('/', [ClienteController::class, 'store'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::ClientesCriar));
        Route::get('/{cliente}', [ClienteController::class, 'show'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::ClientesVisualizar));
        Route::put('/{cliente}', [ClienteController::class, 'update'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::ClientesEditar));
        Route::delete('/{cliente}', [ClienteController::class, 'destroy'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::ClientesExcluir));
        Route::post('/{cliente}/restaurar', [ClienteController::class, 'restaurar'])
            ->withTrashed()
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::ClientesExcluir));
    });

    Route::prefix('publicacoes')->group(function () {

        Route::get('/', [PublicacaoController::class, 'index'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesVisualizar));
        Route::post('/', [PublicacaoController::class, 'store'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesCriar));
        Route::get('/{publicacao}', [PublicacaoController::class, 'show'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesVisualizar));
        Route::put('/{publicacao}', [PublicacaoController::class, 'update'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesEditar));
        Route::delete('/{publicacao}', [PublicacaoController::class, 'destroy'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesExcluir));

        Route::prefix('{publicacao}/anexos')->group(function () {
            Route::get('/', [PublicacaoController::class, 'indexAnexos'])
                ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesVisualizar));
            Route::post('/', [PublicacaoController::class, 'storeAnexo'])
                ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesEditar));
            Route::delete('/{anexo}', [PublicacaoController::class, 'destroyAnexo'])
                ->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesEditar));
        });

        Route::post(
            '/{publicacao}/banner',
            [PublicacaoController::class, 'storeBanner']
        )->middleware(PermissionEnum::middlewareAny(PermissionEnum::PublicacoesEditar));
    });

    Route::prefix('comunicacoes-djen')->group(function () {
        Route::get('/', [ComunicacaoDjenController::class, 'index'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::DjenVisualizar));
        Route::get('{comunicacaoDjen}', [ComunicacaoDjenController::class, 'show'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::DjenVisualizar));
        Route::patch('{comunicacaoDjen}/lida', [ComunicacaoDjenController::class, 'marcarLida'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::DjenVisualizar));
        Route::post('{comunicacaoDjen}/vincular', [ComunicacaoDjenController::class, 'vincular'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::DjenVincular));
    });

    Route::get('/djen-sync-runs/resumo', [ComunicacaoDjenController::class, 'resumoSincronizacao'])
        ->middleware(PermissionEnum::middlewareAny(PermissionEnum::DjenSincronizar));

    Route::get('/djen-sync-runs/{djenSyncRun}', [ComunicacaoDjenController::class, 'syncRun'])
        ->middleware(PermissionEnum::middlewareAny(PermissionEnum::DjenVisualizar, PermissionEnum::DjenSincronizar));

    Route::prefix('advogados')->group(function () {
        Route::post('/{advogado}/sincronizar-djen', [ComunicacaoDjenController::class, 'sincronizarAdvogado'])
            ->middleware([
                PermissionEnum::middlewareAny(PermissionEnum::DjenSincronizar),
                'throttle:6,1',
            ]);
    });

    Route::prefix('compromissos')->group(function () {
        Route::get('/', [CompromissoController::class, 'index'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosVisualizar))
            ->name('compromissos.index');
        Route::post('/', [CompromissoController::class, 'store'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosCriar))
            ->name('compromissos.store');
        Route::get('/responsaveis', [CompromissoController::class, 'responsaveis'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosCriar, PermissionEnum::CompromissosEditar))
            ->name('compromissos.responsaveis');
        Route::get('/{compromisso}', [CompromissoController::class, 'show'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosVisualizar))
            ->name('compromissos.show');
        Route::get('/{compromisso}/anexo/visualizar', [CompromissoController::class, 'visualizarAnexo'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosVisualizar));
        Route::get('/{compromisso}/anexo/download', [CompromissoController::class, 'downloadAnexo'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosVisualizar));
        Route::put('/{compromisso}', [CompromissoController::class, 'update'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosEditar))
            ->name('compromissos.update');
        Route::delete('/{compromisso}', [CompromissoController::class, 'destroy'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CompromissosExcluir))
            ->name('compromissos.destroy');
    });

    Route::prefix('notificacoes')->group(function () {
        Route::get('/', [NotificacaoController::class, 'index']);
        Route::patch('/lidas', [NotificacaoController::class, 'marcarTodasComoLidas']);
        Route::patch('/{notificacao}/lida', [NotificacaoController::class, 'marcarComoLida']);
        Route::delete('/', [NotificacaoController::class, 'limpar']);
    });

    Route::prefix('users')->middleware('role:admin')->group(function () {
        Route::get('/available-colors', [UserController::class, 'availableColors']);
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('/{user}', [UserController::class, 'show']);
        Route::put('/{user}', [UserController::class, 'update']);
        Route::delete('/{user}', [UserController::class, 'destroy']);
        Route::post('/{user}/reenviar-convite', [UserController::class, 'reenviarConvite'])
            ->middleware('throttle:user-invite-resend');
        Route::post('/{user}/desativar', [UserController::class, 'desativar']);
        Route::post('/{user}/reativar', [UserController::class, 'reativar']);
        Route::get('/{user}/responsabilidades', [UserController::class, 'responsabilidades']);

        Route::post('{user}/foto', [UserController::class, 'atualizarFoto']);
        Route::delete('{user}/foto', [UserController::class, 'removerFoto']);
    });

    Route::prefix('casos')->group(function () {
        Route::get('/', [CasoController::class, 'index'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosVisualizar));
        Route::post('/', [CasoController::class, 'store'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosCriar));
        Route::get('/responsaveis', [CasoController::class, 'responsaveis'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosCriar, PermissionEnum::CasosEditar));
        Route::get('/{caso}', [CasoController::class, 'show'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosVisualizar));
        Route::put('/{caso}', [CasoController::class, 'update'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosEditar));
        Route::delete('/{caso}', [CasoController::class, 'destroy'])
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosExcluir));

        Route::post('/{caso}/restaurar', [CasoController::class, 'restaurar'])
            ->withTrashed()
            ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosExcluir));

        Route::post('/{caso}/sincronizar-djen', [ComunicacaoDjenController::class, 'sincronizarCaso'])
            ->middleware([
                PermissionEnum::middlewareAny(PermissionEnum::DjenSincronizar),
                'throttle:6,1',
            ]);

        Route::prefix('{caso}/clientes')->group(function () {
            Route::post('/', [CasoController::class, 'attachClientes'])
                ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosEditar));
            Route::put('/', [CasoController::class, 'syncClientes'])
                ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosEditar));
            Route::delete('/{cliente}', [CasoController::class, 'detachCliente'])
                ->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosEditar));
        });
        Route::get(
            '/{caso}/anexos/{anexo}',
            [CasoController::class, 'visualizarAnexo']
        )->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosVisualizar));

        Route::get(
            '/{caso}/anexos/{anexo}/download',
            [CasoController::class, 'downloadAnexo']
        )->middleware(PermissionEnum::middlewareAny(PermissionEnum::CasosVisualizar));
    });
});
