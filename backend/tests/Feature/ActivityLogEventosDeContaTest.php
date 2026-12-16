<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ActivityLogEventosDeContaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public static function eventos(): array
    {
        return [
            'convite aceito' => ['invite_accepted', 'auth'],
            'e-mail alterado' => ['email_changed', 'auth'],
            'e-mail confirmado' => ['email_confirmed', 'auth'],
            'usuário desativado' => ['user_deactivated', 'users'],
            'usuário reativado' => ['user_reactivated', 'users'],
        ];
    }

    #[DataProvider('eventos')]
    public function test_historico_filtra_pelos_eventos_de_conta(string $evento, string $modulo): void
    {
        $admin = $this->entrarComo('admin');

        foreach ([$evento, 'signed_in'] as $registro) {
            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_name' => $admin->name,
                'module' => $registro === $evento ? $modulo : 'auth',
                'event' => $registro,
                'subject_type' => User::class,
                'subject_id' => $admin->id,
            ]);
        }

        $this->getJson("/api/activity-logs?event={$evento}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event', $evento);
    }
}
