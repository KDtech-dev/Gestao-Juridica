<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comunicacoes_djen', function (Blueprint $table) {
            $table->string('status_djen', 50)->nullable()->change();
            $table->text('motivo_cancelamento')->nullable()->change();
            $table->text('link')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('comunicacoes_djen', function (Blueprint $table) {
            $table->string('status_djen', 5)->nullable()->change();
            $table->string('motivo_cancelamento')->nullable()->change();
            $table->string('link')->nullable()->change();
        });
    }
};
