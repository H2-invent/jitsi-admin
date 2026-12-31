<?php

namespace App\Command;

use App\Service\Webhook\RoomStatusCleanupService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

#[AsCommand(
    'app:room-status:cleanup',
    'Closes room statuses that were never closed by a Jitsi event sync (lost muc-room-destroyed events)'
)]
class RoomStatusCleanupCommand extends Command
{
    public function __construct(
        private readonly RoomStatusCleanupService $roomStatusCleanupService,
        private readonly ParameterBagInterface    $parameterBag,
        ?string                                   $name = null,
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'grace-minutes',
                null,
                InputOption::VALUE_REQUIRED,
                'Minutes a room has to be over before its status is closed'
            )
            ->addOption(
                'include-rooms-without-end-date',
                null,
                InputOption::VALUE_NEGATABLE,
                'Also close open statuses of rooms without an end date (persistant rooms) without participants'
            )
            ->addOption(
                'room-uid',
                null,
                InputOption::VALUE_REQUIRED,
                'Only apply the cleanup to this room uid, ignoring the time limits'
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NEGATABLE,
                'Report what would be closed without changing anything',
                true
            )
            ->addOption(
                'execute',
                null,
                InputOption::VALUE_NONE,
                'Shortcut for --no-dry-run, really close the statuses'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var string|int $defaultGraceMinutes */
        $defaultGraceMinutes = $this->parameterBag->get('room_status_cleanup_grace_minutes');
        /** @var string|bool $defaultIncludeWithoutEndDate */
        $defaultIncludeWithoutEndDate = $this->parameterBag->get('room_status_cleanup_include_rooms_without_end_date');

        /** @var string|null $graceMinutesOption */
        $graceMinutesOption = $input->getOption('grace-minutes');
        $graceMinutes       = $graceMinutesOption !== null
            ? (int)$graceMinutesOption
            : (int)$defaultGraceMinutes;

        /** @var bool|null $includeOption */
        $includeOption              = $input->getOption('include-rooms-without-end-date');
        $includeRoomsWithoutEndDate = $includeOption
            ?? filter_var($defaultIncludeWithoutEndDate, FILTER_VALIDATE_BOOLEAN);
        /** @var bool $dryRunOption */
        $dryRunOption = $input->getOption('dry-run');
        $dryRun       = !$input->getOption('execute') && $dryRunOption !== false;
        /** @var string|null $roomUid */
        $roomUid = $input->getOption('room-uid');

        if ($graceMinutes < 0) {
            $io->error('--grace-minutes must not be negative');

            return Command::INVALID;
        }

        $io->note(
            sprintf(
                'Closing room statuses of rooms that are over since more than %d minutes (dry run: %s)',
                $graceMinutes,
                $dryRun ? 'yes' : 'no'
            )
        );

        $result = $this->roomStatusCleanupService->cleanup(
            graceMinutes: $graceMinutes,
            includeRoomsWithoutEndDate: $includeRoomsWithoutEndDate,
            dryRun: $dryRun,
            roomUid: $roomUid,
        );

        $rows = [];
        foreach ($result->getClosedRoomStatuses() as $roomStatus) {
            $rows[] = [
                (string)$roomStatus->getId(),
                (string)$roomStatus->getJitsiRoomId(),
                (string)$roomStatus->getRoom()?->getUid(),
            ];
        }

        if ($rows !== []) {
            $io->table(['Room status ID', 'Jitsi room id', 'Room uid'], $rows);
        }

        $message = $dryRun
            ? sprintf('%d room status(es) would be closed', $result->getClosedCount())
            : sprintf('%d room status(es) closed', $result->getClosedCount());

        $dryRun ? $io->warning($message) : $io->success($message);

        return Command::SUCCESS;
    }
}
