<?php
declare(strict_types=1);

namespace App\Service\Livekit;

use App\Entity\Server;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use JsonException;
use TypeError;
use UnexpectedValueException;

class LivekitJwtService
{
    /**
     * @return array<string, mixed>|null
     */
    public function getDecryptedJwt(string $jwt, Server $server): ?array
    {
        $secret = $server->getAppSecret();

        try {
            $jwtDecoded = JWT::decode($jwt, new Key($secret, 'HS256'));
            // little hack to create array from deeply nested stdClass
            $jwtArray = json_decode(json_encode($jwtDecoded, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException | UnexpectedValueException | DomainException | InvalidArgumentException | TypeError) {
            // also covers expired tokens and tokens which are not valid yet
            return null;
        }

        return $jwtArray;
    }
}
