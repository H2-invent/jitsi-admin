<?php

namespace App\Tests\LobbyMessage;

use App\Command\LobbyMessage\LobbyMessageChangeTextCommand;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class LobbyMessageChangeTextCommandTest extends KernelTestCase
{
    public function testUnknownIdFails(): void
    {
        self::bootKernel();
        $command = self::getContainer()->get(LobbyMessageChangeTextCommand::class);
        $tester = new CommandTester($command);
        $tester->execute(['id' => 999999]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
    }

    public function testMissingIdFails(): void
    {
        self::bootKernel();
        $command = self::getContainer()->get(LobbyMessageChangeTextCommand::class);
        $tester = new CommandTester($command);
        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
    }
}
