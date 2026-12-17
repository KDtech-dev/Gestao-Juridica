<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('djen_sync_runs', function (Blueprint $table) {
            $table->string('target_key', 40)->nullable()->after('target_id');
        });
    }

    public function down(): void
    {
        Schema::table('djen_sync_runs', function (Blueprint $table) {
            $table->dropColumn('target_key');
        });
    }
};
