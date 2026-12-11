<?php

declare(strict_types=1);

namespace Tests\Integrational;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Symfony\Component\Clock\DatePoint;
use Tests\Fixtures\Entity\PrecisedManualTimestampEntity;
use Tests\Fixtures\Entity\PrecisedTimestampedEntity;

/**
 * Needs PostgreSQL: set CLOCK_TEST_DATABASE_URL (SQLite stores strings and cannot prove column precision).
 */
final class PrecisedDatePointRoundTripTest extends DoctrineTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!$this->entityManager->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::markTestSkipped('Requires PostgreSQL (CLOCK_TEST_DATABASE_URL).');
        }
    }

    public function testDatePointPrecisionIsPreserved(): void
    {
        $entity = new PrecisedManualTimestampEntity(
            new DatePoint('2024-01-01 10:11:12.123456'),
            new DatePoint('2024-01-01 10:11:12.654321'),
        );

        $this->entityManager->persist($entity);
        $this->entityManager->flush();
        $id = $entity->getId();
        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(PrecisedManualTimestampEntity::class, $id);

        self::assertInstanceOf(PrecisedManualTimestampEntity::class, $reloaded);
        self::assertInstanceOf(DatePoint::class, $reloaded->getCreatedDatetime());
        self::assertSame('2024-01-01 10:11:12.123456', $reloaded->getCreatedDatetime()->format('Y-m-d H:i:s.u'));
        self::assertSame('2024-01-01 10:11:12.654321', $reloaded->getUpdatedDatetime()->format('Y-m-d H:i:s.u'));
    }

    public function testValuesWithoutFractionRoundTrip(): void
    {
        $entity = new PrecisedManualTimestampEntity(
            new DatePoint('2024-01-01 10:11:12'),
            new DatePoint('2024-01-01 10:11:12.500000'),
        );

        $this->entityManager->persist($entity);
        $this->entityManager->flush();
        $id = $entity->getId();
        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(PrecisedManualTimestampEntity::class, $id);

        self::assertSame('2024-01-01 10:11:12.000000', $reloaded->getCreatedDatetime()->format('Y-m-d H:i:s.u'));
        self::assertSame('2024-01-01 10:11:12.500000', $reloaded->getUpdatedDatetime()->format('Y-m-d H:i:s.u'));
    }

    public function testTraitsGeneratedTimestampsKeepMicroseconds(): void
    {
        $this->getClock()->modify('2024-03-04 05:06:07.765432');
        $entity = new PrecisedTimestampedEntity('a');

        $this->entityManager->persist($entity);
        $this->entityManager->flush();
        $id = $entity->getId();
        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(PrecisedTimestampedEntity::class, $id);

        self::assertSame('2024-03-04 05:06:07.765432', $reloaded->getCreatedDatetime()->format('Y-m-d H:i:s.u'));
        self::assertSame('2024-03-04 05:06:07.765432', $reloaded->getUpdatedDatetime()->format('Y-m-d H:i:s.u'));
    }

    public function testColumnsAreTimestamp6(): void
    {
        $rows = $this->entityManager->getConnection()->fetchAllKeyValue(
            "SELECT column_name, datetime_precision FROM information_schema.columns WHERE table_name = 'precised_manual_timestamp_entities' AND column_name IN ('createddatetime', 'updateddatetime', 'created_datetime')",
        );

        self::assertNotEmpty($rows);
        foreach ($rows as $precision) {
            self::assertSame(6, (int) $precision);
        }
    }

    public function testNullRoundTrip(): void
    {
        $type = \Doctrine\DBAL\Types\Type::getType('precised_date_point');
        $platform = $this->entityManager->getConnection()->getDatabasePlatform();

        self::assertNull($type->convertToDatabaseValue(null, $platform));
        self::assertNull($type->convertToPHPValue(null, $platform));
    }
}
