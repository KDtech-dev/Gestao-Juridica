<?php

namespace Tests\Feature;

use App\Models\Compromisso;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CompromissoDataPassadaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $this->user = User::factory()->create();
        foreach (['compromissos.visualizar', 'compromissos.criar', 'compromissos.editar'] as $permission) {
            $this->user->givePermissionTo(Permission::findOrCreate($permission, 'api'));
        }
        $this->actingAs($this->user, 'sanctum');
    }

    private function payload(string $startsAt, array $extra = []): array
    {
        $dataHora = CarbonImmutable::parse($startsAt);

        return array_merge([
            'titulo' => 'Audiência',
            'tipo' => 'AUDIENCIA',
            'status' => 'PENDENTE',
            'data' => $dataHora->toDateString(),
            'hora' => $dataHora->format('H:i'),
            'starts_at' => $dataHora->format('Y-m-d H:i:s'),
            'user_id' => $this->user->id,
        ], $extra);
    }

    private function compromissoAntigo(): Compromisso
    {
        return Compromisso::factory()->paraUsuario($this->user)->create([
            'titulo' => 'Antigo',
            'data' => '2026-11-10',
            'hora' => '14:30',
        ]);
    }

    public function test_creation_in_the_past_is_rejected(): void
    {
        $this->postJson('/api/compromissos', $this->payload('2026-12-15 09:59:00'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.data.0', 'validation.startsAt.before_now');

        $this->postJson('/api/compromissos', $this->payload('2026-12-14 15:00:00'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.data.0', 'validation.startsAt.before_now');

        $this->assertDatabaseCount('compromissos', 0);
    }

    public function test_creation_now_or_in_the_future_is_accepted(): void
    {
        $this->postJson('/api/compromissos', $this->payload('2026-12-15 10:00:00'))->assertSuccessful();
        $this->postJson('/api/compromissos', $this->payload('2026-12-20 08:00:00'))->assertSuccessful();

        $this->assertDatabaseCount('compromissos', 2);
    }

    public function test_editing_other_fields_of_a_past_appointment_keeps_working(): void
    {
        $compromisso = $this->compromissoAntigo();

        $this->putJson("/api/compromissos/{$compromisso->id}", $this->payload('2026-11-10 14:30:00', ['titulo' => 'Antigo revisado']))
            ->assertOk();

        $this->assertSame('Antigo revisado', $compromisso->fresh()->titulo);

        $this->putJson("/api/compromissos/{$compromisso->id}", ['status' => 'CONCLUIDO'])
            ->assertOk();

        $this->assertSame('CONCLUIDO', $compromisso->fresh()->status->value ?? $compromisso->fresh()->status);
    }

    public function test_moving_a_past_appointment_to_another_past_date_is_rejected(): void
    {
        $compromisso = $this->compromissoAntigo();

        $this->putJson("/api/compromissos/{$compromisso->id}", $this->payload('2026-11-11 14:30:00'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.data.0', 'validation.startsAt.before_now');

        $this->putJson("/api/compromissos/{$compromisso->id}", $this->payload('2026-11-10 09:00:00'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.data.0', 'validation.startsAt.before_now');

        $this->assertSame('2026-11-10', $compromisso->fresh()->data->toDateString());
    }

    public function test_moving_a_past_appointment_to_the_future_is_accepted(): void
    {
        $compromisso = $this->compromissoAntigo();

        $this->putJson("/api/compromissos/{$compromisso->id}", $this->payload('2026-12-18 14:30:00'))
            ->assertOk();

        $this->assertSame('2026-12-18', $compromisso->fresh()->data->toDateString());
    }
}
