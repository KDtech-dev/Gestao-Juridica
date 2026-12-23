<?php

namespace App\Services;

use App\Exceptions\InvalidCurrentPasswordException;
use App\Exceptions\LastAdminException;
use App\Exceptions\SelfDeactivationException;
use App\Exceptions\SelfDeletionException;
use App\Exceptions\SelfRoleChangeException;
use App\Exceptions\UserDeactivatedException;
use App\Exceptions\UserHasDataException;
use App\Models\ActivityLog;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use App\Models\Endereco;
use App\Models\Funcionario;
use App\Models\Publicacao;
use App\Models\User;
use App\Support\Locales;
use App\Support\TransacaoComArquivos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\Interfaces\ImageManagerInterface;

class UserService
{
    public function __construct(
        private readonly ImageManagerInterface $imageManager,
        private readonly ActivityLogger $activityLogger,
        private readonly AccessControlService $accessControl,
        private readonly UserEmailVerificationService $emailVerification,
    ) {}

    public function criar(array $dados): User
    {
        return DB::transaction(function () use ($dados) {
            $enderecoId = null;
            if (! empty($dados['endereco'])) {
                $enderecoId = Endereco::create($dados['endereco'])->id;
            }

            $user = User::create([
                'name' => $dados['name'],
                'email' => $dados['email'],
                'cpf' => $dados['cpf'],
                'celular' => $dados['role'] === 'admin' ? ($dados['celular'] ?? null) : null,
                'password' => Hash::make(($dados['modo_senha'] ?? 'convite') === 'definir' ? $dados['password'] : Str::random(64)),
                'cor_perfil' => $dados['cor_perfil'] ?? null,
                'locale' => Locales::normalize(request()?->attributes->get('locale')) ?? Locales::DEFAULT,
            ]);

            $this->criarPerfil($user, $dados['role'], $dados, $enderecoId);

            if (! empty($dados['foto_perfil']) && $dados['foto_perfil'] instanceof UploadedFile) {
                $this->atualizarFotoPerfil($user, $dados['foto_perfil']);
            }

            $user->assignRole($dados['role']);
            $this->activityLogger->record(
                'role_changed',
                'access_control',
                $user,
                ['role'],
                details: ['role' => $dados['role']],
            );

            if (array_key_exists('permissions', $dados)) {
                $this->accessControl->syncUserPermissions($user->fresh(), $dados['permissions']);
            }

            return $this->carregarRelacoes($user->fresh());
        });
    }

    private function criarPerfil(User $user, string $role, array $dados, ?string $enderecoId): void
    {
        if ($role === 'funcionario') {
            Funcionario::create([
                'user_id' => $user->id,
                'data_nascimento' => $dados['funcionario']['data_nascimento'] ?? null,
                'sexo' => $dados['funcionario']['sexo'] ?? null,
                'celular' => $dados['funcionario']['celular'] ?? null,
                'resumo_pessoal' => $dados['funcionario']['resumo_pessoal'] ?? null,
                'foto_perfil' => $dados['funcionario']['foto_perfil'] ?? null,
                'endereco_id' => $enderecoId,
            ]);

            return;
        }

        if ($role === 'advogado') {
            $advogado = Advogado::create([
                'user_id' => $user->id,
                'data_nascimento' => $dados['advogado']['data_nascimento'] ?? null,
                'sexo' => $dados['advogado']['sexo'] ?? null,
                'celular' => $dados['advogado']['celular'] ?? null,
                'resumo_pessoal' => $dados['advogado']['resumo_pessoal'] ?? null,
                'foto_perfil' => $dados['advogado']['foto_perfil'] ?? null,
                'oab_numero' => $dados['advogado']['oab_numero'],
                'oab_uf' => $dados['advogado']['oab_uf'],
                'endereco_id' => $enderecoId,
            ]);

            if (! empty($dados['advogado']['categorias'])) {
                $advogado->categorias()->sync($dados['advogado']['categorias']);
            }
        }
    }

    public function atualizar(User $user, array $dados): User
    {
        return DB::transaction(function () use ($user, $dados) {
            if (
                $user->id === Auth::id()
                && isset($dados['role'])
                && ! $user->hasRole($dados['role'])
            ) {
                throw new SelfRoleChangeException;
            }

            $novoEmail = $dados['email'] ?? null;
            $dadosUser = array_filter([
                'name' => $dados['name'] ?? null,
                'cpf' => $dados['cpf'] ?? null,
                'cor_perfil' => $dados['cor_perfil'] ?? null,
            ]);

            if (array_key_exists('celular', $dados)) {
                $dadosUser['celular'] = $dados['celular'] ?: null;
            }

            if (! empty($dadosUser)) {
                $user->update($dadosUser);
            }
            if (! empty($dados['foto_perfil']) && $dados['foto_perfil'] instanceof UploadedFile) {
                $this->atualizarFotoPerfil($user, $dados['foto_perfil']);
            }

            $roleAlvo = $dados['role'] ?? $user->getRoleNames()->first();
            $this->atualizarPerfil($user, $roleAlvo, $dados);

            if (isset($dados['role']) && ! $user->hasRole($dados['role'])) {
                $user->syncRoles([$dados['role']]);
                $this->activityLogger->record(
                    'role_changed',
                    'access_control',
                    $user,
                    ['role'],
                    details: ['role' => $dados['role']],
                );
            }

            if (array_key_exists('endereco', $dados)) {
                $this->sincronizarEndereco($user->fresh(), $dados['endereco']);
            }

            if (array_key_exists('permissions', $dados)) {
                $this->accessControl->syncUserPermissions($user->fresh(), $dados['permissions']);
            }

            if ($novoEmail !== null) {
                $this->emailVerification->alterarEmail($user, $novoEmail);
            }

            return $this->carregarRelacoes($user->fresh());
        });
    }

    private function atualizarPerfil(User $user, string $role, array $dados): void
    {
        match ($role) {
            'funcionario' => $this->atualizarFuncionario($user, $dados['funcionario'] ?? []),
            'advogado' => $this->atualizarAdvogado($user, $dados['advogado'] ?? []),
            default => null,
        };
    }

    public function atualizarFotoPerfil(User $user, UploadedFile $foto): User
    {
        return TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos) use ($user, $foto) {
            $caminho = "usuarios/{$user->id}/profile/".hash_file('sha1', $foto->getRealPath()).'.jpg';
            $imagem = $this->imageManager
                ->decode($foto)
                ->scale(width: 500, height: 500)
                ->encodeUsingFormat(Format::JPEG, quality: 85);

            if ($user->foto_perfil !== $caminho) {
                $arquivos->apagar($user->foto_perfil, 'public');
            }

            $arquivos->gravar('public', $caminho, (string) $imagem);
            $user->update(['foto_perfil' => $caminho]);

            return $user->fresh();
        });
    }

    public function removerFotoPerfil(User $user): User
    {
        return TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos) use ($user) {
            $arquivos->apagar($user->foto_perfil, 'public');
            $user->update(['foto_perfil' => null]);

            return $user->fresh();
        });
    }

    private function atualizarFuncionario(User $user, array $dados): void
    {
        if (empty($dados)) {
            return;
        }

        $campos = Arr::only($dados, ['data_nascimento', 'sexo', 'celular', 'resumo_pessoal', 'foto_perfil']);

        $user->funcionario()->updateOrCreate(
            ['user_id' => $user->id],
            $campos
        );
    }

    private function atualizarAdvogado(User $user, array $dados): void
    {
        if (empty($dados)) {
            return;
        }

        $campos = Arr::only($dados, ['data_nascimento', 'sexo', 'celular', 'resumo_pessoal', 'foto_perfil', 'oab_numero', 'oab_uf']);

        $advogado = $user->advogado()->updateOrCreate(
            ['user_id' => $user->id],
            $campos
        );

        if (array_key_exists('categorias', $dados)) {
            $advogado->categorias()->sync($dados['categorias'] ?? []);
        }
    }

    private function sincronizarEndereco(User $user, ?array $dadosEndereco): void
    {
        if (is_null($dadosEndereco)) {
            $this->desvincularEndereco($user);

            return;
        }

        $perfil = $user->perfilAtual();

        if ($perfil === null) {
            return;
        }

        if ($perfil->endereco_id) {
            $perfil->endereco()->update($dadosEndereco);
        } else {
            $endereco = Endereco::create($dadosEndereco);
            $perfil->update(['endereco_id' => $endereco->id]);
        }
    }

    private function desvincularEndereco(User $user): void
    {
        $perfil = $user->perfilAtual();

        if ($perfil?->endereco_id) {
            $enderecoId = $perfil->endereco_id;
            $perfil->update(['endereco_id' => null]);
            Endereco::destroy($enderecoId);
        }
    }

    public function listar(
        int $porPagina = 15,
        int|string|null $excluirUsuarioId = null,
        array $filters = [],
    ) {
        $search = trim((string) ($filters['search'] ?? ''));
        $cpfSearch = preg_replace('/\D/', '', $search);

        return User::query()
            ->when($excluirUsuarioId, fn ($query) => $query->whereKeyNot($excluirUsuarioId))
            ->when(empty($filters['desativados']), fn ($query) => $query->ativos())
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search, $cpfSearch) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");

                if ($cpfSearch !== '') {
                    $query->orWhere('cpf', 'like', "%{$cpfSearch}%");
                }
            }))
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', $role))
            )
            ->with([
                'funcionario.endereco',
                'advogado.endereco',
                'advogado.categorias',
                'roles.permissions',
                'permissions',
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($porPagina);
    }

    public function buscar(User $user): User
    {
        $role = $user->getRoleNames()->first();

        return $this->carregarRelacoes($user);
    }

    private function carregarRelacoes(User $user): User
    {
        return $user->load([
            'roles.permissions',
            'funcionario.endereco',
            'advogado.endereco',
            'advogado.categorias',
            'permissions',
        ]);
    }

    public function deletar(User $user): void
    {
        if ($user->id === Auth::id()) {
            throw new SelfDeletionException;
        }

        if ($user->hasRole('admin')) {
            $totalAdmins = User::role('admin')->count();

            if ($totalAdmins <= 1) {
                throw new LastAdminException;
            }
        }

        if ($this->possuiDadosVinculados($user)) {
            throw new UserHasDataException;
        }

        DB::transaction(function () use ($user) {
            $enderecos = array_filter([$user->funcionario?->endereco_id, $user->advogado?->endereco_id]);

            $user->delete();
            Endereco::destroy($enderecos);
        });
    }

    public function desativar(User $user): User
    {
        if ($user->id === Auth::id()) {
            throw new SelfDeactivationException;
        }

        if ($user->estaDesativado()) {
            return $this->carregarRelacoes($user);
        }

        return DB::transaction(function () use ($user) {
            $user->forceFill(['desativado_em' => now()])->save();
            $user->tokens()->delete();
            $this->emailVerification->invalidarLinks($user);
            $this->activityLogger->record('user_deactivated', 'users', $user);

            return $this->carregarRelacoes($user->fresh());
        });
    }

    public function reativar(User $user): User
    {
        if (! $user->estaDesativado()) {
            return $this->carregarRelacoes($user);
        }

        $user->forceFill(['desativado_em' => null])->save();
        $this->activityLogger->record('user_reactivated', 'users', $user);
        app(NotificacaoService::class)->sincronizarLembretesCompromissos($user);

        return $this->carregarRelacoes($user->fresh());
    }

    public function opcoesDeResponsavel(?string $incluir = null): Collection
    {
        return User::query()
            ->where(fn ($query) => $query
                ->whereNull('desativado_em')
                ->when($incluir, fn ($query) => $query->orWhere('id', $incluir)))
            ->orderBy('name')
            ->get(['id', 'name', 'desativado_em'])
            ->map(fn (User $user) => $user->estaDesativado()
                ? ['id' => $user->id, 'name' => $user->name, 'desativado' => true]
                : ['id' => $user->id, 'name' => $user->name])
            ->values()
            ->toBase();
    }

    public function responsabilidades(User $user): array
    {
        return [
            'compromissos_futuros' => $user->compromissos()
                ->where('status', 'PENDENTE')
                ->whereDate('data', '>=', today()->toDateString())
                ->count(),
            'casos_abertos' => Caso::query()
                ->where('advogado_id', $user->id)
                ->whereIn('status', Caso::STATUS_EM_ABERTO)
                ->count(),
        ];
    }

    private function possuiDadosVinculados(User $user): bool
    {
        return $user->compromissos()->exists()
            || Publicacao::query()->where('user_id', $user->id)->exists()
            || Caso::withTrashed()->where('advogado_id', $user->id)->exists()
            || ActivityLog::query()->where('actor_id', $user->id)->exists()
            || DjenSyncRun::query()->where('initiated_by', $user->id)->exists();
    }

    public function resetarSenhaComoAdmin(User $admin, User $alvo, string $senhaAdmin, string $novaSenha): ?bool
    {
        if ($alvo->estaDesativado()) {
            throw new UserDeactivatedException;
        }

        if (! Hash::check($senhaAdmin, $admin->password)) {
            throw new InvalidCurrentPasswordException('internal.users.resetPasswordModal.errors.adminPassword');
        }

        $alvo->update([
            'password' => Hash::make($novaSenha),
        ]);
        $alvo->tokens()->delete();
        $this->activityLogger->record('password_reset_by_admin', 'users', $alvo, actor: $admin);

        if ($alvo->hasVerifiedEmail()) {
            return null;
        }

        return $this->emailVerification->enviarConfirmacaoSemFalhar($alvo);
    }
}
