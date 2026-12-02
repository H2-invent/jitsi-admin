<?php

namespace App\Tests\Twig;

use App\Entity\User;
use App\Twig\OnlineStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class OnlineStatusTest extends KernelTestCase
{

    private function extension(): OnlineStatus
    {
        return self::getContainer()->get(OnlineStatus::class);
    }

    public function testGetOnlineStatusReturnsOnlineForStatusOne(): void
    {
        self::bootKernel();
        $extension = $this->extension();
        $user = (new User())->setOnlineStatus(1);

        $this->assertSame('online', $extension->getOnlineStatus($user));
    }

    public function testGetOnlineStatusReturnsOfflineForOtherStatuses(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertSame('offline', $extension->getOnlineStatus((new User())->setOnlineStatus(2)));
        $this->assertSame('offline', $extension->getOnlineStatus((new User())->setOnlineStatus(0)));
    }

    public function testGetOnlineStatusUsesDefaultStatusWhenUserHasNoStatus(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertSame('online', $extension->getOnlineStatus(new User()));
    }

    public function testGetOnlineStatusStringReturnsTranslatedStatus(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertSame('Online', $extension->getOnlineStatusString((new User())->setOnlineStatus(1)));
        $this->assertSame('Offline', $extension->getOnlineStatusString((new User())->setOnlineStatus(2)));
    }
}
