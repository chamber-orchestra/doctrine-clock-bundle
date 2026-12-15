<?php

declare(strict_types=1);

/*
 * This file is part of the ChamberOrchestra package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ChamberOrchestra\DoctrineClockBundle\Schema;

use ChamberOrchestra\DoctrineClockBundle\Type\DateTimeType as ClockDateTimeType;
use ChamberOrchestra\DoctrineClockBundle\Type\PrecisedDatePointType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQL\Comparator;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ComparatorConfig;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Doctrine\DBAL\Schema\SchemaManagerFactory;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableDiff;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\DateTimeType;
use Doctrine\DBAL\Types\Type;

/**
 * Opt-in (doctrine.dbal.connections.*.schema_manager_factory). DBAL introspects every PostgreSQL TIMESTAMP(n)
 * as a scale-0 datetime_immutable, so TIMESTAMP(1..6) columns always show up in schema diffs. This factory
 * reads the fractional precision from the catalogue type and reports such columns as precised_date_point.
 * Introspection cannot see the mapping, so the comparator then ignores the precision of a column whose mapped
 * type is a plain datetime(_immutable) (any other mapped type stays a real diff) (as DBAL always did): a plain TIMESTAMP(0)-mapped column is never narrowed.
 */
final class PrecisionAwareSchemaManagerFactory implements SchemaManagerFactory
{
    /**
     * @return AbstractSchemaManager<PostgreSQLPlatform>|PostgreSQLSchemaManager
     */
    public function createSchemaManager(Connection $connection): AbstractSchemaManager
    {
        $platform = $connection->getDatabasePlatform();
        if (!$platform instanceof PostgreSQLPlatform) {
            return $platform->createSchemaManager($connection);
        }

        return new class($connection, $platform) extends PostgreSQLSchemaManager {
            public function createComparator(/* ComparatorConfig $config = new ComparatorConfig() */): Comparator
            {
                $config = \func_num_args() > 0 ? \func_get_arg(0) : new ComparatorConfig();
                \assert($config instanceof ComparatorConfig);

                return new class($this->platform, $config) extends Comparator {
                    public function compareTables(Table $oldTable, Table $newTable): TableDiff
                    {
                        $oldTable = clone $oldTable;
                        foreach ($oldTable->getColumns() as $column) {
                            $name = $column->getName();
                            if ($column->getType() instanceof PrecisedDatePointType
                                && $newTable->hasColumn($name)
                                && self::isPlainDateTime($newTable->getColumn($name)->getType())) {
                                $mapped = $newTable->getColumn($name);
                                $column->setType($mapped->getType());
                                $column->setScale($mapped->getScale());
                            }
                        }

                        return parent::compareTables($oldTable, $newTable);
                    }

                    // only datetime mappings (DBAL datetime, datetime_immutable and subclasses) ignore precision; text, int, date, timestamptz etc. are real changes
                    private static function isPlainDateTime(Type $type): bool
                    {
                        return $type instanceof DateTimeType || $type instanceof DateTimeImmutableType || $type instanceof ClockDateTimeType; // the bundle's own mutable type no longer extends the one of DBAL
                    }
                };
            }

            protected function _getPortableTableColumnDefinition(array $tableColumn): Column
            {
                $column = parent::_getPortableTableColumnDefinition($tableColumn);
                $tableColumn = \array_change_key_case($tableColumn, \CASE_LOWER);

                // "timestamp(3) without time zone"; timestamptz is a different DBAL type and is left alone
                if (\is_string($tableColumn['complete_type'] ?? null)
                    && 1 === \preg_match('/^timestamp\((\d)\) without time zone$/', $tableColumn['complete_type'], $m)
                    && (int) $m[1] > 0) {
                    $column->setType(Type::getType(PrecisedDatePointType::NAME));
                    $column->setScale((int) $m[1]);
                }

                return $column;
            }
        };
    }
}
