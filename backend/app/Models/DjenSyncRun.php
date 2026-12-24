<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DjenSyncRun extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const ERRO_BLOQUEIO_GEOGRAFICO = 'geo_block';

    public const ERRO_HTTP = 'http_error';

    public const ERRO_INDISPONIVEL = 'unavailable';

    public const ERRO_LIMITE_PAGINAS = 'page_limit';

    public const ERRO_ADVOGADO_REMOVIDO = 'lawyer_removed';

    public const ERRO_EXPIRADA = 'expired';

    public const ERRO_DESCONHECIDO = 'unknown';

    protected $fillable = [
        'target_type',
        'target_id',
        'target_key',
        'initiated_by',
        'status',
        'from_date',
        'checkpoint_at',
        'pages_completed',
        'items_processed',
        'items_created',
        'items_updated',
        'last_error',
        'error_code',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'checkpoint_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public static function chaveDoCaso(?string $numeroLimpo): ?string
    {
        return $numeroLimpo ?: null;
    }

    public static function chaveDoAdvogado(?string $oabNumero, ?string $oabUf): ?string
    {
        $numero = preg_replace('/\D/', '', (string) $oabNumero);
        $uf = strtoupper(trim((string) $oabUf));

        return $numero !== '' && $uf !== '' ? "{$numero}/{$uf}" : null;
    }

    public static function registrarChaveAnterior(string $tipo, string $alvoId, ?string $chaveAnterior): void
    {
        if (! $chaveAnterior) {
            return;
        }

        static::query()
            ->where('target_type', $tipo)
            ->where('target_id', $alvoId)
            ->whereNull('target_key')
            ->update(['target_key' => $chaveAnterior]);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
