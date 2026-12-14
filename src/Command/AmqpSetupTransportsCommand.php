<?php

namespace App\Command;

use App\Message\TestMessage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\DependencyInjection\Attribute\Target;

#[AsCommand(
    name: 'app:amqp:setup-transports',
    description: 'Sets up the messenger transports necessary for the AMQP messenger channels).',
)]
#[AsCommand(name: 'app:messenger:setup-transports')]
class AmqpSetupTransportsCommand extends Command
{
    public function __construct(
        #[Autowire(env: 'bool:MESSENGER_SETUP_TRANSPORTS')]
        private readonly bool $enabled,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->enabled) {
            (new SymfonyStyle($input, $output))->note('MESSENGER_SETUP_TRANSPORTS is false, skipping.');

            return Command::SUCCESS;
        }

        $sub = new ArrayInput([]);
        $sub->setInteractive(false);

        return $this->getApplication()->find('messenger:setup-transports')->run($sub, $output);
    }
}
