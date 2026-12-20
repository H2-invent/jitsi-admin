<?php

declare(strict_types=1);

namespace App\Tests\RoomDocument;

use App\Entity\RoomDocument;
use App\Entity\Rooms;
use App\Repository\RoomDocumentRepository;
use App\Repository\RoomsRepository;
use App\Service\RoomDocumentService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CleanUpRoomDocumentsCommandTest extends KernelTestCase
{
    private const string PDF = "%PDF-1.4\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    public function testDocumentsOfOldConferencesAreDeleted(): void
    {
        $manager = $this->bootEntityManager();
        $storage = self::getContainer()->get('oneup_flysystem.room_documents_fs_filesystem');
        $room = $this->conferenceEndedDaysAgo(30);
        $document = $this->documentFor($room);
        $storedName = (string) $document->getFileName();
        self::assertTrue($storage->fileExists($storedName));

        $commandTester = new CommandTester((new Application(self::$kernel))->find('app:room-documents:cleanup'));
        $commandTester->execute([]);

        self::assertSame(0, $commandTester->getStatusCode());
        self::assertStringContainsString('1 document(s) deleted', $commandTester->getDisplay());
        self::assertFalse($storage->fileExists($storedName));
        self::assertSame(0, $manager->getRepository(RoomDocument::class)->count(['room' => $room->getId()]));
    }

    public function testDocumentsOfRecentConferencesAreKept(): void
    {
        $manager = $this->bootEntityManager();
        $storage = self::getContainer()->get('oneup_flysystem.room_documents_fs_filesystem');
        $room = $this->conferenceEndedDaysAgo(2);
        $document = $this->documentFor($room);
        $storedName = (string) $document->getFileName();

        $commandTester = new CommandTester((new Application(self::$kernel))->find('app:room-documents:cleanup'));
        $commandTester->execute([]);

        self::assertSame(0, $commandTester->getStatusCode());
        self::assertStringContainsString('No documents to delete', $commandTester->getDisplay());
        self::assertTrue($storage->fileExists($storedName));
        self::assertSame(1, $manager->getRepository(RoomDocument::class)->count(['room' => $room->getId()]));
    }

    public function testDocumentsOfRunningConferencesAreKept(): void
    {
        $manager = $this->bootEntityManager();
        $room = $this->conferenceEndedDaysAgo(0);
        $document = $this->documentFor($room);

        $commandTester = new CommandTester((new Application(self::$kernel))->find('app:room-documents:cleanup'));
        $commandTester->execute([]);

        self::assertSame(0, $commandTester->getStatusCode());
        self::assertSame(1, $manager->getRepository(RoomDocument::class)->count(['room' => $room->getId()]));
        self::assertNotNull($document->getId());
    }

    private function bootEntityManager(): EntityManagerInterface
    {
        self::bootKernel();

        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function conferenceEndedDaysAgo(int $days): Rooms
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        /** @var Rooms $room */
        $room = self::getContainer()->get(RoomsRepository::class)
            ->findOneBy(['name' => 'This is a room with Lobby']);
        self::assertInstanceOf(Rooms::class, $room);
        $room->setEnddate((new DateTimeImmutable())->modify('-' . $days . ' days'));
        $manager->flush();

        return $room;
    }

    private function documentFor(Rooms $room): RoomDocument
    {
        $path = sys_get_temp_dir() . '/cleanup-' . uniqid('', true) . '.pdf';
        file_put_contents($path, self::PDF);
        $result = self::getContainer()->get(RoomDocumentService::class)
            ->upload($room, [new UploadedFile($path, 'Protokoll.pdf', 'application/pdf', null, true)]);
        self::assertTrue($result->isSuccess());

        $document = self::getContainer()->get(RoomDocumentRepository::class)
            ->findOneBy(['room' => $room]);
        self::assertInstanceOf(RoomDocument::class, $document);

        return $document;
    }
}
