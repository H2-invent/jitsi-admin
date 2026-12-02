<?php

namespace App\Tests\Twig;

use App\Entity\CallerId;
use App\Entity\Rooms;
use App\Entity\User;
use App\Twig\SipCallIn;
use PHPUnit\Framework\TestCase;

class SipCallInTest extends TestCase
{

    private function createCallerId(User $user, Rooms $room, string $pin): CallerId
    {
        $callerId = new CallerId();
        $callerId->setRoom($room)->setCallerId($pin);
        $user->addCallerId($callerId);

        return $callerId;
    }

    public function testSipPinFromRoomAndUserReturnsMatchingCallerId(): void
    {
        $extension = new SipCallIn();
        $user = new User();
        $room = new Rooms();
        $callerId = $this->createCallerId($user, $room, '4242');

        $this->assertSame($callerId, $extension->sipPinFromRoomAndUser($room, $user));
    }

    public function testSipPinFromRoomAndUserReturnsNullForOtherRoom(): void
    {
        $extension = new SipCallIn();
        $user = new User();
        $room = new Rooms();
        $otherRoom = new Rooms();
        $this->createCallerId($user, $room, '4242');

        $this->assertNull($extension->sipPinFromRoomAndUser($otherRoom, $user));
    }

    public function testSipPinFromRoomAndUserReturnsNullWithoutCallerIds(): void
    {
        $extension = new SipCallIn();

        $this->assertNull($extension->sipPinFromRoomAndUser(new Rooms(), new User()));
    }

    public function testSipPinFromRoomAndUserPicksCorrectEntryAmongMany(): void
    {
        $extension = new SipCallIn();
        $user = new User();
        $roomOne = new Rooms();
        $roomTwo = new Rooms();
        $this->createCallerId($user, $roomOne, '1111');
        $expected = $this->createCallerId($user, $roomTwo, '2222');

        $this->assertSame($expected, $extension->sipPinFromRoomAndUser($roomTwo, $user));
        $this->assertSame('2222', $extension->sipPinFromRoomAndUser($roomTwo, $user)->getCallerId());
    }
}
