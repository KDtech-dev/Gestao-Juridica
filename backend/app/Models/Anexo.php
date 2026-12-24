<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Anexo extends Model
{
    use SoftDeletes;

    protected $table = 'anexos';

    protected $fillable = [
        'uuid',
        'publicacao_id',
        'anexavel_id',
        'anexavel_type',
        'descricao',
        'arquivo',
        'nome_arquivo',
        'url',
    ];

    protected static function booted(): void
    {
        static::creating(function (Anexo $anexo): void {
            if (! $anexo->uuid) {
                $anexo->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function publicacao()
    {
        return $this->belongsTo(Publicacao::class);
    }

    public function anexavel()
    {
        return $this->morphTo();
    }

    public function disco(): string
    {
        if (Storage::disk('local')->exists($this->arquivo)) {
            return 'local';
        }

        return str_starts_with((string) $this->arquivo, 'casos/') ? 'local' : 'public';
    }

    protected function url(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (! $this->arquivo) {
                    return null;
                }

                if ($this->anexavel_type === Caso::class || $this->publicacao_id !== null) {
                    return url("/api/anexos/{$this->uuid}/visualizar");
                }

                return Storage::disk('public')->url($this->arquivo);
            },
        );
    }
}
