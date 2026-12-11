<?php

namespace App\Tests\Deputy;

use App\Entity\Deputy;
use App\Entity\Rooms;
use App\Entity\Server;
use App\Entity\User;
use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Scheduled and persistent conferences of the moderator stay hidden from his deputies unless he
 * opened them for that deputy.
 */
class DeputyOpenRoomRepositoryTest extends KernelTestCase
{
    public function testOpenedScheduledRoomIsListedForTheReleasedDeputy(): void
    {
        $kernel = self::bootKernel();
        self::assertSame('test', $kernel->getEnvironment());
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $userRepo = $this->getContainer()->get(UserRepository::class);

        $moderator = $userRepo->findOneBy(['email' => 'test@local.de']);
        $deputy = $userRepo->findOneBy(['email' => 'test@local2.de']);
        $otherDeputy = $userRepo->findOneBy(['email' => 'test@local3.de']);
        self::assertNotNull($moderator);
        self::assertNotNull($deputy);
        self::assertNotNull($otherDeputy);

        $released = $this->createRoom($em, 'Opened scheduled conference', $moderator, true, false);
        $released->addAllowedDeputy($this->getDeputyRelation($em, $moderator, $deputy));
        $this->createRoom($em, 'Closed scheduled conference', $moderator, true, false);
        $this->getDeputyRelation($em, $moderator, $otherDeputy);
        $em->flush();

        $names = $this->roomNames($roomRepo->getMyScheduledRooms($deputy));
        self::assertContains('Opened scheduled conference', $names);
        self::assertNotContains('Closed scheduled conference', $names, 'A private conference without release stays hidden');

        $otherNames = $this->roomNames($roomRepo->getMyScheduledRooms($otherDeputy));
        self::assertNotContains('Opened scheduled conference', $otherNames, 'Only the released deputy sees the conference');
    }

    public function testOpenedPersistentRoomIsListedForTheReleasedDeputy(): void
    {
        $kernel = self::bootKernel();
        self::assertSame('test', $kernel->getEnvironment());
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $userRepo = $this->getContainer()->get(UserRepository::class);

        $moderator = $userRepo->findOneBy(['email' => 'test@local.de']);
        $deputy = $userRepo->findOneBy(['email' => 'test@local2.de']);
        $otherDeputy = $userRepo->findOneBy(['email' => 'test@local3.de']);
        self::assertNotNull($moderator);
        self::assertNotNull($deputy);
        self::assertNotNull($otherDeputy);

        $released = $this->createRoom($em, 'Opened persistent conference', $moderator, false, true);
        $released->addAllowedDeputy($this->getDeputyRelation($em, $moderator, $deputy));
        $this->createRoom($em, 'Closed persistent conference', $moderator, false, true);
        $this->getDeputyRelation($em, $moderator, $otherDeputy);
        $em->flush();

        $names = $this->roomNames($roomRepo->getMyPersistantRooms($deputy, 0));
        self::assertContains('Opened persistent conference', $names);
        self::assertNotContains('Closed persistent conference', $names, 'A private conference without release stays hidden');

        $otherNames = $this->roomNames($roomRepo->getMyPersistantRooms($otherDeputy, 0));
        self::assertNotContains('Opened persistent conference', $otherNames, 'Only the released deputy sees the conference');
    }

    /**
     * @param Rooms[] $rooms
     * @return string[]
     */
    private function roomNames(array $rooms): array
    {
        return array_map(static fn (Rooms $room) => $room->getName(), $rooms);
    }

    private function getDeputyRelation(EntityManagerInterface $em, User $manager, User $deputy): Deputy
    {
        $relation = $em->getRepository(Deputy::class)->findOneBy([
            'manager' => $manager,
            'deputy' => $deputy,
        ]);
        if ($relation === null) {
            $relation = new Deputy();
            $relation->setManager($manager)
                ->setDeputy($deputy)
                ->setIsFromLdap(false)
                ->setCreatedAt(new \DateTimeImmutable());
            $em->persist($relation);
        }

        return $relation;
    }

    /**
     * A conference the moderator created himself: creator and moderator are the same user, so it is
     * private for his deputies.
     */
    private function createRoom(
        EntityManagerInterface $em,
        string $name,
        User $moderator,
        bool $scheduled,
        bool $persistant
    ): Rooms {
        $server = $em->getRepository(Server::class)->findOneBy(['serverName' => 'Server without License']);
        self::assertNotNull($server);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $room = new Rooms();
        $room->setTimeZone('UTC');
        $room->setStart($now->modify('+1 day'));
        $room->setEnddate($now->modify('+2 day'));
        $room->setName($name);
        $room->setUid('uid-' . md5(uniqid($name, true)));
        $room->setUidReal(md5(uniqid($name, true)));
        $room->setSequence(0);
        $room->setDuration(60);
        $room->setAgenda('Agenda of ' . $name);
        $room->setScheduleMeeting($scheduled);
        $room->setPersistantRoom($persistant);
        $room->setServer($server);
        $room->setModerator($moderator);
        $room->setCreator($moderator);
        $room->addUser($moderator);
        $em->persist($room);

        return $room;
    }
}
