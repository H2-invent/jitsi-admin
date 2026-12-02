<?php

namespace App\Tests\Twig;

use App\Entity\RoomStatus;
use App\Entity\RoomStatusParticipant;
use App\Twig\Reporting;
use PHPUnit\Framework\TestCase;

class ReportingTest extends TestCase
{

    private function extension(): Reporting
    {
        return new Reporting();
    }

    public function testGetTotalSpeakingTimeSumsDominantSpeakerTimes(): void
    {
        $extension = $this->extension();
        $roomStatus = new RoomStatus();
        $roomStatus->addRoomStatusParticipant((new RoomStatusParticipant())->setDominantSpeakerTime(100));
        $roomStatus->addRoomStatusParticipant((new RoomStatusParticipant())->setDominantSpeakerTime(250));

        $this->assertSame(350, $extension->getTotalSpeakingTime($roomStatus));
    }

    public function testGetTotalSpeakingTimeIgnoresParticipantsWithoutDominantSpeakerTime(): void
    {
        $extension = $this->extension();
        $roomStatus = new RoomStatus();
        $roomStatus->addRoomStatusParticipant((new RoomStatusParticipant())->setDominantSpeakerTime(null));
        $roomStatus->addRoomStatusParticipant((new RoomStatusParticipant())->setDominantSpeakerTime(42));

        $this->assertSame(42, $extension->getTotalSpeakingTime($roomStatus));
    }

    public function testGetTotalSpeakingTimeReturnsZeroForRoomStatusWithoutParticipants(): void
    {
        $extension = $this->extension();

        $this->assertSame(0, $extension->getTotalSpeakingTime(new RoomStatus()));
    }
}
