<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('advogados', function (Blueprint $table) {
            $table->unique(['oab_numero', 'oab_uf']);
            $table->dropUnique(['oab_numero']);
        });
    }

    public function down(): void
    {
        if (DB::table('advogados')->select('oab_numero')->groupBy('oab_numero')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Há advogados com o mesmo número de OAB em UFs diferentes; não é possível reverter.');
        }

        Schema::table('advogados', function (Blueprint $table) {
            $table->unique('oab_numero');
            $table->dropUnique(['oab_numero', 'oab_uf']);
        });
    }
};
