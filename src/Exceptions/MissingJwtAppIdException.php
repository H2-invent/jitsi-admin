<?php

namespace App\Exceptions;

class MissingJwtAppIdException extends \Exception
{
    public function __construct(string $serverUrl)
    {
        parent::__construct(
            sprintf('The server "%s" has no app id configured. A jwt can not be created for this server.', $serverUrl)
        );
    }
}
