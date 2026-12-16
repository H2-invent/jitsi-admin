<?php

namespace App\Tests\Twig;

use App\Entity\Rooms;
use App\Twig\Theme;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ThemeTest extends KernelTestCase
{

    private function extension(): Theme
    {
        return self::getContainer()->get(Theme::class);
    }

    public function testGetThemePropertiesReturnsFalseWithoutRequestAndWithoutThemeFile(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertFalse($extension->getThemeProperties());
        $this->assertFalse($extension->getThemeProperties((new Rooms())->setHostUrl('http://localhost:8000')));
    }

    public function testGetApplicationPropertiesDecodesJsonParameter(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertSame(
            ['telephoneNumber' => 'fa fa-phone'],
            $extension->getApplicationProperties('laf_icon_mapping_search')
        );
    }

    public function testGetApplicationPropertiesReturnsRawValueForNonJsonParameter(): void
    {
        self::bootKernel();
        $extension = $this->extension();
        $expected = self::getContainer()->getParameter('laf_showName');

        $this->assertIsString($expected);
        $this->assertStringContainsString('user.specialField.ou$', $expected);
        $this->assertSame($expected, $extension->getApplicationProperties('laf_showName'));
    }

    public function testGetApplicationPropertiesReturnsNullForUnknownParameter(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertNull($extension->getApplicationProperties('THIS_PARAMETER_DOES_NOT_EXIST'));
    }
}
