<?php

namespace App\Exceptions;

class InvalidSSLKeyExeption extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Invalid SSL key fetched from Livekit Server', 0, $previous);
    }

    public function customMessage(): void
    {
    }
}
