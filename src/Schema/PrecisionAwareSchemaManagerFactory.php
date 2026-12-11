<?php

declare(strict_types=1);

/*
 * This file is part of the ChamberOrchestra package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ChamberOrchestra\DoctrineClockBundle\Schema;

use ChamberOrchestra\DoctrineClockBundle\Type\PrecisedDatePointType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Doctrine\DBAL\Schema\SchemaManagerFactory;
use Doctrine\DBAL\Types\Type;

/**
 * Opt-in (doctrine.dbal.connections.*.schema_manager_factory). DBAL introspects every PostgreSQL TIMESTAMP(n)
 * as a scale-0 datetime_immutable, so TIMESTAMP(1..6) columns always show up in schema diffs. This factory
 * reads the fractional precision from the catalogue type and reports such columns as precised_date_point.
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
