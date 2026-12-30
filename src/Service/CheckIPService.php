<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\IpUtils;

class CheckIPService
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isIPInRange(string $ipToCheck, ?string $ipRange): bool
    {
        $this->logger->info($ipToCheck);
        if (!$ipRange) {
            return true;
        }

        // IpUtils supports single addresses and CIDR ranges for IPv4 and IPv6 and ignores invalid ranges.
        $ranges = array_filter(array_map('trim', explode(',', $ipRange)), static fn(string $range): bool => $range !== '');
        if (IpUtils::checkIp($ipToCheck, $ranges)) {
            return true;
        }

        $this->logger->error('blocked IP found', ['ip' => $ipToCheck]);

        return false;
    }

}