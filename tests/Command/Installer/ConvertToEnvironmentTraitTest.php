<?php

namespace App\Tests\Command\Installer;

use App\Command\Installer\ConvertToEnvironmentTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ConvertToEnvironmentTraitTest extends TestCase
{
    public function testGetAsEnvironmentThrowsWhenInterfaceIsMissing(): void
    {
        $subject = new class {
            use ConvertToEnvironmentTrait;
        };

        $this->expectException(RuntimeException::class);
        $subject->getAsEnvironment();
    }
}
