<?php

namespace App\Tests\Twig;

use App\Twig\ColorUtils;
use PHPUnit\Framework\TestCase;

class ColorUtilsTest extends TestCase
{

    public function testColorLightenBrightensHexColor(): void
    {
        $extension = new ColorUtils();

        $this->assertSame('#1a1a1a', $extension->color_lighten('#000000', 10));
        $this->assertSame('#ff1a1a', $extension->color_lighten('#ff0000', 10));
    }

    public function testColorLightenTrimsWhitespace(): void
    {
        $extension = new ColorUtils();

        $this->assertSame('#1a1a1a', $extension->color_lighten('  #000000  ', 10));
    }

    public function testColorLightenReturnsOriginalValueOnInvalidColor(): void
    {
        $extension = new ColorUtils();

        $this->assertSame('not-a-color', $extension->color_lighten('not-a-color', 10));
        $this->assertSame('', $extension->color_lighten('', 10));
    }
}
