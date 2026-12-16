<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserEmailToken;
use App\Notifications\EmailChangeNotification;
use App\Notifications\UserInviteNotification;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserInviteTest extends TestCase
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
        $this->admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $this->admin->syncRoles(['admin']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Pessoa Convidada',
            'email' => 'convidada@example.test',
            'cpf' => '52998224725',
            'role' => 'funcionario',
            'cor_perfil' => ProfileColors::OPTIONS[1],
        ], $extra);
    }

    private function criarConvidado(string $locale = 'pt'): User
    {
        $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Locale', $locale)
            ->postJson('/api/users', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.convite_pendente', true)
            ->assertJsonPath('meta.convite_enviado', true);

        return User::where('email', 'convidada@example.test')->firstOrFail();
    }

    private function tokenDoConvite(User $user): string
    {
        $token = null;

        Notification::assertSentTo($user, UserInviteNotification::class, function ($notification) use ($user, &$token) {
            parse_str((string) parse_url($notification->toMail($user)->actionUrl, PHP_URL_QUERY), $query);
            $token = $query['token'] ?? null;

            return true;
        });

        return (string) $token;
    }

    private function tokenDaTroca(string $email): string
    {
        $token = null;

        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChangeNotification::class,
            function ($notification, $channels, $notifiable) use ($email, &$token) {
                if ($notifiable->routes['mail'] !== $email) {
                    return false;
                }
                parse_str((string) parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_QUERY), $query);
                $token = $query['token'] ?? null;

                return true;
            }
        );

        return (string) $token;
    }

    private function login(string $identifier, string $password)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', ['identifier' => $identifier, 'password' => $password]);
    }

    public function test_admin_cannot_set_the_password_when_creating_a_user(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/users', $this->payload(['password' => 'senha1234', 'password_confirmation' => 'senha1234']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_new_user_receives_an_invite_in_the_creator_language_and_cannot_log_in_before_accepting(): void
    {
        $user = $this->criarConvidado('es');

        $this->assertNull($user->email_verified_at);
        $this->assertSame('es', $user->locale);
        Notification::assertSentTo($user, UserInviteNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            return $notification->locale === 'es'
                && str_starts_with($mail->actionUrl, config('app.frontend_url').'/definir-senha?token=');
        });

        $this->login('convidada@example.test', 'qualquer1')
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.invalidCredentials');
    }

    public function test_unverified_user_with_correct_password_gets_a_clear_message(): void
    {
        $user = User::factory()->unverified()->create(['password' => 'senha1234']);

        $this->login($user->email, 'senha1234')
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.emailNotVerified');
    }

    public function test_accepting_the_invite_sets_the_password_verifies_the_email_and_is_single_use(): void
    {
        $user = $this->criarConvidado();
        $token = $this->tokenDoConvite($user);

        $this->postJson('/api/auth/definir-senha', [
            'token' => $token,
            'password' => 'novaSenha1',
            'password_confirmation' => 'novaSenha1',
        ])->assertOk()->assertJsonPath('message', 'auth.invite.passwordDefined');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->login('convidada@example.test', 'novaSenha1')->assertOk();

        $this->postJson('/api/auth/definir-senha', [
            'token' => $token,
            'password' => 'outraSenha2',
            'password_confirmation' => 'outraSenha2',
        ])->assertUnprocessable()->assertJsonPath('errors.token.0', 'auth.invite.invalidToken');
    }

    public function test_invite_link_expires_after_72_hours(): void
    {
        $user = $this->criarConvidado();
        $token = $this->tokenDoConvite($user);

        $this->travel(72)->hours();
        $this->travel(1)->minutes();

        $this->postJson('/api/auth/definir-senha', [
            'token' => $token,
            'password' => 'novaSenha1',
            'password_confirmation' => 'novaSenha1',
        ])->assertUnprocessable()->assertJsonPath('errors.token.0', 'auth.invite.invalidToken');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_resend_replaces_the_old_link_and_is_throttled(): void
    {
        $user = $this->criarConvidado();
        $tokenAntigo = $this->tokenDoConvite($user);
        Notification::fake();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/users/{$user->id}/reenviar-convite")
            ->assertOk()
            ->assertJsonPath('message', 'internal.users.invite.resent');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/users/{$user->id}/reenviar-convite")
            ->assertTooManyRequests();

        $tokenNovo = $this->tokenDoConvite($user);
        $this->assertNotSame($tokenAntigo, $tokenNovo);
        $this->assertSame(1, UserEmailToken::where('user_id', $user->id)->count());

        $this->postJson('/api/auth/definir-senha', [
            'token' => $tokenAntigo,
            'password' => 'novaSenha1',
            'password_confirmation' => 'novaSenha1',
        ])->assertUnprocessable();
    }

    public function test_resend_requires_admin_and_something_pending(): void
    {
        $verificado = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[3]]);
        $verificado->syncRoles(['funcionario']);

        $this->actingAs($verificado, 'sanctum')
            ->postJson("/api/users/{$verificado->id}/reenviar-convite")
            ->assertForbidden();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/users/{$verificado->id}/reenviar-convite")
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'internal.users.invite.nothingPending');
    }

    public function test_changing_the_email_of_a_verified_user_keeps_the_old_one_until_confirmed(): void
    {
        $user = User::factory()->create([
            'email' => 'antigo@example.test',
            'password' => 'senha1234',
            'cor_perfil' => ProfileColors::OPTIONS[3],
            'locale' => 'en',
        ]);
        $user->syncRoles(['funcionario']);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$user->id}", ['email' => 'novo@example.test'])
            ->assertOk()
            ->assertJsonPath('data.email', 'antigo@example.test')
            ->assertJsonPath('data.email_pendente', 'novo@example.test');

        Notification::assertSentTo(new AnonymousNotifiable, EmailChangeNotification::class, fn ($n) => $n->locale === 'en');
        $this->login('antigo@example.test', 'senha1234')->assertOk();

        $this->postJson('/api/auth/confirmar-email', ['token' => $this->tokenDaTroca('novo@example.test')])
            ->assertOk()
            ->assertJsonPath('message', 'auth.invite.emailConfirmed');

        $user->refresh();
        $this->assertSame('novo@example.test', $user->email);
        $this->assertNull($user->email_pendente);
        $this->login('novo@example.test', 'senha1234')->assertOk();
    }

    public function test_setting_the_email_back_cancels_the_pending_change(): void
    {
        $user = User::factory()->create(['email' => 'antigo@example.test', 'cor_perfil' => ProfileColors::OPTIONS[3]]);
        $user->syncRoles(['funcionario']);

        $this->actingAs($this->admin, 'sanctum')->putJson("/api/users/{$user->id}", ['email' => 'novo@example.test'])->assertOk();
        $token = $this->tokenDaTroca('novo@example.test');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$user->id}", ['email' => 'antigo@example.test'])
            ->assertOk()
            ->assertJsonPath('data.email_pendente', null);

        $this->postJson('/api/auth/confirmar-email', ['token' => $token])->assertUnprocessable();
        $this->assertSame('antigo@example.test', $user->fresh()->email);
    }

    public function test_fixing_the_email_of_a_pending_invite_sends_a_new_invite(): void
    {
        $user = $this->criarConvidado();
        Notification::fake();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/users/{$user->id}", ['email' => 'corrigido@example.test'])
            ->assertOk()
            ->assertJsonPath('data.email', 'corrigido@example.test')
            ->assertJsonPath('data.email_pendente', null);

        Notification::assertSentTo($user->fresh(), UserInviteNotification::class);
    }

    public function test_profile_email_change_also_requires_confirmation(): void
    {
        $user = User::factory()->create(['email' => 'eu@example.test', 'cor_perfil' => ProfileColors::OPTIONS[3]]);
        $user->syncRoles(['funcionario']);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/profile', ['email' => 'eu.novo@example.test'])
            ->assertOk();

        $user->refresh();
        $this->assertSame('eu@example.test', $user->email);
        $this->assertSame('eu.novo@example.test', $user->email_pendente);
    }

    public function test_email_must_be_rfc_valid_and_have_a_working_domain(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/users', $this->payload(['email' => 'pessoa@@example.test']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'validation.email.invalid');

        config(['app.email_dns_check' => true]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/users', $this->payload(['email' => 'pessoa@dominio-que-nao-existe.invalid']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'validation.email.invalid');
    }

    public function test_password_reset_link_also_proves_the_email(): void
    {
        $user = User::factory()->unverified()->create();
        $token = app('auth.password.broker')->createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'novaSenha1',
            'password_confirmation' => 'novaSenha1',
        ])->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_migration_marks_existing_users_as_verified(): void
    {
        $user = User::factory()->unverified()->create();
        $migration = require database_path('migrations/2026_12_16_000003_mark_existing_users_as_verified.php');

        $migration->up();

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame(0, DB::table('users')->whereNull('email_verified_at')->count());
    }
}
