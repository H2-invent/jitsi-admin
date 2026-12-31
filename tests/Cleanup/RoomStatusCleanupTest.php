<?php

namespace App\Tests\Cleanup;

use App\Command\RoomStatusCleanupCommand;
use App\Entity\Rooms;
use App\Entity\RoomStatus;
use App\Entity\RoomStatusParticipant;
use App\Entity\Server;
use App\Entity\User;
use App\Repository\RoomStatusRepository;
use App\Service\Webhook\RoomStatusCleanupService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Covers the safety net for room statuses that were never closed by a lost Jitsi event sync.
 */
class RoomStatusCleanupTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private RoomStatusCleanupService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em      = self::getContainer()->get(EntityManagerInterface::class);
        $this->service = self::getContainer()->get(RoomStatusCleanupService::class);
    }

    private function getRepository(): RoomStatusRepository
    {
        /** @var RoomStatusRepository $repository */
        $repository = $this->em->getRepository(RoomStatus::class);

        return $repository;
    }

    private function createServer(): Server
    {
        $server = (new Server())
            ->setServerName('cleanup-test-' . uniqid())
            ->setUrl('cleanup-test-' . uniqid() . '.de')
            ->setSlug('cleanup-test-' . uniqid())
            ->setAppId('appId')
            ->setAppSecret('appSecret')
            ->setJwtModeratorPosition(1)
            ->setLiveKitServer(false);
        $this->em->persist($server);

        return $server;
    }

    private function createRoom(
        Server $server,
        string $name,
        ?\DateTimeImmutable $endDateUtc,
        bool $persistant = false,
        ?string $uid = null,
    ): Rooms {
        $user = (new User())->setEmail(uniqid() . '@cleanup.test');
        $room = (new Rooms())
            ->setName($name)
            ->setServer($server)
            ->setModerator($user)
            ->setUid($uid ?? uniqid())
            ->setUidReal(uniqid())
            ->setPersistantRoom($persistant)
            ->setSequence(0)
            ->setDuration(60)
            ->setOnlyRegisteredUsers(false);
        if ($endDateUtc !== null) {
            $room->setStart($endDateUtc->modify('-60 minutes'));
            $room->setEnddate($endDateUtc);
            $room->setStartUtc($endDateUtc->modify('-60 minutes'));
            $room->setEndDateUtc($endDateUtc);
        }
        $this->em->persist($user);
        $this->em->persist($room);

        return $room;
    }

    private function createRoomStatus(Rooms $room, ?\DateTimeImmutable $roomCreatedAt = null): RoomStatus
    {
        $status = (new RoomStatus())
            ->setCreated(true)
            ->setRoom($room)
            ->setJitsiRoomId($room->getUid() . '@conference.cleanup.test')
            ->setCreatedAt(new \DateTimeImmutable())
            ->setUpdatedAt(new \DateTimeImmutable())
            ->setRoomCreatedAt($roomCreatedAt ?? new \DateTimeImmutable());
        $this->em->persist($status);

        return $status;
    }

    private function addParticipant(
        RoomStatus $status,
        bool $inRoom,
        string $name = 'Teilnehmer',
    ): RoomStatusParticipant {
        $participant = (new RoomStatusParticipant())
            ->setEnteredRoomAt(new \DateTimeImmutable('-2 hours'))
            ->setInRoom($inRoom)
            ->setParticipantId(uniqid())
            ->setParticipantName($name)
            ->setRoomStatus($status);
        $this->em->persist($participant);

        return $participant;
    }

    public function testRoomThatIsOverForLongerThanTheGracePeriodIsClosedIncludingItsParticipants(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom(
            $server,
            'Cleanup stale room',
            new \DateTimeImmutable('-3 days'),
            false,
            'cleanup-stale-room'
        );
        $status = $this->createRoomStatus($room, new \DateTimeImmutable('-3 days'));
        $stuck  = $this->addParticipant($status, true, 'in der Konferenz');
        $left   = $this->addParticipant($status, false, 'schon raus');
        $this->em->flush();

        $result = $this->service->cleanup(graceMinutes: 1440, dryRun: false);

        $this->assertArrayContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertFalse($result->isDryRun());
        $this->assertTrue($status->getDestroyed());
        $this->assertNotNull($status->getDestroyedAt());
        $stuckAfterCleanup = $this->em->find(RoomStatusParticipant::class, $stuck->getId());
        $this->assertInstanceOf(RoomStatusParticipant::class, $stuckAfterCleanup);
        $this->assertFalse($stuckAfterCleanup->getInRoom());
        $this->assertNotNull($stuckAfterCleanup->getLeftRoomAt());
        $this->assertFalse($left->getInRoom());
        $this->assertNull($left->getLeftRoomAt(), 'an already left participant must not be touched');
        $this->assertSame([], $this->getRepository()->findStaleOpenStatuses(new \DateTimeImmutable('-1440 minutes')));
    }

    public function testRoomStillRunningIsNotClosed(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom(
            $server,
            'Cleanup running room',
            new \DateTimeImmutable('+1 hour'),
            false,
            'cleanup-running-room'
        );
        $status = $this->createRoomStatus($room);
        $this->addParticipant($status, true);
        $this->em->flush();

        $result = $this->service->cleanup(graceMinutes: 1440, dryRun: false);

        $this->assertArrayNotContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertNull($status->getDestroyed());
    }

    public function testRoomThatIsOverButStillInsideTheGracePeriodIsNotClosed(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom(
            $server,
            'Cleanup grace room',
            new \DateTimeImmutable('-10 minutes'),
            false,
            'cleanup-grace-room'
        );
        $status = $this->createRoomStatus($room);
        $this->addParticipant($status, true);
        $this->em->flush();

        $result = $this->service->cleanup(graceMinutes: 1440, dryRun: false);

        $this->assertArrayNotContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertNull($status->getDestroyed());
    }

    public function testDryRunReportsWithoutChangingAnything(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom(
            $server,
            'Cleanup dry run room',
            new \DateTimeImmutable('-3 days'),
            false,
            'cleanup-dry-run-room'
        );
        $status = $this->createRoomStatus($room, new \DateTimeImmutable('-3 days'));
        $stuck  = $this->addParticipant($status, true);
        $this->em->flush();

        $result = $this->service->cleanup(graceMinutes: 1440, dryRun: true);

        $this->assertTrue($result->isDryRun());
        $this->assertArrayContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertNull($status->getDestroyed());
        $this->assertTrue($stuck->getInRoom());
        $this->assertNull($stuck->getLeftRoomAt());
    }

    public function testPersistantRoomWithoutEndDateIsOnlyClosedWhenConfigured(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom($server, 'Cleanup persistant room', null, true, 'cleanup-persistant-room');
        $status = $this->createRoomStatus($room, new \DateTimeImmutable('-3 days'));
        $this->em->flush();

        $result = $this->service->cleanup(graceMinutes: 1440, includeRoomsWithoutEndDate: false, dryRun: false);
        $this->assertArrayNotContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertNull($status->getDestroyed());

        $result = $this->service->cleanup(graceMinutes: 1440, includeRoomsWithoutEndDate: true, dryRun: false);
        $this->assertArrayContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertTrue($status->getDestroyed());
    }

    public function testPersistantRoomWithoutEndDateWithParticipantInRoomIsNeverClosed(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom(
            $server,
            'Cleanup persistant room active',
            null,
            true,
            'cleanup-persistant-room-active'
        );
        $status = $this->createRoomStatus($room, new \DateTimeImmutable('-3 days'));
        $this->addParticipant($status, true);
        $this->em->flush();

        $result = $this->service->cleanup(graceMinutes: 1440, includeRoomsWithoutEndDate: true, dryRun: false);

        $this->assertArrayNotContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertNull($status->getDestroyed());
    }

    public function testRoomUidRestrictsTheCleanupAndIgnoresTheTimeLimits(): void
    {
        $server  = $this->createServer();
        $wanted  = $this->createRoom(
            $server,
            'Cleanup by uid',
            new \DateTimeImmutable('+1 hour'),
            false,
            'cleanup-by-uid-wanted'
        );
        $other   = $this->createRoom(
            $server,
            'Cleanup by uid other',
            new \DateTimeImmutable('-3 days'),
            false,
            'cleanup-by-uid-other'
        );
        $status  = $this->createRoomStatus($wanted);
        $otherStatus = $this->createRoomStatus($other, new \DateTimeImmutable('-3 days'));
        $this->em->flush();

        $result = $this->service->cleanup(graceMinutes: 1440, dryRun: false, roomUid: 'cleanup-by-uid-wanted');

        $this->assertArrayContainsStatus($status, $result->getClosedRoomStatuses());
        $this->assertArrayNotContainsStatus($otherStatus, $result->getClosedRoomStatuses());
        $this->assertTrue($status->getDestroyed());
        $this->assertNull($otherStatus->getDestroyed());
    }

    public function testCommandDoesNotChangeAnythingInDryRunByIdDefault(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom(
            $server,
            'Cleanup command dry run',
            new \DateTimeImmutable('-3 days'),
            false,
            'cleanup-command-dry-run'
        );
        $status = $this->createRoomStatus($room, new \DateTimeImmutable('-3 days'));
        $this->em->flush();

        $tester = $this->createCommandTester();
        $tester->execute(['--grace-minutes' => '1440']);

        $this->assertStringContainsString('would be closed', $tester->getDisplay());
        $this->assertNull($status->getDestroyed());
    }

    public function testCommandClosesWithExecute(): void
    {
        $server = $this->createServer();
        $room   = $this->createRoom(
            $server,
            'Cleanup command execute',
            new \DateTimeImmutable('-3 days'),
            false,
            'cleanup-command-execute'
        );
        $status = $this->createRoomStatus($room, new \DateTimeImmutable('-3 days'));
        $stuck  = $this->addParticipant($status, true);
        $this->em->flush();

        $tester = $this->createCommandTester();
        $tester->execute(['--grace-minutes' => '1440', '--execute' => true]);

        $this->assertStringContainsString('room status(es) closed', $tester->getDisplay());
        $this->assertTrue($status->getDestroyed());
        $stuckAfterCleanup = $this->em->find(RoomStatusParticipant::class, $stuck->getId());
        $this->assertInstanceOf(RoomStatusParticipant::class, $stuckAfterCleanup);
        $this->assertFalse($stuckAfterCleanup->getInRoom());
    }

    private function createCommandTester(): CommandTester
    {
        $application = new Application(self::$kernel);

        return new CommandTester($application->find(RoomStatusCleanupCommand::getDefaultName()));
    }

    /**
     * @param RoomStatus[] $statuses
     */
    private function assertArrayContainsStatus(RoomStatus $expected, array $statuses): void
    {
        $this->assertContains(
            $expected->getId(),
            array_map(static fn(RoomStatus $status) => $status->getId(), $statuses),
            'the status was not part of the cleanup result'
        );
    }

    /**
     * @param RoomStatus[] $statuses
     */
    private function assertArrayNotContainsStatus(RoomStatus $expected, array $statuses): void
    {
        $this->assertNotContains(
            $expected->getId(),
            array_map(static fn(RoomStatus $status) => $status->getId(), $statuses),
            'the status should not have been part of the cleanup result'
        );
    }
}
