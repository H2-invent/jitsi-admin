<?php

namespace App\Tests\Twig;

use App\Entity\User;
use App\Twig\Time;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TimeTest extends KernelTestCase
{

    private function extension(): Time
    {
        return self::getContainer()->get(Time::class);
    }

    public function testGetTimeReturnsCurrentTimeInUserTimeZone(): void
    {
        self::bootKernel();
        $extension = $this->extension();
        $user = (new User())->setTimeZone('Australia/Lindeman');
        $before = time();
        $result = $extension->getTime($user);
        $after = time();

        $this->assertInstanceOf(\DateTimeImmutable::class, $result);
        $this->assertSame('Australia/Lindeman', $result->getTimezone()->getName());
        $this->assertGreaterThanOrEqual($before, $result->getTimestamp());
        $this->assertLessThanOrEqual($after, $result->getTimestamp());
    }
}
