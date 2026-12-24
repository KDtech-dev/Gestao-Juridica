<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enderecos', function (Blueprint $table) {
            $table->string('numero', 20)->change();
        });

        Schema::table('publicacoes', function (Blueprint $table) {
            $table->longText('conteudo')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('publicacoes', function (Blueprint $table) {
            $table->text('conteudo')->nullable()->change();
        });

        Schema::table('enderecos', function (Blueprint $table) {
            $table->string('numero', 10)->change();
        });
    }
};
