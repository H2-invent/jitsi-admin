<?php

namespace App\Tests\Utils;

use App\Entity\Deputy;
use App\Entity\Rooms;
use App\Entity\User;
use App\UtilsHelper;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class UtilsHelperTest extends KernelTestCase
{
    public function testIsAllowedToOrganiser(): void
    {
        $deputy = new User();
        $deputy->setFirstName('debuty1');
        $deputy2 = new User();
        $deputy2->setFirstName('deputy2');
        $manager = new User();
        $manager->setFirstName('manager');
        $depElement1 = new Deputy();
        $depElement1->setManager($manager)
            ->setDeputy($deputy)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setIsFromLdap(false);
        $manager->addManagerElement($depElement1);
        $deputy->addDeputiesElement($depElement1);

        $room = new Rooms();

        $room->setModerator($deputy)   //creator is organiser
        ->setCreator($deputy);   //creator is organiser
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($deputy, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($manager, $room));

        $room->setModerator($manager);  //manager is organiser

        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($deputy, $room));
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($manager, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($deputy2, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom(null, $room));

        $room->setCreator($manager);    //manager is creator too --> private room

        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($deputy, $room));
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($manager, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($deputy2, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom(null, $room));

        $room->setCreator($deputy);//creator is deputy

        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($deputy, $room));
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($manager, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($deputy2, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom(null, $room));

        $depElement2 = new Deputy();
        $depElement2->setManager($manager)
            ->setDeputy($deputy2)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setIsFromLdap(false);
        $manager->addManagerElement($depElement2);
        $deputy2->addDeputiesElement($depElement2);

        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($deputy, $room));
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($manager, $room));
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($deputy2, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom(null, $room));


        $manager->removeManagerElement($depElement1);
        $deputy->removeDeputiesElement($depElement1);
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($deputy, $room));
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($manager, $room));
        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($deputy2, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom(null, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($deputy, null));
    }

    public function testRoomIsReadonly(): void
    {
        $deputy = new User();
        $deputy->setFirstName('debuty1');
        $deputy2 = new User();
        $deputy2->setFirstName('deputy2');
        $manager = new User();
        $manager->setFirstName('manager');
        $room = new Rooms();
        $room->setModerator($deputy)
            ->setCreator($deputy);

        $depElement1 = new Deputy();
        $depElement1->setManager($manager)
            ->setDeputy($deputy)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setIsFromLdap(false);
        $manager->addManagerElement($depElement1);
        $deputy->addDeputiesElement($depElement1);

        self::assertFalse(UtilsHelper::isRoomReadOnly($room, $deputy));
        self::assertTrue(UtilsHelper::isRoomReadOnly($room, $manager));
        $room->setModerator($manager);
        self::assertFalse(UtilsHelper::isRoomReadOnly($room, $deputy));
        self::assertFalse(UtilsHelper::isRoomReadOnly($room, $manager));
        self::assertTrue(UtilsHelper::isRoomReadOnly($room, $deputy2));

        $depElement2 = new Deputy();
        $depElement2->setManager($manager)
            ->setDeputy($deputy2)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setIsFromLdap(false);
        $manager->addManagerElement($depElement2);
        $deputy2->addDeputiesElement($depElement2);

        self::assertFalse(UtilsHelper::isRoomReadOnly($room, $deputy2));
        $manager->removeManagerElement($depElement1);
        $deputy->removeDeputiesElement($depElement1);
        self::assertFalse(UtilsHelper::isRoomReadOnly($room, $deputy2));

        $manager->removeManagerElement($depElement2);
        $deputy2->removeDeputiesElement($depElement2);
        self::assertTrue(UtilsHelper::isRoomReadOnly($room, $deputy2));
    }

    public function testIsDeputyOf(): void
    {
        $manager = new User();
        $manager->setFirstName('manager');
        $otherManager = new User();
        $otherManager->setFirstName('otherManager');
        $deputy = new User();
        $deputy->setFirstName('deputy');
        $otherDeputy = new User();
        $otherDeputy->setFirstName('otherDeputy');

        self::assertFalse(UtilsHelper::isDeputyOf($deputy, $manager), 'A manager without deputies has no deputy');
        self::assertFalse(UtilsHelper::isDeputyOf($deputy, null), 'Without a manager nobody is a deputy');

        $depElement = $this->addDeputyRelation($manager, $deputy);
        $this->addDeputyRelation($otherManager, $otherDeputy);

        self::assertTrue(UtilsHelper::isDeputyOf($deputy, $manager));
        self::assertFalse(UtilsHelper::isDeputyOf($manager, $manager), 'The manager is not his own deputy');
        self::assertFalse(UtilsHelper::isDeputyOf($manager, $deputy), 'The relation is not symmetric');
        self::assertFalse(UtilsHelper::isDeputyOf($otherDeputy, $manager), 'Only the deputies of that manager count');
        self::assertFalse(UtilsHelper::isDeputyOf($deputy, $otherManager));

        $manager->removeManagerElement($depElement);
        $deputy->removeDeputiesElement($depElement);

        self::assertFalse(UtilsHelper::isDeputyOf($deputy, $manager), 'A removed deputy loses the rights');
    }

    public function testIsAllowedToOrganizeRoomWithModeratorWithoutDeputies(): void
    {
        $stranger = new User();
        $stranger->setFirstName('stranger');
        $moderator = new User();
        $moderator->setFirstName('moderator');

        $room = new Rooms();
        $room->setModerator($moderator)
            ->setCreator($moderator);

        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($moderator, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($stranger, $room));

        $room->setCreator($stranger);   //creator is not a deputy of the moderator

        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($moderator, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($stranger, $room));

        $room->setCreator(null);    //creator is unknown

        self::assertTrue(UtilsHelper::isAllowedToOrganizeRoom($moderator, $room));
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($stranger, $room));
    }

    public function testIsAllowedToOrganizeRoomWithoutModerator(): void
    {
        $manager = new User();
        $manager->setFirstName('manager');
        $deputy = new User();
        $deputy->setFirstName('deputy');
        $this->addDeputyRelation($manager, $deputy);

        $room = new Rooms();
        $room->setCreator($deputy);

        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($deputy, $room), 'Without moderator a deputy has no rights');
        self::assertFalse(UtilsHelper::isAllowedToOrganizeRoom($manager, $room));
    }

    public function testIsRoomReadonlyWithoutDeputyRelationAndForParticipants(): void
    {
        $moderator = new User();
        $moderator->setFirstName('moderator');
        $participant = new User();
        $participant->setFirstName('participant');
        $stranger = new User();
        $stranger->setFirstName('stranger');

        $room = new Rooms();
        $room->setModerator($moderator)
            ->setCreator($moderator);
        $room->addUser($participant);

        self::assertFalse(UtilsHelper::isRoomReadOnly($room, $moderator));
        self::assertFalse(UtilsHelper::isRoomReadOnly($room, $participant), 'A participant sees the conference');
        self::assertTrue(UtilsHelper::isRoomReadOnly($room, $stranger));

        $room->setModerator(null);

        self::assertTrue(UtilsHelper::isRoomReadOnly($room, $stranger));
        self::assertTrue(UtilsHelper::isRoomReadOnly($room, $moderator), 'Without a moderator nobody is the organizer');
    }

    private function addDeputyRelation(User $manager, User $deputy): Deputy
    {
        $depElement = new Deputy();
        $depElement->setManager($manager)
            ->setDeputy($deputy)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setIsFromLdap(false);
        $manager->addManagerElement($depElement);
        $deputy->addDeputiesElement($depElement);

        return $depElement;
    }
}
