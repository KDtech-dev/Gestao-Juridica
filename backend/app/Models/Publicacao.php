<?php

namespace App\Models;

use App\Enums\StatusPublicacao;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Model;

class Publicacao extends Model
{
    use HasFactory, HasUuids;

    public const BANNER_PADRAO = 'images/publicacao-default.jpg';

    public const BANNER_PADRAO_LEGADO = 'publicacoes/default-publication.png';

    protected $table = 'publicacoes';

    protected $fillable = [
        'titulo',
        'user_id',
        'categoria_id',
        'imagem_caminho',
        'autor',
        'resumo',
        'conteudo',
        'status',
        'publicado_em',
    ];

    protected function casts(): array
    {
        return [
            'status'       => StatusPublicacao::class,
            'publicado_em' => 'datetime',
        ];
    }

    public function categoria()
    {
        return $this->belongsTo(Categoria::class);
    }

    public function anexos()
    {
        return $this->hasMany(Anexo::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    protected function imagemUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->temBannerProprio()
                ? Storage::disk('public')->url($this->imagem_caminho)
                : asset(self::BANNER_PADRAO),
        );
    }

    public function temBannerProprio(): bool
    {
        return filled($this->imagem_caminho)
            && $this->imagem_caminho !== self::BANNER_PADRAO_LEGADO;
    }

    public function resumirConteudo(): static
    {
        $texto = html_entity_decode((string) preg_replace('/<[^>]*>/', ' ', (string) $this->conteudo), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $palavras = preg_split('/\s+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $this->setAttribute('trecho', mb_substr(implode(' ', $palavras), 0, 300));
        $this->setAttribute('tempo_leitura', max(1, (int) ceil(count($palavras) / 180)));
        unset($this->conteudo);

        return $this;
    }
}
