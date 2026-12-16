<?php

namespace App\Services;

use App\Exceptions\InvalidCurrentPasswordException;
use Illuminate\Support\Facades\Auth;
use App\Exceptions\LastAdminException;
use App\Exceptions\SelfDeletionException;
use App\Exceptions\SelfRoleChangeException;
use App\Models\User;
use App\Models\Funcionario;
use App\Models\Advogado;
use App\Models\Endereco;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Support\Locales;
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
            if (!empty($dados['endereco'])) {
                $enderecoId = Endereco::create($dados['endereco'])->id;
            }

            $user = User::create([
                'name'     => $dados['name'],
                'email'    => $dados['email'],
                'cpf'      => $dados['cpf'],
                'password' => Hash::make(($dados['modo_senha'] ?? 'convite') === 'definir' ? $dados['password'] : Str::random(64)),
                'cor_perfil' => $dados['cor_perfil'] ?? null,
                'locale'   => Locales::normalize(request()?->attributes->get('locale')) ?? Locales::DEFAULT,
            ]);

            $this->criarPerfil($user, $dados['role'], $dados, $enderecoId);

            if (!empty($dados['foto_perfil']) && $dados['foto_perfil'] instanceof UploadedFile) {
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
                'user_id'         => $user->id,
                'data_nascimento' => $dados['funcionario']['data_nascimento'] ?? null,
                'sexo'            => $dados['funcionario']['sexo'] ?? null,
                'celular'         => $dados['funcionario']['celular'] ?? null,
                'resumo_pessoal'  => $dados['funcionario']['resumo_pessoal'] ?? null,
                'foto_perfil'     => $dados['funcionario']['foto_perfil'] ?? null,
                'endereco_id'     => $enderecoId,
            ]);
            return;
        }

        if ($role === 'advogado') {
            $advogado = Advogado::create([
                'user_id'        => $user->id,
                'sexo'           => $dados['advogado']['sexo'] ?? null,
                'celular'        => $dados['advogado']['celular'] ?? null,
                'resumo_pessoal' => $dados['advogado']['resumo_pessoal'] ?? null,
                'foto_perfil'    => $dados['advogado']['foto_perfil'] ?? null,
                'oab_numero'     => $dados['advogado']['oab_numero'],
                'oab_uf'         => $dados['advogado']['oab_uf'],
                'endereco_id'    => $enderecoId,
            ]);

            if (!empty($dados['advogado']['categorias'])) {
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
                && !$user->hasRole($dados['role'])
            ) {
                throw new SelfRoleChangeException();
            }

            $novoEmail = $dados['email'] ?? null;
            $dadosUser = array_filter([
                'name'  => $dados['name'] ?? null,
                'cpf'   => $dados['cpf'] ?? null,
                'cor_perfil' => $dados['cor_perfil'] ?? null,
            ]);

            if (!empty($dados['password'])) {
                $dadosUser['password'] = Hash::make($dados['password']);
            }

            if (!empty($dadosUser)) {
                $user->update($dadosUser);
            }
            if (!empty($dados['foto_perfil']) && $dados['foto_perfil'] instanceof UploadedFile) {
                $this->atualizarFotoPerfil($user, $dados['foto_perfil']);
            }

            if (array_key_exists('endereco', $dados)) {
                $this->sincronizarEndereco($user, $dados['endereco']);
            }

            $roleAlvo = $dados['role'] ?? $user->getRoleNames()->first();
            $this->atualizarPerfil($user, $roleAlvo, $dados);

            if (isset($dados['role']) && !$user->hasRole($dados['role'])) {
                $user->syncRoles([$dados['role']]);
                $this->activityLogger->record(
                    'role_changed',
                    'access_control',
                    $user,
                    ['role'],
                    details: ['role' => $dados['role']],
                );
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
            'advogado'    => $this->atualizarAdvogado($user, $dados['advogado'] ?? []),
            default       => null,
        };
    }
    public function atualizarFotoPerfil(User $user, UploadedFile $foto): User
    {
        if ($user->foto_perfil) {
            Storage::disk('public')->delete($user->foto_perfil);
        }

        $hash = hash_file('sha1', $foto->getRealPath());
        $diretorio = "usuarios/{$user->id}/profile";
        $caminhoRelativo = "{$diretorio}/{$hash}.jpg";

        $imagem = $this->imageManager
            ->decode($foto)
            ->scale(width: 500, height: 500);

        $encoded = $imagem->encodeUsingFormat(Format::JPEG, quality: 85);

        Storage::disk('public')->put($caminhoRelativo, (string) $encoded);
        $user->update(['foto_perfil' => $caminhoRelativo]);

        return $user->fresh();
    }

    public function removerFotoPerfil(User $user): User
    {
        if ($user->foto_perfil) {
            Storage::disk('public')->delete($user->foto_perfil);
            $user->update(['foto_perfil' => null]);
        }

        return $user->fresh();
    }


    private function atualizarFuncionario(User $user, array $dados): void
    {
        if (empty($dados)) {
            return;
        }

        $campos = array_filter([
            'data_nascimento' => $dados['data_nascimento'] ?? null,
            'sexo'            => $dados['sexo'] ?? null,
            'celular'         => $dados['celular'] ?? null,
            'resumo_pessoal'  => $dados['resumo_pessoal'] ?? null,
            'foto_perfil'     => $dados['foto_perfil'] ?? null,
        ], fn($v) => $v !== null);

        $user->funcionario()->updateOrCreate(
            ['user_id' => $user->id],
            $campos
        );
    }

    private function atualizarAdvogado(User $user, array $dados): void
    {
        if (empty($dados)) return;

        $campos = array_filter([
            'sexo'           => $dados['sexo'] ?? null,
            'celular'        => $dados['celular'] ?? null,
            'resumo_pessoal' => $dados['resumo_pessoal'] ?? null,
            'foto_perfil'    => $dados['foto_perfil'] ?? null,
            'oab_numero'     => $dados['oab_numero'] ?? null,
            'oab_uf'         => $dados['oab_uf'] ?? null,
        ], fn($v) => $v !== null);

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

        $perfil = $user->funcionario ?? $user->advogado;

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
        $perfil = $user->funcionario ?? $user->advogado;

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
    )
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $cpfSearch = preg_replace('/\D/', '', $search);

        return User::query()
            ->when($excluirUsuarioId, fn ($query) => $query->whereKeyNot($excluirUsuarioId))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search, $cpfSearch) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");

                if ($cpfSearch !== '') {
                    $query->orWhere('cpf', 'like', "%{$cpfSearch}%");
                }
            }))
            ->when($filters['role'] ?? null, fn ($query, $role) =>
                $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', $role))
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
            throw new SelfDeletionException();
        }

        if ($user->hasRole('admin')) {
            $totalAdmins = User::role('admin')->count();

            if ($totalAdmins <= 1) {
                throw new LastAdminException();
            }
        }

        DB::transaction(function () use ($user) {
            $perfil = $user->funcionario ?? $user->advogado;

            if ($perfil?->endereco_id) {
                Endereco::destroy($perfil->endereco_id);
            }

            $user->delete();
        });
    }

    public function resetarSenhaComoAdmin(User $admin, User $alvo, string $senhaAdmin, string $novaSenha): ?bool
    {
        if (! Hash::check($senhaAdmin, $admin->password)) {
            throw new InvalidCurrentPasswordException('internal.users.resetPasswordModal.errors.adminPassword');
        }

        $alvo->update([
            'password' => Hash::make($novaSenha),
        ]);
        $alvo->tokens()->delete();

        if ($alvo->hasVerifiedEmail()) {
            return null;
        }

        return $this->emailVerification->enviarConfirmacaoSemFalhar($alvo);
    }
}
