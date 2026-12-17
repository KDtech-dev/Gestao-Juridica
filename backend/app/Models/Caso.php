<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Caso extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public const STATUS_EM_ABERTO = ['aberto', 'em_andamento'];

    public const STATUS_FINALIZADOS = ['encerrado', 'arquivado'];

    protected $fillable = [
        'numero_processo',
        'titulo',
        'descricao',
        'status',
        'area_direito',
        'data_abertura',
        'data_encerramento',
        'advogado_id',
    ];

    protected $casts = [
        'data_abertura' => 'date',
        'data_encerramento' => 'date',
    ];

    public function advogado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advogado_id');
    }

    public function clientes(): BelongsToMany
    {
        return $this->belongsToMany(Cliente::class, 'caso_cliente')
            ->withPivot('papel');
    }

    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(Categoria::class, 'caso_categoria');
    }

    public function anexos(): MorphMany
    {
        return $this->morphMany(Anexo::class, 'anexavel');
    }

    protected static function booted(): void
    {
        static::saving(function (Caso $caso) {
            $limpo = $caso->numero_processo ? preg_replace('/\D/', '', $caso->numero_processo) : null;
            $caso->numero_processo_limpo = ($limpo && strlen($limpo) === 20) ? $limpo : null;
        });

        static::saved(function (Caso $caso) {
            if ($caso->wasChanged('numero_processo_limpo')) {
                DjenSyncRun::registrarChaveAnterior(
                    'caso',
                    (string) $caso->getKey(),
                    DjenSyncRun::chaveDoCaso($caso->getOriginal('numero_processo_limpo')),
                );
            }

            if (! $caso->numero_processo_limpo) {
                return;
            }

            if (! $caso->wasRecentlyCreated && ! $caso->wasChanged('numero_processo_limpo')) {
                return;
            }

            ComunicacaoDjen::withTrashed()
                ->whereNull('caso_id')
                ->where('numero_processo', $caso->numero_processo_limpo)
                ->update(['caso_id' => $caso->id]);
        });
    }

    public function comunicacoesDjen(): HasMany
    {
        return $this->hasMany(ComunicacaoDjen::class);
    }
}
