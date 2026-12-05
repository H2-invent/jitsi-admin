<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:online-status:reset',
    description: 'Sets accounts stuck on the stored offline status online again so logged in users are callable',
)]
class ResetOnlineStatusCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'LAF_DEFAULT_ONLINE_STATUS')]
        private readonly int $defaultOnlineStatus,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only list the accounts that would be changed');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Accounts that logged out before the login reset existed still carry the 0 written by
        // LogoutListener and are reported offline while their websocket is connected.
        $users = $this->entityManager->getRepository(User::class)->findBy(['onlineStatus' => 0]);

        if ($users === []) {
            $io->success('No account is stuck on the stored offline status.');

            return Command::SUCCESS;
        }

        $io->table(
            ['Id', 'Email'],
            array_map(
                static fn (User $user): array => [(string) $user->getId(), (string) $user->getEmail()],
                $users
            )
        );

        if ($input->getOption('dry-run')) {
            $io->info(
                sprintf('%d account(s) would be set online again. Nothing was changed (--dry-run).', count($users))
            );

            return Command::SUCCESS;
        }

        foreach ($users as $user) {
            $user->setOnlineStatus($this->defaultOnlineStatus);
        }
        $this->entityManager->flush();

        $io->success(sprintf('%d account(s) set online again.', count($users)));

        return Command::SUCCESS;
    }
}
