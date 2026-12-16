<?php

declare(strict_types=1);

namespace App\Tests\RoomDocument;

use App\Entity\RoomDocument;
use App\Entity\Rooms;
use App\Repository\RoomsRepository;
use App\Service\RemoveRoomService;
use App\Service\RoomDocumentService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class RemoveRoomServiceTest extends KernelTestCase
{
    public function testDeletingAConferenceRemovesTheDocumentsAndTheirFiles(): void
    {
        self::bootKernel();
        $manager  = self::getContainer()->get(EntityManagerInterface::class);
        $storage  = self::getContainer()->get('oneup_flysystem.room_documents_fs_filesystem');
        $room     = self::getContainer()->get(RoomsRepository::class)->findOneBy(['name' => 'TestMeeting: 0']);
        self::assertInstanceOf(Rooms::class, $room);
        $roomId = $room->getId();

        $path = sys_get_temp_dir() . '/remove-room.pdf';
        file_put_contents($path, "%PDF-1.4\ntrailer<<>>\n%%EOF\n");
        $result = self::getContainer()->get(RoomDocumentService::class)
            ->upload($room, [new UploadedFile($path, 'Protokoll.pdf', 'application/pdf', null, true)]);
        self::assertTrue($result->isSuccess());

        $document = $manager->getRepository(RoomDocument::class)->findOneBy(['room' => $room]);
        self::assertInstanceOf(RoomDocument::class, $document);
        $storedName = (string) $document->getFileName();
        self::assertTrue($storage->fileExists($storedName));

        self::assertTrue(self::getContainer()->get(RemoveRoomService::class)->deleteRoom($room));

        self::assertSame(0, $manager->getRepository(RoomDocument::class)->count(['room' => $roomId]));
        self::assertFalse($storage->fileExists($storedName));
    }
}
