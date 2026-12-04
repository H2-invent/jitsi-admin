<?php

namespace App\Tests\Controller;

use App\Entity\PredefinedLobbyMessages;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SendMessageToLobbyWaitingUserControllerTest extends WebTestCase
{
    private function getActiveMessageId(): int
    {
        $message = self::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(PredefinedLobbyMessages::class)
            ->findOneBy(['active' => true]);
        return $message->getId();
    }

    public function testIndexWithUnknownWaitingUserReturnsError(): void
    {
        $client = static::createClient();
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'test@local.de']);
        $client->loginUser($user);

        $client->request(
            'POST',
            '/room/lobby/message/send',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['uid' => 'unknown-uid', 'message' => $this->getActiveMessageId()])
        );

        $this->assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertTrue($data['error']);
    }
}
