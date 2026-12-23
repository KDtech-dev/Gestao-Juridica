<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationsReversiveisTest extends TestCase
{
    public function test_todas_as_migrations_sobem_descem_e_sobem_de_novo(): void
    {
        config(['database.connections.ciclo' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        $padrao = DB::getDefaultConnection();
        DB::setDefaultConnection('ciclo');

        try {
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
            $antes = $this->estrutura();

            $this->assertSame(0, Artisan::call('migrate:reset', ['--force' => true]));
            $this->assertSame(['migrations'], array_column(Schema::getTables(), 'name'));

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
            $this->assertSame($antes, $this->estrutura());
        } finally {
            DB::purge('ciclo');
            DB::setDefaultConnection($padrao);
        }
    }

    private function estrutura(): array
    {
        $estrutura = [];

        foreach (array_column(Schema::getTables(), 'name') as $tabela) {
            $colunas = Schema::getColumnListing($tabela);
            sort($colunas);
            $estrutura[$tabela] = $colunas;
        }

        ksort($estrutura);

        return $estrutura;
    }
}
