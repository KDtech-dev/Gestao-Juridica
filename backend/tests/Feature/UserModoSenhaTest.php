<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserEmailToken;
use App\Notifications\UserEmailConfirmationNotification;
use App\Notifications\UserInviteNotification;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserModoSenhaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        Notification::fake();

        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create([
            'cor_perfil' => ProfileColors::OPTIONS[0],
            'password' => Hash::make('Admin@1234'),
        ]);
        $this->admin->syncRoles(['admin']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Pessoa Nova',
            'email' => 'pessoa.nova@example.test',
            'cpf' => '52998224725',
            'role' => 'funcionario',
            'cor_perfil' => ProfileColors::OPTIONS[1],
        ], $extra);
    }

    private function criarComSenha(string $locale = 'pt'): User
    {
        $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Locale', $locale)
            ->postJson('/api/users', $this->payload([
                'modo_senha' => 'definir',
                'password' => 'Senha1234',
                'password_confirmation' => 'Senha1234',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.convite_pendente', true)
            ->assertJsonPath('data.confirmacao_pendente', true)
            ->assertJsonPath('meta.confirmacao_enviada', true);

        return User::where('email', 'pessoa.nova@example.test')->firstOrFail();
    }

    private function tokenDaConfirmacao(User $user, int $indice = 0): string
    {
        $urls = [];

        Notification::assertSentTo($user, UserEmailConfirmationNotification::class, function ($notification) use ($user, &$urls) {
            $urls[] = $notification->toMail($user)->actionUrl;

            return true;
        });

        $url = $urls[$indice] ?? '';
        $this->assertStringStartsWith(config('app.frontend_url').'/confirmar-email?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('conta', $query['tipo'] ?? null);

        return (string) ($query['token'] ?? '');
    }

    private function login(string $password)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', ['identifier' => 'pessoa.nova@example.test', 'password' => $password]);
    }

    public function test_definir_senha_cria_o_usuario_com_a_senha_e_pede_confirmacao_do_email(): void
    {
        $user = $this->criarComSenha('es');

        $this->assertTrue(Hash::check('Senha1234', $user->password));
        $this->assertNull($user->email_verified_at);
        Notification::assertNotSentTo($user, UserInviteNotification::class);
        Notification::assertSentTo($user, UserEmailConfirmationNotification::class, function ($notification) use ($user) {
            return $notification->locale === 'es' && $notification->toMail($user)->actionUrl !== '';
        });

        $this->login('Senha1234')
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.emailNotVerified');
    }

    public function test_confirmar_o_email_libera_o_login_com_a_senha_definida(): void
    {
        $user = $this->criarComSenha();
        $token = $this->tokenDaConfirmacao($user);

        $this->postJson('/api/auth/confirmar-email', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('message', 'auth.confirmEmail.accountConfirmed');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->login('Senha1234')->assertOk();

        $this->postJson('/api/auth/confirmar-email', ['token' => $token])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => 'auth.invite.invalidToken']);
    }

    public function test_definir_senha_exige_senha_forte_e_confirmacao(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/users', $this->payload(['modo_senha' => 'definir']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'validation.password.required']);

        $this->postJson('/api/users', $this->payload([
            'modo_senha' => 'definir',
            'password' => 'Senha1234',
            'password_confirmation' => 'Outra1234',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'validation.password_confirmation.same']);

        $this->postJson('/api/users', $this->payload([
            'modo_senha' => 'definir',
            'password' => 'semnumeros',
            'password_confirmation' => 'semnumeros',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->postJson('/api/users', $this->payload(['modo_senha' => 'outro']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('modo_senha');

        $this->assertFalse(User::where('email', 'pessoa.nova@example.test')->exists());
        Notification::assertNothingSent();
    }

    public function test_enviar_convite_continua_como_antes_e_recusa_senha(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/users', $this->payload([
            'modo_senha' => 'convite',
            'password' => 'Senha1234',
            'password_confirmation' => 'Senha1234',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->postJson('/api/users', $this->payload(['modo_senha' => 'convite']))
            ->assertCreated()
            ->assertJsonPath('data.confirmacao_pendente', false)
            ->assertJsonPath('meta.convite_enviado', true);

        $user = User::where('email', 'pessoa.nova@example.test')->firstOrFail();
        Notification::assertSentTo($user, UserInviteNotification::class);
        Notification::assertNotSentTo($user, UserEmailConfirmationNotification::class);
    }

    public function test_reenviar_de_quem_teve_a_senha_definida_reenvia_a_confirmacao(): void
    {
        $user = $this->criarComSenha();
        $primeiro = $this->tokenDaConfirmacao($user);

        $this->postJson("/api/users/{$user->id}/reenviar-convite")
            ->assertOk()
            ->assertJsonPath('message', 'internal.users.invite.confirmationResent');

        Notification::assertSentToTimes($user, UserEmailConfirmationNotification::class, 2);
        Notification::assertNotSentTo($user, UserInviteNotification::class);

        $this->postJson('/api/auth/confirmar-email', ['token' => $primeiro])->assertUnprocessable();
        $this->postJson('/api/auth/confirmar-email', ['token' => $this->tokenDaConfirmacao($user, 1)])->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_corrigir_o_email_antes_de_confirmar_envia_a_confirmacao_ao_novo_endereco(): void
    {
        $user = $this->criarComSenha();
        $antigo = $this->tokenDaConfirmacao($user);

        $this->putJson("/api/users/{$user->id}", ['email' => 'corrigido@example.test'])->assertOk();

        $user->refresh();
        $this->assertSame('corrigido@example.test', $user->email);
        Notification::assertSentToTimes($user, UserEmailConfirmationNotification::class, 2);
        Notification::assertNotSentTo($user, UserInviteNotification::class);

        $this->postJson('/api/auth/confirmar-email', ['token' => $antigo])->assertUnprocessable();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_admin_altera_a_senha_de_convite_pendente_e_o_sistema_envia_a_confirmacao(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/users', $this->payload())
            ->assertCreated();
        $user = User::where('email', 'pessoa.nova@example.test')->firstOrFail();
        $this->assertSame(1, $user->emailTokens()->where('tipo', UserEmailToken::CONVITE)->count());

        $this->putJson("/api/users/{$user->id}/reset-password", [
            'admin_password' => 'Admin@1234',
            'new_password' => 'Nova12345',
            'new_password_confirmation' => 'Nova12345',
        ])->assertOk()
            ->assertJsonPath('message', 'internal.users.resetPasswordModal.toast.successConfirmationSent')
            ->assertJsonPath('meta.confirmacao_enviada', true);

        $this->assertSame(0, $user->emailTokens()->where('tipo', UserEmailToken::CONVITE)->count());
        $this->login('Nova12345')
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.emailNotVerified');

        $this->postJson('/api/auth/confirmar-email', ['token' => $this->tokenDaConfirmacao($user)])->assertOk();
        $this->login('Nova12345')->assertOk();
    }

    public function test_admin_altera_a_senha_de_quem_ja_confirmou_sem_enviar_email(): void
    {
        $alvo = User::factory()->create();
        $alvo->syncRoles(['funcionario']);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$alvo->id}/reset-password", [
                'admin_password' => 'Admin@1234',
                'new_password' => 'Nova12345',
                'new_password_confirmation' => 'Nova12345',
            ])->assertOk()
            ->assertJsonPath('message', 'internal.users.resetPasswordModal.toast.success')
            ->assertJsonPath('meta.confirmacao_enviada', null);

        Notification::assertNothingSent();
    }

    public function test_senha_do_admin_errada_devolve_chave(): void
    {
        $alvo = User::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$alvo->id}/reset-password", [
                'admin_password' => 'errada',
                'new_password' => 'Nova12345',
                'new_password_confirmation' => 'Nova12345',
            ])->assertUnprocessable()
            ->assertJsonPath('message', 'internal.users.resetPasswordModal.errors.adminPassword');

        $this->assertFalse(Hash::check('Nova12345', $alvo->fresh()->password));
    }
}
