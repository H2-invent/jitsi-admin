<?php

namespace App\Tests\LobbyMessage;

use App\Command\LobbyMessage\LobbyMessageDeleteCommand;
use App\Repository\PredefinedLobbyMessagesRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class LobbyMessageDeleteCommandTest extends KernelTestCase
{
    public function testDeleteDeclined(): void
    {
        self::bootKernel();
        $messageRepo = self::getContainer()->get(PredefinedLobbyMessagesRepository::class);
        $message = $messageRepo->findOneBy(['text' => 'Bitte warten!']);
        self::assertNotNull($message);
        $countBefore = count($messageRepo->findAll());

        $command = self::getContainer()->get(LobbyMessageDeleteCommand::class);
        $tester = new CommandTester($command);
        $tester->setInputs(['no']);
        $tester->execute(['id' => $message->getId()]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('We haven`t deleted the message: Bitte warten!', $tester->getDisplay());

        self::assertNotNull($messageRepo->find($message->getId()));
        self::assertCount($countBefore, $messageRepo->findAll());
    }

    public function testUnknownIdFails(): void
    {
        self::bootKernel();
        $command = self::getContainer()->get(LobbyMessageDeleteCommand::class);
        $tester = new CommandTester($command);
        $tester->execute(['id' => 999999]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
    }

    public function testMissingIdFails(): void
    {
        self::bootKernel();
        $command = self::getContainer()->get(LobbyMessageDeleteCommand::class);
        $tester = new CommandTester($command);
        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
    }
}
