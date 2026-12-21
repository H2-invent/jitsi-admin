<?php

declare(strict_types=1);

namespace App\Tests\RoomDocument;

use App\Entity\RoomDocument;
use App\Entity\Rooms;
use App\Service\Result\Error\RoomDocumentError;
use App\Service\RoomDocumentService;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToWriteFile;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem as SymfonyFilesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[AllowMockObjectsWithoutExpectations]
class RoomDocumentServiceTest extends TestCase
{
    private const string PDF_CONTENT = "%PDF-1.4\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private SymfonyFilesystem $filesystem;
    private string $workspace;
    private FilesystemOperator $storage;
    private EntityManagerInterface&MockObject $entityManager;
    private string $pdfPath;
    private string $textPath;

    protected function setUp(): void
    {
        $this->filesystem = new SymfonyFilesystem();

        $this->workspace = sys_get_temp_dir() . '/' . md5(uniqid('', true));
        $storageDir      = $this->workspace . '/storage';
        $uploadDir       = $this->workspace . '/uploads';
        $this->filesystem->mkdir([$storageDir, $uploadDir]);

        $this->storage       = new Filesystem(new LocalFilesystemAdapter($storageDir));
        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $this->pdfPath = $uploadDir . '/agenda.pdf';
        $this->filesystem->dumpFile($this->pdfPath, self::PDF_CONTENT);
        $this->textPath = $uploadDir . '/notes.txt';
        $this->filesystem->dumpFile($this->textPath, "just a text file\n");
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->workspace);
    }

    public function testUploadStoresTheDocumentAndPersistsIt(): void
    {
        $this->entityManager->expects(self::once())->method('persist');
        $this->entityManager->expects(self::once())->method('flush');
        $room = new Rooms();

        $result = $this->createService()->upload($room, [$this->uploadedPdf()]);

        self::assertTrue($result->isSuccess());
        $documents = $result->getData();
        self::assertCount(1, $documents);
        $document = $documents[0];
        self::assertSame('agenda.pdf', $document->getOriginalName());
        self::assertSame('application/pdf', $document->getMimeType());
        self::assertSame(filesize($this->pdfPath), $document->getSize());
        self::assertSame($room, $document->getRoom());
        self::assertTrue($room->getDocuments()->contains($document));

        $fileName = $document->getFileName();
        self::assertNotNull($fileName);
        self::assertStringEndsWith('.pdf', $fileName);
        self::assertTrue($this->storage->fileExists($fileName));
        self::assertSame(self::PDF_CONTENT, $this->storage->read($fileName));
    }

    public function testUploadStoresEveryDocumentOfAnUpload(): void
    {
        $this->entityManager->expects(self::exactly(2))->method('persist');
        $this->entityManager->expects(self::once())->method('flush');
        $room     = new Rooms();
        $minutes  = $this->workspace . '/uploads/minutes.pdf';
        $this->filesystem->dumpFile($minutes, self::PDF_CONTENT);

        $files = [
            $this->uploadedPdf(),
            new UploadedFile($minutes, 'minutes.pdf', 'application/pdf', null, true),
        ];
        $result = $this->createService()->upload($room, $files);

        self::assertTrue($result->isSuccess());
        self::assertCount(2, $result->getData());
        self::assertCount(2, $room->getDocuments());
        self::assertCount(2, $this->storedNames());
    }

    public function testUploadWithoutFilesIsRejected(): void
    {
        $this->entityManager->expects(self::never())->method('persist');

        $result = $this->createService()->upload(new Rooms(), []);

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::NO_FILES, $result->getErrorType());
    }

    public function testUploadOfANonPdfIsRejected(): void
    {
        $this->entityManager->expects(self::never())->method('persist');
        $room = new Rooms();

        $files = [new UploadedFile($this->textPath, 'notes.txt', 'text/plain', null, true)];
        $result = $this->createService()->upload($room, $files);

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::INVALID_TYPE, $result->getErrorType());
        self::assertCount(0, $room->getDocuments());
        self::assertCount(0, $this->storedNames());
    }

    public function testUploadOfATooLargeDocumentIsRejected(): void
    {
        $this->entityManager->expects(self::never())->method('persist');

        $result = $this->createService(10)->upload(new Rooms(), [$this->uploadedPdf()]);

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::TOO_LARGE, $result->getErrorType());
        self::assertCount(0, $this->storedNames());
    }

    public function testUploadOfAFailedUploadIsRejected(): void
    {
        $this->entityManager->expects(self::never())->method('persist');

        $files = [new UploadedFile($this->pdfPath, 'agenda.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true)];
        $result = $this->createService()->upload(new Rooms(), $files);

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::UPLOAD_FAILED, $result->getErrorType());
        self::assertCount(0, $this->storedNames());
    }

    public function testUploadRemovesTheDocumentsAgainWhenAWriteFails(): void
    {
        $this->entityManager->expects(self::never())->method('persist');
        $minutes = $this->workspace . '/uploads/minutes.pdf';
        $this->filesystem->dumpFile($minutes, self::PDF_CONTENT);

        $written = 0;
        $storage = $this->createStub(FilesystemOperator::class);
        $storage->method('writeStream')->willReturnCallback(
            function (string $location, mixed $contents) use (&$written): void {
                if (++$written === 2) {
                    throw UnableToWriteFile::atLocation($location, 'disk full');
                }
                $this->storage->writeStream($location, $contents);
            }
        );
        $storage->method('delete')->willReturnCallback(fn (string $location) => $this->storage->delete($location));

        $files = [
            $this->uploadedPdf(),
            new UploadedFile($minutes, 'minutes.pdf', 'application/pdf', null, true),
        ];
        $result = new RoomDocumentService($this->entityManager, $storage)->upload(new Rooms(), $files);

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::STORAGE_FAILED, $result->getErrorType());
        self::assertCount(0, $this->storedNames());
    }

    public function testReadStreamOpensTheStoredFile(): void
    {
        $document = (new RoomDocument())->setFileName('stored.pdf');
        $this->storage->write('stored.pdf', self::PDF_CONTENT);

        $result = $this->createService()->readStream($document);

        self::assertTrue($result->isSuccess());
        $stream = $result->getData();
        self::assertIsResource($stream);
        self::assertSame(self::PDF_CONTENT, stream_get_contents($stream));
        fclose($stream);
    }

    public function testReadStreamReportsAFailureWithoutAFilename(): void
    {
        $result = $this->createService()->readStream(new RoomDocument());

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::FILE_MISSING, $result->getErrorType());
    }

    public function testReadStreamReportsAVanishedFile(): void
    {
        $document = (new RoomDocument())->setFileName('never-written.pdf');

        $result = $this->createService()->readStream($document);

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::FILE_MISSING, $result->getErrorType());
    }

    public function testDeleteRemovesTheFileAndTheDocument(): void
    {
        $document = (new RoomDocument())
            ->setFileName('stored.pdf')
            ->setOriginalName('agenda.pdf')
            ->setMimeType('application/pdf')
            ->setSize(77);
        $this->storage->write('stored.pdf', self::PDF_CONTENT);
        $this->entityManager->expects(self::once())->method('remove')->with($document);
        $this->entityManager->expects(self::once())->method('flush');

        $result = $this->createService()->delete($document);

        self::assertTrue($result->isSuccess());
        self::assertFalse($this->storage->fileExists('stored.pdf'));
    }

    public function testDeleteReportsAFailureWithoutAFilename(): void
    {
        $this->entityManager->expects(self::never())->method('remove');

        $result = $this->createService()->delete(new RoomDocument());

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::DELETE_FAILED, $result->getErrorType());
    }

    public function testDeleteAllRemovesAllFilesAndDocuments(): void
    {
        $room      = new Rooms();
        $first     = (new RoomDocument())->setFileName('first.pdf');
        $second    = (new RoomDocument())->setFileName('second.pdf');
        $room->addDocument($first);
        $room->addDocument($second);
        $this->storage->write('first.pdf', self::PDF_CONTENT);
        $this->storage->write('second.pdf', self::PDF_CONTENT);
        $this->entityManager->expects(self::exactly(2))->method('remove');
        $this->entityManager->expects(self::once())->method('flush');

        $result = $this->createService()->deleteAll($room);

        self::assertTrue($result->isSuccess());
        self::assertCount(0, $room->getDocuments());
        self::assertCount(0, $this->storedNames());
    }

    public function testDeleteAllStillRemovesTheDocumentsWhenAFileIsAlreadyGone(): void
    {
        $room   = new Rooms();
        $document = (new RoomDocument())->setFileName('missing.pdf');
        $room->addDocument($document);
        $storage = $this->createStub(FilesystemOperator::class);
        $storage->method('delete')->willThrowException(UnableToDeleteFile::atLocation('missing.pdf', 'not found'));
        $this->entityManager->expects(self::once())->method('remove')->with($document);
        $this->entityManager->expects(self::once())->method('flush');

        $result = new RoomDocumentService($this->entityManager, $storage)->deleteAll($room);

        self::assertFalse($result->isSuccess());
        self::assertSame(RoomDocumentError::DELETE_FAILED, $result->getErrorType());
        self::assertCount(0, $room->getDocuments());
    }

    private function createService(int $maxFileSize = RoomDocumentService::MAX_FILE_SIZE): RoomDocumentService
    {
        return new RoomDocumentService($this->entityManager, $this->storage, $maxFileSize);
    }

    private function uploadedPdf(string $name = 'agenda.pdf'): UploadedFile
    {
        return new UploadedFile($this->pdfPath, $name, 'application/pdf', null, true);
    }

    /**
     * @return string[]
     */
    private function storedNames(): array
    {
        $names = [];
        foreach ($this->storage->listContents('', true) as $item) {
            $names[] = $item->path();
        }

        return $names;
    }
}
