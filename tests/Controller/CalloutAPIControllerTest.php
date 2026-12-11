<?php

namespace App\Tests\Controller;

use App\Entity\CallerId;
use App\Entity\CalloutSession;
use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CalloutAPIControllerTest extends WebTestCase
{
    private const VALID_HEADERS = ['HTTP_AUTHORIZATION' => 'Bearer 123456'];

    private function createCalloutSession(int $state): CalloutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'ldapUser@local.de']);
        $room = self::getContainer()->get(RoomsRepository::class)->findOneBy(['name' => 'This is a room with Lobby']);

        $callerId = new CallerId();
        $callerId->setCreatedAt(new \DateTimeImmutable())
            ->setRoom($room)
            ->setUser($user)
            ->setCallerId('987654321');
        $em->persist($callerId);

        $session = new CalloutSession();
        $session->setUser($user)
            ->setRoom($room)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setInvitedFrom($room->getModerator())
            ->setState($state)
            ->setUid('testsession' . uniqid())
            ->setLeftRetries(2);
        $em->persist($session);
        $em->flush();

        return $session;
    }

    public function testPoolsReturnEmptyCallList(): void
    {
        $client = static::createClient([], self::VALID_HEADERS);

        $client->request('GET', '/api/v1/call/out/');
        $this->assertResponseIsSuccessful();
        $this->assertJsonStringEqualsJsonString('{"calls":[]}', $client->getResponse()->getContent());

        $client->request('GET', '/api/v1/call/out/dial/');
        $this->assertResponseIsSuccessful();
        $this->assertJsonStringEqualsJsonString('{"calls":[]}', $client->getResponse()->getContent());

        $client->request('GET', '/api/v1/call/out/on_hold/');
        $this->assertResponseIsSuccessful();
        $this->assertJsonStringEqualsJsonString('{"calls":[]}', $client->getResponse()->getContent());
    }

    public function testSessionActionsReturnNotFoundForUnknownId(): void
    {
        $client = static::createClient([], self::VALID_HEADERS);

        $actions = ['dial', 'ringing', 'refuse', 'error', 'unreachable', 'timeout', 'later', 'occupied', 'back'];
        foreach ($actions as $action) {
            $client->request('GET', '/api/v1/call/out/' . $action . '/unknown-id');
            $this->assertResponseIsSuccessful();
            $this->assertJsonStringEqualsJsonString(
                '{"error":true,"reason":"NO_SESSION_ID_FOUND"}',
                $client->getResponse()->getContent(),
                'Action ' . $action . ' should report a missing session'
            );
        }
    }

    public function testOccupiedSetsSessionOnHold(): void
    {
        $client = static::createClient([], self::VALID_HEADERS);
        $session = $this->createCalloutSession(CalloutSession::$INITIATED);

        $client->request('GET', '/api/v1/call/out/dial/' . $session->getUid());
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/api/v1/call/out/occupied/' . $session->getUid());
        $this->assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame('ON_HOLD', $data['status']);
        $this->assertSame('987654321', $data['pin']);
    }
}
