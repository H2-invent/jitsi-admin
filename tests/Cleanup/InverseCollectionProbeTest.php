<?php

namespace App\Tests\Cleanup;

use App\Entity\RoomStatusParticipant;
use App\Service\Webhook\RoomWebhookService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Minimal regression probe for the inverse-collection bug in roomDestroyed().
 */
class InverseCollectionProbeTest extends KernelTestCase
{
    public function testDestroyReleasesParticipantCreatedViaSetRoomStatus(): void
    {
        self::bootKernel();
        $em  = self::getContainer()->get(EntityManagerInterface::class);
        $svc = self::getContainer()->get(RoomWebhookService::class);

        $created = [
            'event_name' => 'muc-room-created',
            'room_name'  => 'probe-inverse-1',
            'room_jid'   => 'probe-inverse-1@conference.probe.test',
            'created_at' => 1647337000,
            'is_breakout' => false,
        ];
        $destroyed = [
            'event_name'   => 'muc-room-destroyed',
            'room_name'    => 'probe-inverse-1',
            'room_jid'     => 'probe-inverse-1@conference.probe.test',
            'destroyed_at' => 1647337563,
            'is_breakout'  => false,
        ];

        $svc->startWebhook($created);

        $status = $em->getRepository(\App\Entity\RoomStatus::class)
            ->findOneBy(['jitsiRoomId' => 'probe-inverse-1@conference.probe.test']);
        self::assertNotNull($status);

        // exact shape the webhook and the tests use: persist the participant via setRoomStatus()
        $p = (new RoomStatusParticipant())
            ->setEnteredRoomAt(new \DateTimeImmutable())
            ->setInRoom(true)
            ->setParticipantId('probe-occupant@probe.test')
            ->setParticipantName('in der Konferenz')
            ->setRoomStatus($status);
        $em->persist($p);
        $em->flush();
        $pid = $p->getId();

        // sanity: the inverse collection is NOT the source of truth here
        $collectionSize = $status->getRoomStatusParticipants()->count();

        $svc->startWebhook($destroyed);

        $reloaded = $em->getRepository(RoomStatusParticipant::class)->find($pid);
        fwrite(
            STDERR,
            "\ninverse collection size: {$collectionSize}\ninRoom after destroy: "
            . var_export($reloaded?->getInRoom(), true)
            . "\nleftRoomAt after destroy: " . var_export($reloaded?->getLeftRoomAt() !== null, true) . "\n"
        );

        self::assertFalse($reloaded->getInRoom(), 'participant must be released by the destroy event');
        self::assertNotNull($reloaded->getLeftRoomAt());
    }
}
