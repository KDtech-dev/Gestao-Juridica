<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ValidationMessageKeysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();
    }

    public static function locales(): array
    {
        return [
            'en' => ['en'],
            'pt_BR' => ['pt_BR'],
        ];
    }

    #[DataProvider('locales')]
    public function test_user_creation_returns_field_scoped_keys_for_rules_without_message(string $locale): void
    {
        app()->setLocale($locale);
        $admin = User::factory()->create();
        $admin->syncRoles([Role::findOrCreate('admin', 'api')]);

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/users', []);

        $response->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'validation.name.required')
            ->assertJsonPath('errors.cpf.0', 'validation.cpf.required')
            ->assertJsonPath('errors.role.0', 'validation.role.required')
            ->assertJsonPath('errors.cor_perfil.0', 'validation.cor_perfil.required');

        foreach ($response->json('errors') as $messages) {
            foreach ($messages as $message) {
                $this->assertMatchesRegularExpression('/^validation\.[a-z_]+(\.[a-z_]+)*\.[a-z_]+$/', $message);
                $this->assertDoesNotMatchRegularExpression('/^validation\.[a-z_]+$/', $message);
            }
        }
    }

    #[DataProvider('locales')]
    public function test_custom_messages_are_kept_and_nested_and_rule_object_keys_are_scoped(string $locale): void
    {
        app()->setLocale($locale);
        $validator = Validator::make(
            ['email' => 'x', 'anexos' => ['a'], 'advogado' => ['oab_uf' => 'abc'], 'password' => '12345678', 'name' => str_repeat('a', 300)],
            [
                'email' => 'email',
                'anexos.*' => 'integer',
                'advogado.oab_uf' => 'size:2',
                'password' => [Password::min(8)->letters()],
                'name' => 'string|max:255',
            ],
            ['email.email' => 'validation.email.invalid'],
        );

        $errors = $validator->errors();

        $this->assertSame('validation.email.invalid', $errors->first('email'));
        $this->assertSame('validation.anexos.integer', $errors->first('anexos.0'));
        $this->assertSame('validation.advogado.oab_uf.size', $errors->first('advogado.oab_uf'));
        $this->assertSame('validation.password.letters', $errors->first('password'));
        $this->assertSame('validation.name.max', $errors->first('name'));
    }
}
