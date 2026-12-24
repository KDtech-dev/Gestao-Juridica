<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compromissos', function (Blueprint $table) {
            $table->index(['data', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('compromissos', function (Blueprint $table) {
            $table->dropIndex(['data', 'status']);
        });
    }
};
