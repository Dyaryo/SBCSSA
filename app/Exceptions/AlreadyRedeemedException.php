<?php

namespace App\Exceptions;

use RuntimeException;

class AlreadyRedeemedException extends RuntimeException
{
    public function __construct(string $message = 'This slip has already been redeemed.')
    {
        parent::__construct($message);
    }
}
