<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class TestNotificationControllerTest extends WebTestCase
{
    public function testIndexRequiresLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/room/test/notification');

        $this->assertResponseRedirects();
    }
}
