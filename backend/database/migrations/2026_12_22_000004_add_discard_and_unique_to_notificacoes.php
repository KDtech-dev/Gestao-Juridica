<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->removerRepetidas();

        Schema::table('notificacoes', function (Blueprint $table) {
            $table->timestamp('descartada_em')->nullable()->after('lida_em');
            $table->unique(['usuario_id', 'compromisso_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::table('notificacoes', function (Blueprint $table) {
            $table->index('usuario_id');
        });

        Schema::table('notificacoes', function (Blueprint $table) {
            $table->dropUnique(['usuario_id', 'compromisso_id', 'tipo']);
            $table->dropColumn('descartada_em');
        });
    }

    private function removerRepetidas(): void
    {
        $grupos = DB::table('notificacoes')
            ->select('usuario_id', 'compromisso_id', 'tipo')
            ->whereNotNull('compromisso_id')
            ->groupBy('usuario_id', 'compromisso_id', 'tipo')
            ->havingRaw('count(*) > 1')
            ->get();

        foreach ($grupos as $grupo) {
            $ids = DB::table('notificacoes')
                ->where('usuario_id', $grupo->usuario_id)
                ->where('compromisso_id', $grupo->compromisso_id)
                ->where('tipo', $grupo->tipo)
                ->orderByRaw('case when whatsapp_enviado_em is null then 1 else 0 end')
                ->orderByDesc('created_at')
                ->orderBy('id')
                ->pluck('id');

            DB::table('notificacoes')->whereIn('id', $ids->slice(1)->all())->delete();
        }
    }
};
