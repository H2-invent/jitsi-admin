<?php

namespace App\Tests\Join;

use App\Entity\Rooms;
use App\Entity\User;
use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use App\Service\JoinUrlGeneratorService;
use App\Service\RoomService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Participants open the personal link from the invitation mail (/join/{slug}?data=...). The link already
 * carries uid and email, so the controller has no snack message when the form is submitted.
 */
class JoinViaInvitationLinkTest extends WebTestCase
{
    public function testGuestJoinsJitsiRoomViaInvitationLink(): void
    {
        $client = static::createClient();
        $this->submitInvitationLink($client, 'test@local3.de', false);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'TestMeeting: 1');
    }

    public function testGuestJoinsLiveKitRoomViaInvitationLink(): void
    {
        $client = static::createClient();
        $this->submitInvitationLink($client, 'test@local3.de', true);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'TestMeeting: 1');
    }

    public function testRegisteredUserIsRedirectedViaInvitationLink(): void
    {
        $client = static::createClient();
        $room = $this->submitInvitationLink($client, 'test@local2.de', false);

        self::assertResponseRedirects('/room/join/b/' . $room->getId());
    }

    public function testUnknownParticipantGetsErrorMessage(): void
    {
        $client = static::createClient();
        $this->submitInvitationLink($client, 'test@local3.de', false, 'unknown@local.de');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('nicht in der Teilnehmendenliste', (string) $client->getResponse()->getContent());
    }

    private function submitInvitationLink(KernelBrowser $client, string $email, bool $liveKit, ?string $submittedEmail = null): Rooms
    {
        $room = self::getContainer()->get(RoomsRepository::class)->findOneBy(['name' => 'TestMeeting: 1']);
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(Rooms::class, $room);
        self::assertInstanceOf(User::class, $user);

        if ($liveKit) {
            $room->getServer()->setLiveKitServer(true);
            self::getContainer()->get(EntityManagerInterface::class)->flush();

            // Do not fetch the public key of the LiveKit middleware over the network.
            $client->disableReboot();
            self::getContainer()->get(CacheInterface::class)->delete('livekit_public_key_' . $room->getServer()->getId());
            self::getContainer()->get(RoomService::class)->setHttpClient(new MockHttpClient(new MockResponse($this->createPublicKey())));
        }

        $url = self::getContainer()->get(JoinUrlGeneratorService::class)->generateUrl($room, $user);
        $crawler = $client->request('GET', $url);
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Beitreten')->form();
        if (!$liveKit) {
            $form['join_view[name]'] = 'Test User 123';
        }
        if ($submittedEmail !== null) {
            $form['join_view[email]'] = $submittedEmail;
        }
        $client->submit($form);

        return $room;
    }

    private function createPublicKey(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertNotFalse($details);

        return $details['key'];
    }
}
