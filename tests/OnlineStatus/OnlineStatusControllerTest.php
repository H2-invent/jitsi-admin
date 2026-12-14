<?php

namespace App\Tests\OnlineStatus;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class OnlineStatusControllerTest extends WebTestCase
{
    public function testgoOnline(): void
    {
        $client = $this->loggedInClient();
        $client->request('POST', '/room/online/status', ['status' => 1, '_token' => $this->csrfToken($client)]);
        $this->assertResponseIsSuccessful();
        self::assertEquals(json_encode(['error' => false, 'status' => 1]), $client->getResponse()->getContent());
        self::assertEquals(1, $this->persistedStatusOfTestUser());
    }

    public function testgoOfline(): void
    {
        $client = $this->loggedInClient();
        $client->request('POST', '/room/online/status', ['status' => 0, '_token' => $this->csrfToken($client)]);
        $this->assertResponseIsSuccessful();
        self::assertEquals(json_encode(['error' => false, 'status' => 0]), $client->getResponse()->getContent());
        self::assertEquals(0, $this->persistedStatusOfTestUser());
    }

    public function testRejectsAStatusOutsideTheTwoPersistedStates(): void
    {
        $client = $this->loggedInClient();
        $client->request('POST', '/room/online/status', ['status' => 2, '_token' => $this->csrfToken($client)]);
        self::assertResponseStatusCodeSame(400);
        self::assertEquals(json_encode(['error' => true]), $client->getResponse()->getContent());
    }

    public function testRejectsARequestWithoutToken(): void
    {
        $client = $this->loggedInClient();
        $client->request('POST', '/room/online/status', ['status' => 0]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testRejectsARequestWithAForeignToken(): void
    {
        $client = $this->loggedInClient();
        $client->request('POST', '/room/online/status', ['status' => 0, '_token' => 'not-the-token']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testStatusCannotBeChangedByAGet(): void
    {
        $client = $this->loggedInClient();
        $client->request('GET', '/room/online/status?status=0');
        self::assertResponseStatusCodeSame(405);
    }

    private function loggedInClient(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(
            self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'test@local.de'])
        );

        return $client;
    }

    /**
     * Reads the value from the database: the request runs in its own entity manager, so an
     * entity loaded here before the request would report the stale value.
     */
    private function persistedStatusOfTestUser(): ?int
    {
        return self::getContainer()->get(UserRepository::class)
            ->findOneBy(['email' => 'test@local.de'])
            ->getOnlineStatus();
    }

    /**
     * The profile menu renders the token into the dropdown, so reading it from the page keeps
     * the test on the same path the browser takes and proves the template forwards it.
     */
    private function csrfToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/room/dashboard');
        $token = $crawler->filter('.changeStatus')->first()->attr('data-token');
        self::assertNotNull($token);

        return $token;
    }
}
