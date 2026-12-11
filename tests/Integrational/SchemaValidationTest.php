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

        if ($this->entityManager->getConnection()->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
            // DBAL introspects TIMESTAMP(6) as a scale-0 datetime_immutable, so these columns always show up as a diff
            $sql = \array_values(\array_filter($sql, static fn (string $q): bool => !\str_ends_with($q, ' TYPE TIMESTAMP(6) WITHOUT TIME ZONE')));
        }

        self::assertSame([], $sql);
    }
}
