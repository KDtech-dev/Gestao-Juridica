<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['cor_perfil']);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->select('cor_perfil')->groupBy('cor_perfil')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Há usuários com a mesma cor de perfil; escolha cores diferentes antes de reverter.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('cor_perfil');
        });
    }
};
