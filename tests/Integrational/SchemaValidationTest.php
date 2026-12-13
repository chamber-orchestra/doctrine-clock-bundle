<?php

declare(strict_types=1);

namespace Tests\Integrational;

use Doctrine\ORM\Tools\SchemaTool;

final class SchemaValidationTest extends DoctrineTestCase
{
    public function testSchemaIsInSync(): void
    {
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($this->entityManager);

        $sql = $tool->getUpdateSchemaSql($metadata);

        self::assertSame([], $sql);
    }

    public function testRealPrecisionDriftIsStillReported(): void
    {
        $connection = $this->entityManager->getConnection();
        if (!$connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
            self::markTestSkipped('PostgreSQL only.');
        }

        // a column created by the old TIMESTAMP(0) migration must still produce the ALTER, not be masked
        $connection->executeStatement('ALTER TABLE precised_timestamped_entities ALTER createdDatetime TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $sql = (new SchemaTool($this->entityManager))->getUpdateSchemaSql($this->entityManager->getMetadataFactory()->getAllMetadata());

        self::assertSame(['ALTER TABLE precised_timestamped_entities ALTER createdDatetime TYPE TIMESTAMP(6) WITHOUT TIME ZONE'], $sql);
    }

    public function testPlainTimestampColumnIsNotTouchedByThePrecisionAwareFactory(): void
    {
        $connection = $this->entityManager->getConnection();
        if (!$connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
            self::markTestSkipped('PostgreSQL only.');
        }

        // timestamped_entities maps datetime_immutable (declared TIMESTAMP(0)); DBAL ignored the precision of such columns
        $connection->executeStatement('ALTER TABLE timestamped_entities ALTER createdDatetime TYPE TIMESTAMP(6) WITHOUT TIME ZONE');
        $sql = (new SchemaTool($this->entityManager))->getUpdateSchemaSql($this->entityManager->getMetadataFactory()->getAllMetadata());

        self::assertSame([], $sql);
    }

    public function testRealTypeChangeOfPrecisedColumnIsNotMasked(): void
    {
        $connection = $this->entityManager->getConnection();
        if (!$connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
            self::markTestSkipped('PostgreSQL only.');
        }

        // real TIMESTAMP(6) column in the database vs a mapping that now says text
        $manager = $connection->createSchemaManager();
        $old = $manager->introspectTable('precised_timestamped_entities');
        $new = new \Doctrine\DBAL\Schema\Table('precised_timestamped_entities');
        $new->addColumn('createdDatetime', 'text');
        $diff = $manager->createComparator()->compareTables($old, $new);

        self::assertFalse($diff->isEmpty());
        self::assertStringContainsString('createdDatetime', \implode(';', $connection->getDatabasePlatform()->getAlterTableSQL($diff)));
    }
}
