<?php

namespace App\Tests\Twig;

use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use App\Twig\CheckStartTime;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CheckStartTimeTest extends KernelTestCase
{

    public function testPersistentRoomIsAlwaysOpen(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(CheckStartTime::class);
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'test@local.de']);
        $room = self::getContainer()->get(RoomsRepository::class)->findOneBy(['name' => 'This is a fixed room']);

        $this->assertNotNull($room);
        $this->assertNull($extension->isRoomOpen($room, $user));
    }
}
