<?php

namespace App\Exceptions;

use Exception;

class SelfDeactivationException extends Exception
{
    public function __construct(string $message = 'internal.users.deactivation.errors.self')
    {
        parent::__construct($message);
    }
}
