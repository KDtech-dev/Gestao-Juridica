<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comunicacoes_djen', function (Blueprint $table) {
            $table->longText('texto_limpo')->nullable()->after('texto');
        });
    }

    public function down(): void
    {
        Schema::table('comunicacoes_djen', function (Blueprint $table) {
            $table->dropColumn('texto_limpo');
        });
    }
};
