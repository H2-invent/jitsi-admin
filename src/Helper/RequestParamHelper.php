<?php

declare(strict_types=1);

namespace App\Helper;

use Symfony\Component\HttpFoundation\Request;

/**
 * Reads a parameter that a legacy API endpoint may receive either as a query
 * parameter or in the request body (form). Mirrors the query-before-body order
 * of the deprecated Request::get(); use only where both sources are real.
 */
class RequestParamHelper
{
    public static function getString(Request $request, string $key, string $default = ''): string
    {
        return $request->query->has($key)
            ? $request->query->getString($key, $default)
            : $request->request->getString($key, $default);
    }

    public static function getInt(Request $request, string $key, int $default = 0): int
    {
        return $request->query->has($key)
            ? $request->query->getInt($key, $default)
            : $request->request->getInt($key, $default);
    }

    public static function getBoolean(Request $request, string $key, bool $default = false): bool
    {
        return $request->query->has($key)
            ? $request->query->getBoolean($key, $default)
            : $request->request->getBoolean($key, $default);
    }

    public static function getFloat(Request $request, string $key, float $default = 0.0): float
    {
        return (float) ($request->query->has($key)
            ? $request->query->get($key, $default)
            : $request->request->get($key, $default));
    }
}
