<?php

namespace App\Tests\Twig;

use App\Service\OnlineStatus\OnlineStatusService;
use App\Service\Websocket\WebsocketJwtService;
use App\Twig\WebsocketJwt;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class WebsocketJwtTest extends TestCase
{

    private const SECRET = 'test-secret-test-secret-test-secret-123';

    private function createExtension(string $mercureUrl = 'https://mercure.example.org/.well-known/mercure'): WebsocketJwt
    {
        $parameterBag = new ParameterBag([
            'WEBSOCKET_SECRET' => self::SECRET,
            'MERCURE_PUBLIC_URL' => $mercureUrl,
            'LAF_DEFAULT_ONLINE_STATUS' => 0,
        ]);
        $onlineStatusService = new OnlineStatusService($parameterBag);

        return new WebsocketJwt(new WebsocketJwtService($parameterBag, $onlineStatusService), $parameterBag);
    }

    public function testGetUrlforWebsocketReplacesHttpsWithWss(): void
    {
        $extension = $this->createExtension('https://mercure.example.org/.well-known/mercure');

        $this->assertSame('wss://mercure.example.org/.well-known/mercure', $extension->getUrlforWebsocket());
    }

    public function testGetUrlforWebsocketReplacesHttpWithWs(): void
    {
        $extension = $this->createExtension('http://mercure.example.org/.well-known/mercure');

        $this->assertSame('ws://mercure.example.org/.well-known/mercure', $extension->getUrlforWebsocket());
    }
}
