<?php

namespace App\Exceptions;

use Exception;

class UserHasDataException extends Exception
{
    public function __construct(string $message = 'internal.users.errors.hasData')
    {
        parent::__construct($message);
    }
}
