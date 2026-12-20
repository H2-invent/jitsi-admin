<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\RoomDocumentRepository;
use App\Service\RoomDocumentService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:room-documents:cleanup',
    description: 'Deletes the documents of conferences that ended more than the retention period ago'
)]
class CleanUpRoomDocumentsCommand extends Command
{
    public function __construct(
        private readonly RoomDocumentRepository $roomDocumentRepository,
        private readonly RoomDocumentService $roomDocumentService,
        private readonly int $roomDocumentRetentionDays,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $cutoff = (new \DateTimeImmutable())->modify('-' . $this->roomDocumentRetentionDays . ' days');
        $documents = $this->roomDocumentRepository->findOfConferencesEndedBefore($cutoff);

        if ($documents === []) {
            $io->success('No documents to delete.');

            return Command::SUCCESS;
        }

        $deleted = 0;
        $failed = 0;
        foreach ($documents as $document) {
            if ($this->roomDocumentService->delete($document)->isSuccess()) {
                $deleted++;
                continue;
            }
            $failed++;
            $io->error(sprintf('Failed to delete the document "%s"', (string) $document->getOriginalName()));
        }

        $io->success(sprintf('%d document(s) deleted, %d failed.', $deleted, $failed));

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
