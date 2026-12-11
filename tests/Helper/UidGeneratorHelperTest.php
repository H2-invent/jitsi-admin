<?php

namespace App\Tests\Helper;

use App\Helper\UidGeneratorHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

class UidGeneratorHelperTest extends TestCase
{
    public function testGenerateReturnsUuidV4(): void
    {
        $uid = UidGeneratorHelper::generate();
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $uid
        );
    }

    public function testParseReturnsUuid(): void
    {
        $uid = UidGeneratorHelper::generate();
        $uuid = UidGeneratorHelper::parse($uid);

        self::assertInstanceOf(Uuid::class, $uuid);
        self::assertSame($uid, $uuid->toRfc4122());
    }
}
