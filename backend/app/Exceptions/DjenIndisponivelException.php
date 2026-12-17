<?php

namespace App\Exceptions;

use App\Models\DjenSyncRun;
use RuntimeException;

class DjenIndisponivelException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $codigo = DjenSyncRun::ERRO_HTTP,
        public readonly bool $temporaria = true,
    ) {
        parent::__construct($message);
    }

    public static function bloqueioGeografico(): self
    {
        return new self(
            'O DJEN recusou a requisição (403). Verifique se o servidor está em região brasileira.',
            DjenSyncRun::ERRO_BLOQUEIO_GEOGRAFICO,
            false,
        );
    }

    public static function falhaHttp(int $status): self
    {
        return new self(
            "O DJEN respondeu com erro HTTP {$status}.",
            DjenSyncRun::ERRO_HTTP,
            in_array($status, [408, 425, 429], true) || $status >= 500,
        );
    }
}
