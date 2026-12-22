<?php

declare(strict_types=1);

namespace Tests\Unit\Type;

use ChamberOrchestra\DoctrineClockBundle\Type\DateTimeImmutableType;
use ChamberOrchestra\DoctrineClockBundle\Type\Exception\ConversionException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;

final class DateTimeImmutableTypeTest extends TestCase
{
    private DateTimeImmutableType $type;

    protected function setUp(): void
    {
        $this->type = new DateTimeImmutableType();
    }

    public function testNullByteInTimestampRaisesTheDbalConversionException(): void
    {
        $this->expectException(ConversionException::class);
        $this->type->convertToPHPValue("2026-12-22 12:34:56\0", new PostgreSQLPlatform());
    }

    public function testGetName(): void
    {
        self::assertSame(Types::DATETIME_IMMUTABLE, $this->type->getName());
    }

    public function testConvertToDatabaseValueReturnsNull(): void
    {
        $platform = new PostgreSQLPlatform();

        self::assertNull($this->type->convertToDatabaseValue(null, $platform));
    }

    public function testConvertToDatabaseValueFormatsDateTime(): void
    {
        $platform = new PostgreSQLPlatform();
        $value = new \DateTimeImmutable('2024-01-01 10:11:12');

        self::assertSame('2024-01-01 10:11:12.000000', $this->type->convertToDatabaseValue($value, $platform));
    }

    public function testConvertToDatabaseValueRejectsInvalidType(): void
    {
        $this->expectException(ConversionException::class);

        $platform = new PostgreSQLPlatform();
        $this->type->convertToDatabaseValue('invalid', $platform);
    }

    public function testConvertToPHPValueReturnsNullForNull(): void
    {
        $platform = new PostgreSQLPlatform();

        self::assertNull($this->type->convertToPHPValue(null, $platform));
    }

    public function testConvertToPHPValueAcceptsDatePoint(): void
    {
        $platform = new PostgreSQLPlatform();
        $value = new DatePoint('2024-01-01 10:11:12');

        self::assertSame($value, $this->type->convertToPHPValue($value, $platform));
    }

    public function testConvertToPHPValueParsesString(): void
    {
        $platform = new PostgreSQLPlatform();

        $value = $this->type->convertToPHPValue('2024-01-01 10:11:12.000000', $platform);

        self::assertInstanceOf(DatePoint::class, $value);
        self::assertSame('2024-01-01 10:11:12.000000', $value->format('Y-m-d H:i:s.u'));
    }

    public function testIsoInputPreservesOffsetAndMicroseconds(): void
    {
        $value = $this->type->convertToPHPValue('2026-10-25T02:15:07.345+02:00', new PostgreSQLPlatform());

        self::assertSame('2026-10-25T02:15:07.345000+02:00', $value->format('Y-m-d\TH:i:s.uP'));
    }

    public function testIsoFallbackRejectsNullBytes(): void
    {
        $this->expectException(ConversionException::class);
        $this->type->convertToPHPValue("2026-10-25T02:15:07\0Z", new PostgreSQLPlatform());
    }

    public function testConvertToPHPValueFallsBackToGenericParsing(): void
    {
        $platform = new PostgreSQLPlatform();

        $value = $this->type->convertToPHPValue('2024-01-01T10:11:12+00:00', $platform);

        self::assertInstanceOf(DatePoint::class, $value);
        self::assertSame('2024-01-01', $value->format('Y-m-d'));
    }

    public function testConvertToPHPValueRejectsNonString(): void
    {
        $this->expectException(ConversionException::class);

        $platform = new PostgreSQLPlatform();
        $this->type->convertToPHPValue(12345, $platform);
    }

    public function testConvertToPHPValueThrowsOnInvalidDate(): void
    {
        $this->expectException(ConversionException::class);

        $platform = new PostgreSQLPlatform();
        $this->type->convertToPHPValue('not-a-valid-date-at-all!!!', $platform);
    }

    public function testRequiresSqlCommentHint(): void
    {
        $platform = new PostgreSQLPlatform();

        self::assertTrue($this->type->requiresSQLCommentHint($platform));
    }

    public function testSecondsOnlyValueIsParsedWithoutFallback(): void
    {
        $value = $this->type->convertToPHPValue('2024-01-01 10:11:12', new PostgreSQLPlatform());

        self::assertSame('2024-01-01 10:11:12.000000', $value->format('Y-m-d H:i:s.u'));
    }
}
