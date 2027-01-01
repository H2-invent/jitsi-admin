<?php

declare(strict_types=1);

namespace App\Helper;

use App\Entity\Server;
use Symfony\Component\HttpFoundation\Request;

class BearerTokenAuthHelper
{
    /**
     * @note Matches these formats:
     * "Bearer Token"
     * "Bearer:Token"
     * where Token must not contain whitespace
     */
    private const string BEARER_TOKEN_REGEX = '/^Bearer[ :](?<token>\S+)$/';

    public function getBearerTokenFromRequest(Request $request): ?string
    {
        $authorizationHeader = $request->headers->get('Authorization');
        if ($authorizationHeader === null) {
            return null;
        }
        preg_match(self::BEARER_TOKEN_REGEX, $authorizationHeader, $matches);

        return $matches['token'] ?? null;
    }

    /**
     * Checks the bearer token against the api key of the server. A server without api key is never
     * accessible: a missing token (null) must not match a missing api key (null).
     */
    public function isAuthorizedForServer(Request $request, ?Server $server): bool
    {
        $apiKey = $server?->getApiKey();
        $token  = $this->getBearerTokenFromRequest($request);

        return $apiKey !== null && $apiKey !== '' && $token !== null && hash_equals($apiKey, $token);
    }
}