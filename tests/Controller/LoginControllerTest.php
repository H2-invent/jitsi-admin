<?php

namespace App\Tests\Controller;

use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[AllowMockObjectsWithoutExpectations]
class LoginControllerTest extends WebTestCase
{
    public function testLogoutRedirectsToKeycloak(): void
    {
        $client = static::createClient();
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'test@local.de']);
        $client->loginUser($user);

        $client->request('GET', '/room/logout_keycloak');

        $this->assertTrue($client->getResponse()->isRedirect());
        $this->assertStringContainsString('logout', $client->getResponse()->headers->get('Location'));
    }
}
