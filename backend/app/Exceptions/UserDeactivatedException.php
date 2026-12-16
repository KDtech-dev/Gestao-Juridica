<?php

namespace App\Exceptions;

use Exception;

class UserDeactivatedException extends Exception
{
    public function __construct(string $message = 'internal.users.deactivation.errors.inactive')
    {
        parent::__construct($message);
    }
}
