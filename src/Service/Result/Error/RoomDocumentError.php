<?php

declare(strict_types=1);

namespace App\Service\Result\Error;

enum RoomDocumentError: string
{
    case NO_FILES       = 'No documents were uploaded';
    case INVALID_TYPE   = 'Only PDF documents are allowed';
    case TOO_LARGE      = 'The document exceeds the maximum allowed size';
    case UPLOAD_FAILED  = 'The document could not be uploaded';
    case STORAGE_FAILED = 'The document could not be stored';
    case DELETE_FAILED  = 'The document could not be deleted';
    case FILE_MISSING   = 'The document is no longer available';
}
