<?php

use App\Enums\RoleEnum;
use App\Models\Caso;
use App\Models\Cliente;
use App\Models\Compromisso;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

if (! str_ends_with((string) config('database.connections.sqlite.database'), '/e2e.sqlite')) {
    throw new RuntimeException('Banco inesperado.');
}

$senha = Hash::make('Senha1234');
$admin = User::factory()->comPapel(RoleEnum::ADMIN)->create([
    'name' => 'Admin Teste',
    'email' => 'admin@example.test',
    'cpf' => '11144477735',
    'password' => $senha,
]);
User::factory()->comPapel(RoleEnum::ADVOGADO)->create(['name' => 'Advogado Teste', 'password' => $senha]);
Cliente::factory()->create(['name' => 'Cliente Teste']);
Caso::factory()->create([
    'titulo' => 'Caso para encerrar',
    'numero_processo' => null,
    'status' => 'aberto',
    'data_abertura' => '2026-01-10',
    'data_encerramento' => null,
    'advogado_id' => null,
]);
Compromisso::factory()->create([
    'user_id' => $admin->id,
    'titulo' => 'Prazo vencido de teste',
    'data' => now()->subDays(3)->toDateString(),
    'hora' => '10:00',
    'status' => 'PENDENTE',
]);
