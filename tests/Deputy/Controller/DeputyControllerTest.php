<?php

namespace App\Tests\Deputy\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DeputyControllerTest extends WebTestCase
{
    public function testUserIsInAdressbook(): void
    {
        $client = static::createClient();
        $userRepo = self::getContainer()->get(UserRepository::class);
        $master = $userRepo->findOneBy(['email' => 'test@local.de']);
        $deputy = $userRepo->findOneBy(['email' => 'test@local2.de']);
        $client->loginUser($master);
        $crawler = $client->request('GET', '/room/dashboard');
        self::assertEquals(0, $crawler->filter('.isDeputy')->count());
        $this->toggle($client, $deputy);
        self::assertResponseRedirects('/room/dashboard');
        $crawler = $client->request('GET', '/room/dashboard');
        self::assertEquals(1, $crawler->filter('.isDeputy')->count());
        self::assertEquals(1, $crawler->filter('.snackbar:contains("Vertreter erfolgreich hinzugefügt.")')->count());
        $this->toggle($client, $deputy);
        self::assertResponseRedirects('/room/dashboard');
        $crawler = $client->request('GET', '/room/dashboard');
        self::assertEquals(0, $crawler->filter('.isDeputy')->count());
        self::assertEquals(1, $crawler->filter('.snackbar:contains("Vertreter erfolgreich entfernt.")')->count());
    }
    public function testNotInAdressook(): void
    {
        $client = static::createClient();
        $userRepo = self::getContainer()->get(UserRepository::class);
        $master = $userRepo->findOneBy(['email' => 'test@local.de']);
        $deputy = $userRepo->findOneBy(['email' => 'test@local4.de']);
        $client->loginUser($master);
        $crawler = $client->request('GET', '/room/dashboard');
        self::assertEquals(0, $crawler->filter('.isDeputy')->count());
        $this->toggle($client, $deputy);
        self::assertResponseRedirects('/room/dashboard');
        $crawler = $client->request('GET', '/room/dashboard');
        self::assertEquals(0, $crawler->filter('.isDeputy')->count());
        self::assertEquals(1, $crawler->filter('.snackbar:contains("Diese Aktion ist nicht erlaubt.")')->count());
    }

    public function testToggleRequiresACsrfToken(): void
    {
        $client = static::createClient();
        $userRepo = self::getContainer()->get(UserRepository::class);
        $master = $userRepo->findOneBy(['email' => 'test@local.de']);
        $deputy = $userRepo->findOneBy(['email' => 'test@local2.de']);
        $client->loginUser($master);
        $client->request('GET', '/room/dashboard');

        $client->request('POST', '/room/deputy/toggle/' . $deputy->getUid());
        self::assertResponseRedirects('/room/dashboard');
        $crawler = $client->followRedirect();
        self::assertEquals(0, $crawler->filter('.isDeputy')->count());
        self::assertEquals(1, $crawler->filter('.snackbar:contains("Diese Aktion ist nicht erlaubt.")')->count());

        $client->request('GET', '/room/deputy/toggle/' . $deputy->getUid());
        self::assertResponseStatusCodeSame(405);
    }

    /**
     * The toggle is a state changing POST route with a CSRF token. The token is read from the rendered
     * address book, exactly like the browser takes it from the link.
     */
    private function toggle(KernelBrowser $client, User $deputy): void
    {
        $token = $client->request('GET', '/room/dashboard')->filter('[data-token]')->first()->attr('data-token');
        self::assertNotNull($token);
        $client->request('POST', '/room/deputy/toggle/' . $deputy->getUid(), ['_token' => $token]);
    }
}
