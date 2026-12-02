<?php

namespace App\Tests\Twig;

use App\Twig\Nl2liExtension;
use PHPUnit\Framework\TestCase;

class Nl2liExtensionTest extends TestCase
{

    public function testNl2liWrapsEachLineInListItem(): void
    {
        $extension = new Nl2liExtension();

        $this->assertSame('<li>a</li><li>b</li><li>c</li>', $extension->nl2li("a\nb\nc"));
    }

    public function testNl2liWithSingleLine(): void
    {
        $extension = new Nl2liExtension();

        $this->assertSame('<li>only line</li>', $extension->nl2li('only line'));
    }
}
