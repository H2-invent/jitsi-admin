<?php

declare(strict_types=1);

namespace App\Tests\RoomDocument;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The ticket requires the documents to be non-public ("Die Dokumente dürfen nicht
 * public vorliegen."). The storage location is the only thing that enforces this,
 * so it is asserted here instead of relying on nobody moving the directory later.
 */
class RoomDocumentStorageLocationTest extends TestCase
{
    public function testTheDocumentStorageLivesOutsideTheWebRoot(): void
    {
        $projectDir = dirname(__DIR__, 2);
        $config = Yaml::parseFile($projectDir . '/config/packages/oneup_flysystem.yaml');

        $location = $config['oneup_flysystem']['adapters']['room_documents_adapter']['local']['location'] ?? null;
        self::assertIsString($location, 'The room document adapter has to be a local filesystem');

        $resolved = str_replace('%kernel.project_dir%', $projectDir, $location);
        $webRoot  = $projectDir . '/public';
        $normalized = rtrim(str_replace('\\', '/', $resolved), '/');
        $normalizedWebRoot = rtrim(str_replace('\\', '/', $webRoot), '/');

        self::assertStringNotContainsString(
            $normalizedWebRoot . '/',
            $normalized . '/',
            sprintf('The room documents must not be stored below the web root: %s', $normalized)
        );
    }
}
