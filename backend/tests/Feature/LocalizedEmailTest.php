<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalizedEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        config([
            'mail.default' => 'array',
            'app.name' => 'Central Jurídico',
            'queue.default' => 'sync',
        ]);
    }

    private function sentEmails(): array
    {
        return array_map(
            fn ($message) => $message->getOriginalMessage(),
            iterator_to_array(app('mailer')->getSymfonyTransport()->messages()),
        );
    }

    public static function idiomas(): array
    {
        return [
            'pt' => ['pt', 'Redefinição de senha', 'Atenciosamente,', 'Todos os direitos reservados.', 'Redefinir senha'],
            'en' => ['en', 'Password reset', 'Regards,', 'All rights reserved.', 'Reset password'],
            'es' => ['es', 'Restablecimiento de contraseña', 'Saludos,', 'Todos los derechos reservados.', 'Restablecer contraseña'],
        ];
    }

    #[DataProvider('idiomas')]
    public function test_reset_email_uses_the_request_language_and_the_system_brand(
        string $locale,
        string $subject,
        string $regards,
        string $rights,
        string $button,
    ): void {
        $user = User::factory()->create(['email' => 'pessoa@example.test', 'locale' => 'pt']);

        $this->withHeader('X-Locale', $locale)
            ->postJson('/api/auth/forgot-password', ['email' => $user->email])
            ->assertOk();

        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);

        $email = $emails[0];
        $html = $email->getHtmlBody();

        $this->assertStringStartsWith($subject, $email->getSubject());
        $this->assertStringContainsString($regards, $html);
        $this->assertStringContainsString($rights, $html);
        $this->assertStringContainsString($button, $html);
        $this->assertStringContainsString('Central Jurídico', $html);
        $this->assertStringNotContainsString('Laravel', $html);
        $this->assertStringNotContainsString('Laravel', $email->getTextBody());
    }

    public function test_reset_email_falls_back_to_the_user_language(): void
    {
        $user = User::factory()->create(['email' => 'pessoa@example.test', 'locale' => 'es']);

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();

        $this->assertStringStartsWith('Restablecimiento de contraseña', $this->sentEmails()[0]->getSubject());
    }

    public function test_invite_email_is_rendered_in_the_creator_language_with_the_brand(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $admin->syncRoles(['admin']);

        $this->actingAs($admin, 'sanctum')
            ->withHeader('X-Locale', 'es')
            ->postJson('/api/users', [
                'name' => 'Persona Invitada',
                'email' => 'invitada@example.test',
                'cpf' => '52998224725',
                'role' => 'funcionario',
                'cor_perfil' => ProfileColors::OPTIONS[1],
            ])
            ->assertCreated();

        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $html = $emails[0]->getHtmlBody();

        $this->assertSame('Su acceso a Central Jurídico', $emails[0]->getSubject());
        $this->assertStringContainsString('Definir contraseña', $html);
        $this->assertStringContainsString('72 horas', $html);
        $this->assertStringContainsString('/definir-senha?token=', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_authenticated_requests_remember_the_user_language(): void
    {
        $user = User::factory()->create(['locale' => 'pt']);

        $this->actingAs($user, 'sanctum')->withHeader('X-Locale', 'en')->getJson('/api/profile')->assertOk();
        $this->assertSame('en', $user->fresh()->locale);

        $this->actingAs($user, 'sanctum')->withHeader('X-Locale', 'xx')->getJson('/api/profile')->assertOk();
        $this->assertSame('en', $user->fresh()->locale);
    }
}
