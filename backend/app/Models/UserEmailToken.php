<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserEmailToken extends Model
{
    use HasUuids;

    public const CONVITE = 'convite';

    public const TROCA_EMAIL = 'troca_email';

    public const CONFIRMACAO = 'confirmacao';

    protected $fillable = ['user_id', 'tipo', 'email', 'token_hash', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
