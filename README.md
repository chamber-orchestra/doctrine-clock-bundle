[![PHP Composer](https://github.com/chamber-orchestra/doctrine-clock-bundle/actions/workflows/php.yml/badge.svg)](https://github.com/chamber-orchestra/doctrine-clock-bundle/actions/workflows/php.yml)
[![codecov](https://codecov.io/gh/chamber-orchestra/doctrine-clock-bundle/graph/badge.svg)](https://codecov.io/gh/chamber-orchestra/doctrine-clock-bundle)
[![PHPStan](https://img.shields.io/badge/PHPStan-max-brightgreen)](https://phpstan.org/)
[![Latest Stable Version](https://poser.pugx.org/chamber-orchestra/doctrine-clock-bundle/v)](https://packagist.org/packages/chamber-orchestra/doctrine-clock-bundle)
[![License](https://poser.pugx.org/chamber-orchestra/doctrine-clock-bundle/license)](https://packagist.org/packages/chamber-orchestra/doctrine-clock-bundle)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-blue?logo=php)
![Doctrine ORM 3](https://img.shields.io/badge/Doctrine%20ORM-3-orange?logo=doctrine)
![Symfony 8](https://img.shields.io/badge/Symfony-8-purple?logo=symfony)

# Doctrine Clock Bundle

A Symfony bundle that automatically manages `createdDatetime` and `updatedDatetime` fields on Doctrine ORM entities using PHP attributes and `symfony/clock` `DatePoint`.

Drop `#[CreateTimestamp]` / `#[UpdateTimestamp]` on any entity property (or use the provided traits) and the bundle handles the rest -- no interfaces, no manual event wiring.

## 8.2.4 — PostgreSQL timestamps

The `precised_date_point` type hydrates Symfony `DatePoint` values directly. Use an integer scale from 1 to 6. An omitted or zero scale keeps six fractional digits. Other scales now fail during SQL declaration.

[Changes since v8.2.3](https://github.com/chamber-orchestra/doctrine-clock-bundle/compare/v8.2.3...v8.2.4)

## Requirements

- PHP 8.5+
- Symfony 8.2
- Doctrine ORM 3.6+

## Installation

```bash
composer require chamber-orchestra/doctrine-clock-bundle
```

If you are not using Symfony Flex, register the bundles manually:

```php
// config/bundles.php
return [
    ChamberOrchestra\MetadataBundle\ChamberOrchestraMetadataBundle::class => ['all' => true],
    ChamberOrchestra\DoctrineClockBundle\ChamberOrchestraDoctrineClockBundle::class => ['all' => true],
];
```

## Quick Start

Use the provided traits to add timestamp fields to your entities:

```php
use ChamberOrchestra\DoctrineClockBundle\Entity\TimestampTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Article
{
    use TimestampTrait; // adds createdDatetime + updatedDatetime

    // ... your fields
}
```

That's it. On `persist`, both fields are set to the current `DatePoint`. On `update`, only `updatedDatetime` is refreshed. Manually pre-populated values are preserved on insert.

## Available Traits

| Trait | Fields | Column precision |
|---|---|---|
| `TimestampTrait` | `createdDatetime` + `updatedDatetime` | seconds |
| `TimestampCreateTrait` | `createdDatetime` only | seconds |
| `TimestampUpdateTrait` | `updatedDatetime` only | seconds |
| `PrecisedTimestampTrait` | `createdDatetime` + `updatedDatetime` | microseconds (`precised_date_point`, TIMESTAMP(6)) |
| `PrecisedTimestampCreateTrait` | `createdDatetime` only | microseconds (`precised_date_point`, TIMESTAMP(6)) |
| `PrecisedTimestampUpdateTrait` | `updatedDatetime` only | microseconds (`precised_date_point`, TIMESTAMP(6)) |

## Using Attributes Directly

If you prefer full control over your entity properties, use the attributes without traits:

```php
use ChamberOrchestra\DoctrineClockBundle\Mapping\Attribute\CreateTimestamp;
use ChamberOrchestra\DoctrineClockBundle\Mapping\Attribute\UpdateTimestamp;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity]
class Article
{
    #[CreateTimestamp]
    #[ORM\Column(type: 'date_point', nullable: false)]
    private DatePoint $createdAt;

    #[UpdateTimestamp]
    #[ORM\Column(type: 'date_point', nullable: false)]
    private DatePoint $modifiedAt;

    // ... getters, setters
}
```

Multiple fields with the same attribute are supported -- e.g. two `#[CreateTimestamp]` properties will both be set on insert.

## Behaviour

| Event | `#[CreateTimestamp]` | `#[UpdateTimestamp]` |
|---|---|---|
| `prePersist` | Set if `null` | Set if `null` |
| `preUpdate` | Not touched | Always overwritten |

## Custom DBAL Types (Optional)

The bundle ships DBAL type overrides for improved timestamp precision and decimal handling:

```yaml
# config/packages/doctrine.yaml
doctrine:
    dbal:
        types:
            datetime: ChamberOrchestra\DoctrineClockBundle\Type\DateTimeType
            datetime_immutable: ChamberOrchestra\DoctrineClockBundle\Type\DateTimeImmutableType
            decimal: ChamberOrchestra\DoctrineClockBundle\Type\DecimalType
```

The immutable types hydrate database timestamps directly into `DatePoint`. The `datetime_immutable` override also accepts ISO 8601 timestamps with an offset. A timestamp containing a NUL byte raises a DBAL `ConversionException` in the mutable and immutable types.

## Microsecond precision (`precised_date_point`)

Symfony's `date_point` type is final and stores whole seconds even with `scale: 6`. The bundle therefore registers
its own DBAL type `precised_date_point` (`PrecisedDatePointType`, returns `DatePoint`, PostgreSQL `TIMESTAMP(6)`)
and the `Precised*` traits use it. Use it in your own entities with `#[ORM\Column(type: 'precised_date_point', scale: 6)]`.

**Migrating existing `Precised*Trait` columns (not applied automatically).** They were created as
`TIMESTAMP(0)` and already hold seconds only; the lost fractions cannot be recovered. Run per table/column:

```sql
ALTER TABLE my_table
    ALTER COLUMN created_datetime TYPE TIMESTAMP(6) WITHOUT TIME ZONE,
    ALTER COLUMN updated_datetime TYPE TIMESTAMP(6) WITHOUT TIME ZONE;
```

**Schema diff noise (opt-in fix).** DBAL introspects every PostgreSQL `TIMESTAMP(n)` as a scale-0 `datetime_immutable`
(`PostgreSQLSchemaManager` never reads the fractional precision), and the schema comparator compares column declarations,
so by default `doctrine:schema:update` / `migrations:diff` keep proposing `ALTER ... TYPE TIMESTAMP(6)` for every
`precised_date_point` column and for `datetime*` columns with `scale` 1-6. A type or type-mapping registration cannot fix
this because the precision is lost before the types are consulted. Enable the bundled schema manager factory instead:

```yaml
doctrine:
    dbal:
        schema_manager_factory: ChamberOrchestra\DoctrineClockBundle\Schema\PrecisionAwareSchemaManagerFactory
```

It reads the precision from the catalogue type and reports `TIMESTAMP(1..6) WITHOUT TIME ZONE` columns as
`precised_date_point` with that scale. A column whose mapped type is not `precised_date_point` (for example a plain
`datetime_immutable` over a `TIMESTAMP(6)` column) is not affected: its precision is ignored as DBAL always did, so no
`ALTER ... TYPE TIMESTAMP(0)` narrowing is generated (`SchemaValidationTest`). Genuine drift is still reported (a column still at `TIMESTAMP(0)` produces the
`ALTER`, see `SchemaValidationTest`). Do not enable it if you already set your own `schema_manager_factory`; without it
the old behaviour remains and the spurious `ALTER ... TYPE TIMESTAMP(6)` statements must be removed from generated migrations by hand.

**Upgrade note: `scale` is now honoured.** On PostgreSQL `precised_date_point` used to always declare `TIMESTAMP(6)`;
it now accepts integer scales 0–6 and rejects invalid precision before generating SQL. The DBAL default of 0 still means 6. A mapping with
`scale: 3` over a table created earlier as `TIMESTAMP(6)` therefore makes `schema:update` / `migrations:diff` propose
`ALTER ... TYPE TIMESTAMP(3)`, which rounds the stored microseconds (values are still written with `.u`). Review such
statements, or change the mapping to `scale: 6` to keep the existing column.

The optional `datetime` / `datetime_immutable` overrides now parse seconds-only values (as PostgreSQL returns them)
directly instead of through an exception fallback.

Tests: set `CLOCK_TEST_DATABASE_URL` (e.g. `pgsql://user:pass@host:5432/db`) to run the integration suite on
PostgreSQL; the precision tests are skipped on the default SQLite.

## Development

```bash
composer test        # PHPUnit
composer analyse     # PHPStan (level max)
composer cs-check    # PHP CS Fixer (dry-run)
composer cs-fix      # PHP CS Fixer (apply)
```

## License

MIT -- see [LICENSE](LICENSE).
