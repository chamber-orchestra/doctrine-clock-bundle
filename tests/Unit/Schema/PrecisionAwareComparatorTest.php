<?php

declare(strict_types=1);

namespace Tests\Unit\Schema;

use ChamberOrchestra\DoctrineClockBundle\Schema\PrecisionAwareSchemaManagerFactory;
use ChamberOrchestra\DoctrineClockBundle\Type\PrecisedDatePointType;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** No database connection: the comparator works on DBAL schema objects only. */
final class PrecisionAwareComparatorTest extends TestCase
{
    private Comparator $comparator;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        if (!Type::hasType(PrecisedDatePointType::NAME)) {
            Type::addType(PrecisedDatePointType::NAME, PrecisedDatePointType::class);
        }
        $connection = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'serverVersion' => '16.0']);
        $this->platform = new PostgreSQLPlatform();
        $this->comparator = (new PrecisionAwareSchemaManagerFactory())->createSchemaManager($connection)->createComparator();
    }

    /** @return iterable<string, array{string}> */
    public static function plainDateTimeTypes(): iterable
    {
        yield 'datetime' => [Types::DATETIME_MUTABLE];
        yield 'datetime_immutable' => [Types::DATETIME_IMMUTABLE];
    }

    /** @return iterable<string, array{string}> */
    public static function realChangeTypes(): iterable
    {
        yield 'text' => [Types::TEXT];
        yield 'string' => [Types::STRING];
        yield 'integer' => [Types::INTEGER];
        yield 'date' => [Types::DATE_IMMUTABLE];
        yield 'datetimetz' => [Types::DATETIMETZ_IMMUTABLE];
    }

    #[DataProvider('plainDateTimeTypes')]
    public function testPrecisionIsIgnoredForPlainDateTimeMapping(string $mapped): void
    {
        self::assertTrue($this->compare($mapped)->isEmpty());
    }

    #[DataProvider('realChangeTypes')]
    public function testRealTypeChangeIsKept(string $mapped): void
    {
        $diff = $this->compare($mapped);

        self::assertFalse($diff->isEmpty());
        self::assertNotSame([], $this->platform->getAlterTableSQL($diff));
    }

    public function testPrecisedMappingStillComparesPrecision(): void
    {
        $old = new Table('t');
        $old->addColumn('v', PrecisedDatePointType::NAME, ['scale' => 3]);
        $new = new Table('t');
        $new->addColumn('v', PrecisedDatePointType::NAME);

        self::assertSame(
            ['ALTER TABLE t ALTER v TYPE TIMESTAMP(6) WITHOUT TIME ZONE'],
            $this->platform->getAlterTableSQL($this->comparator->compareTables($old, $new)),
        );
    }

    private function compare(string $mapped): \Doctrine\DBAL\Schema\TableDiff
    {
        $old = new Table('t');
        $old->addColumn('v', PrecisedDatePointType::NAME, ['scale' => 6]);
        $new = new Table('t');
        $new->addColumn('v', $mapped);

        return $this->comparator->compareTables($old, $new);
    }
}
