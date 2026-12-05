<?php

namespace App\Tests\OnlineStatus;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

class ResetOnlineStatusCommandTest extends KernelTestCase
{
    public function testDryRunReportsButKeepsTheStatus(): void
    {
        $entityManager = $this->bootEntityManager();
        $user = $this->stuckOfflineUser('test@local.de');

        $commandTester = new CommandTester((new Application(self::$kernel))->find('app:online-status:reset'));
        $commandTester->execute(['--dry-run' => true]);

        $entityManager->refresh($user);
        self::assertSame(0, $user->getOnlineStatus());
        self::assertStringContainsString('would be set online again', $commandTester->getDisplay());
        self::assertStringContainsString('test@local.de', $commandTester->getDisplay());
    }

    public function testStuckOfflineUserIsSetOnlineAgain(): void
    {
        $entityManager = $this->bootEntityManager();
        $user = $this->stuckOfflineUser('test@local.de');

        $commandTester = new CommandTester((new Application(self::$kernel))->find('app:online-status:reset'));
        $commandTester->execute([]);

        $entityManager->refresh($user);
        self::assertSame(1, $user->getOnlineStatus());
        self::assertStringContainsString('account(s) set online again', $commandTester->getDisplay());
    }

    private function bootEntityManager(): EntityManagerInterface
    {
        self::bootKernel();

        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function stuckOfflineUser(string $email): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        /** @var User $user */
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        $user->setOnlineStatus(0);
        $entityManager->flush();

        return $user;
    }
}
