<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\RoomDocument;
use App\Entity\Rooms;
use App\Helper\UidGeneratorHelper;
use App\Service\Result\Error\RoomDocumentError;
use App\Service\Result\ServiceResult;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

class RoomDocumentService
{
    /**
     * Kept in line with the upload limits of the web server (upload_max_filesize, post_max_size).
     */
    public const int MAX_FILE_SIZE = 20 * 1024 * 1024;

    private const string PDF_MIME_TYPE = 'application/pdf';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FilesystemOperator     $roomDocumentsFsFilesystem,
        private readonly int                    $maxFileSize = self::MAX_FILE_SIZE,
    ) {
    }

    /**
     * @param UploadedFile[] $files
     */
    public function upload(Rooms $room, array $files): ServiceResult
    {
        if ($files === []) {
            return ServiceResult::failure(RoomDocumentError::NO_FILES);
        }
        foreach ($files as $file) {
            $error = $this->validate($file);
            if ($error !== null) {
                return ServiceResult::failure($error);
            }
        }

        $storedNames = [];
        $documents   = [];
        try {
            foreach ($files as $file) {
                $storedName = UidGeneratorHelper::generate() . '.pdf';
                $this->storeFile($file, $storedName);
                $storedNames[] = $storedName;

                $documents[] = (new RoomDocument())
                    ->setFileName($storedName)
                    ->setOriginalName($file->getClientOriginalName())
                    ->setMimeType(self::PDF_MIME_TYPE)
                    ->setSize((int) $file->getSize());
            }
        } catch (Throwable) {
            $this->removeStoredFiles($storedNames);

            return ServiceResult::failure(RoomDocumentError::STORAGE_FAILED);
        }

        foreach ($documents as $document) {
            $room->addDocument($document);
            $this->entityManager->persist($document);
        }
        try {
            $this->entityManager->flush();
        } catch (Throwable) {
            // A file without a database row would never be found by the cleanup again, so remove it.
            $this->removeStoredFiles($storedNames);

            return ServiceResult::failure(RoomDocumentError::STORAGE_FAILED);
        }

        return ServiceResult::success($documents);
    }

    /**
     * Opens the stored file of a document for a streaming download.
     */
    public function readStream(RoomDocument $document): ServiceResult
    {
        $fileName = $document->getFileName();
        if ($fileName === null) {
            return ServiceResult::failure(RoomDocumentError::FILE_MISSING);
        }

        try {
            $stream = $this->roomDocumentsFsFilesystem->readStream($fileName);
        } catch (Throwable) {
            return ServiceResult::failure(RoomDocumentError::FILE_MISSING);
        }

        return ServiceResult::success($stream);
    }

    public function delete(RoomDocument $document): ServiceResult
    {
        $fileName = $document->getFileName();
        if ($fileName === null) {
            return ServiceResult::failure(RoomDocumentError::DELETE_FAILED);
        }

        try {
            $this->roomDocumentsFsFilesystem->delete($fileName);
            $this->entityManager->remove($document);
            $this->entityManager->flush();
        } catch (Throwable) {
            return ServiceResult::failure(RoomDocumentError::DELETE_FAILED);
        }

        return ServiceResult::success();
    }

    public function deleteAll(Rooms $room): ServiceResult
    {
        $deleteFailed = false;
        foreach ($room->getDocuments()->toArray() as $document) {
            $fileName = $document->getFileName();
            if ($fileName !== null) {
                try {
                    $this->roomDocumentsFsFilesystem->delete($fileName);
                } catch (Throwable) {
                    $deleteFailed = true;
                }
            }
            $room->removeDocument($document);
            $this->entityManager->remove($document);
        }

        try {
            $this->entityManager->flush();
        } catch (Throwable) {
            return ServiceResult::failure(RoomDocumentError::DELETE_FAILED);
        }

        return $deleteFailed
            ? ServiceResult::failure(RoomDocumentError::DELETE_FAILED)
            : ServiceResult::success();
    }

    private function validate(UploadedFile $file): ?RoomDocumentError
    {
        if (!$file->isValid()) {
            return RoomDocumentError::UPLOAD_FAILED;
        }
        if ($file->getMimeType() !== self::PDF_MIME_TYPE) {
            return RoomDocumentError::INVALID_TYPE;
        }
        $size = $file->getSize();
        if ($size === false) {
            return RoomDocumentError::UPLOAD_FAILED;
        }
        if ($size > $this->maxFileSize) {
            return RoomDocumentError::TOO_LARGE;
        }

        return null;
    }

    private function storeFile(UploadedFile $file, string $storedName): void
    {
        $stream = fopen($file->getPathname(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('Could not read the uploaded file');
        }
        try {
            $this->roomDocumentsFsFilesystem->writeStream($storedName, $stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param string[] $storedNames
     */
    private function removeStoredFiles(array $storedNames): void
    {
        foreach ($storedNames as $storedName) {
            try {
                $this->roomDocumentsFsFilesystem->delete($storedName);
            } catch (Throwable) {
                // The document was never persisted, there is nothing left to do about it.
            }
        }
    }
}
