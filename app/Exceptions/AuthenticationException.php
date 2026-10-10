<?php

namespace App\Exceptions;

use Exception;

class AuthenticationException extends Exception
{
    public static function invalidCredentials(): self
    {
        return new self('The provided credentials are incorrect.');
    }

    public static function accountInactive(): self
    {
        return new self('Your account has been deactivated. Please contact the administrator.');
    }

    public static function accountNotFound(): self
    {
        return new self('No account found with those credentials.');
    }
}
