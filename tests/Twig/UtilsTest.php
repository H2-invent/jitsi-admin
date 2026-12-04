<?php

namespace App\Tests\Twig;

use App\Twig\Utils;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class UtilsTest extends KernelTestCase
{

    private function extension(): Utils
    {
        return self::getContainer()->get(Utils::class);
    }

    public function testAddRepetiveCharactersInsertsCharacterEverySequence(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertSame('123-456-789-', $extension->addRepetiveCharacters('123456789', '-', 3));
        $this->assertSame('ab#cd#ef#', $extension->addRepetiveCharacters('abcdef', '#', 2));
    }

    public function testJsonDecodeReturnsArrayForJsonObject(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertSame(['a' => 1, 'b' => [2, 3]], $extension->json_decode('{"a":1,"b":[2,3]}'));
    }

    public function testJsonDecodeReturnsNullForNullAndInvalidJson(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertNull($extension->json_decode(null));
        $this->assertNull($extension->json_decode('not-json'));
    }

    public function testColorFromStringReturnsSixHexCharactersFromCrc32(): void
    {
        self::bootKernel();
        $extension = $this->extension();

        $this->assertSame('d87f7e', $extension->colorFromString('test'));
        $this->assertSame($extension->colorFromString('test'), $extension->colorFromString('test'));
        $this->assertNotSame($extension->colorFromString('test'), $extension->colorFromString('other'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{1,6}$/', $extension->colorFromString('some user name'));
    }
}
