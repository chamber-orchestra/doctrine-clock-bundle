<?php

declare(strict_types=1);

/*
 * This file is part of the ChamberOrchestra package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ChamberOrchestra\DoctrineClockBundle\Type;

use ChamberOrchestra\DoctrineClockBundle\Type\Exception\ConversionException;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Type;
use Symfony\Component\Clock\DatePoint;

/**
 * DatePoint column that keeps microseconds. Symfony's DatePointType is final and uses the
 * seconds-only DBAL format, so a scale: 6 column still stores whole seconds.
 */
final class PrecisedDatePointType extends Type
{
    public const NAME = 'precised_date_point';

    private const FORMAT = 'Y-m-d H:i:s.u';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        if ($platform instanceof PostgreSQLPlatform) {
            // DBAL defaults scale to 0. Keep microseconds when no precision is specified.
            $scale = $column['scale'] ?? 0;
            if (!\is_int($scale) || $scale < 0 || $scale > 6) {
                throw new \InvalidArgumentException(\sprintf('PostgreSQL TIMESTAMP scale must be an integer between 0 and 6, %s given.', \var_export($scale, true)));
            }

            return 'TIMESTAMP('.(0 < $scale ? $scale : 6).') WITHOUT TIME ZONE';
        }

        return $platform->getDateTimeTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(self::FORMAT);
        }

        throw ConversionException::conversionFailedInvalidType($value, self::NAME, ['null', \DateTimeInterface::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?DatePoint
    {
        if (null === $value || $value instanceof DatePoint) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return DatePoint::createFromInterface($value);
        }

        if (!\is_string($value)) {
            throw ConversionException::conversionFailedInvalidType($value, self::NAME, ['null', 'string', DatePoint::class]);
        }

        // PostgreSQL drops a zero fraction and trailing zeros, so the format depends on the value.
        $dateTime = \DateTimeImmutable::createFromFormat(\str_contains($value, '.') ? self::FORMAT : 'Y-m-d H:i:s', $value);
        if (false === $dateTime) {
            throw ConversionException::conversionFailedFormat($value, self::NAME, self::FORMAT);
        }

        return DatePoint::createFromInterface($dateTime);
    }
}
