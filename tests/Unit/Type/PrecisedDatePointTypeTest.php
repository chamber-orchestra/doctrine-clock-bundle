<?php

declare(strict_types=1);

namespace Tests\Unit\Type;

use ChamberOrchestra\DoctrineClockBundle\Type\Exception\ConversionException;
use ChamberOrchestra\DoctrineClockBundle\Type\PrecisedDatePointType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;

final class PrecisedDatePointTypeTest extends TestCase
{
    private PrecisedDatePointType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new PrecisedDatePointType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testNullByteInTimestampRaisesTheDbalConversionException(): void
    {
        $this->expectException(ConversionException::class);
        $this->type->convertToPHPValue("2026-12-22 12:34:56\0", new PostgreSQLPlatform());
    }

    public function testDeclaration(): void
    {
        self::assertSame('TIMESTAMP(6) WITHOUT TIME ZONE', $this->type->getSQLDeclaration([], $this->platform));
    }

    public function testPostgreSqlScaleUsesSixByDefaultAndPreservesValidPrecision(): void
    {
        foreach ([0 => 6, 1 => 1, 3 => 3, 6 => 6] as $scale => $precision) {
            self::assertSame('TIMESTAMP('.$precision.') WITHOUT TIME ZONE', $this->type->getSQLDeclaration(['scale' => $scale], $this->platform));
        }
    }

    #[\PHPUnit\Framework\Attributes\TestWith([-1])]
    #[\PHPUnit\Framework\Attributes\TestWith([7])]
    #[\PHPUnit\Framework\Attributes\TestWith(['3'])]
    public function testPostgreSqlRejectsInvalidScale(int|string $scale): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('scale');
        $this->type->getSQLDeclaration(['scale' => $scale], $this->platform);
    }

    public function testOtherPlatformsKeepTheirNativeDateTimeDeclaration(): void
    {
        $platform = new \Doctrine\DBAL\Platforms\SQLitePlatform();
        $column = ['scale' => 7];
        self::assertSame($platform->getDateTimeTypeDeclarationSQL($column), $this->type->getSQLDeclaration($column, $platform));
    }

    public function testToDatabaseKeepsMicroseconds(): void
    {
        self::assertSame('2024-01-01 10:11:12.123456', $this->type->convertToDatabaseValue(new DatePoint('2024-01-01 10:11:12.123456'), $this->platform));
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
    }

    /** @param non-empty-string $in */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideStrings')]
    public function testToPhp(string $in, string $expected): void
    {
        $value = $this->type->convertToPHPValue($in, $this->platform);

        self::assertInstanceOf(DatePoint::class, $value);
        self::assertSame($expected, $value->format('Y-m-d H:i:s.u'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideStrings(): iterable
    {
        yield 'no fraction (PostgreSQL)' => ['2024-01-01 10:11:12', '2024-01-01 10:11:12.000000'];
        yield 'trimmed fraction' => ['2024-01-01 10:11:12.5', '2024-01-01 10:11:12.500000'];
        yield 'full fraction' => ['2024-01-01 10:11:12.654321', '2024-01-01 10:11:12.654321'];
    }

    public function testRejectsGarbage(): void
    {
        $this->expectException(ConversionException::class);
        $this->type->convertToPHPValue('nope', $this->platform);
    }

    public function testNullAndInvalidType(): void
    {
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
        $this->expectException(ConversionException::class);
        $this->type->convertToPHPValue(12, $this->platform);
    }
}
