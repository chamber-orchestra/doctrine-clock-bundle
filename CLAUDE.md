# CLAUDE.md

## Doctrine Clock Bundle

This Symfony 8.2 bundle supplies Doctrine timestamp traits, clock-aware listeners and DBAL types for PHP 8.5 and later. Mapping code lives under `src/`. The integration kernel is in `tests/Integrational/TestKernel.php`.

## Development

Run `composer install`, then `composer test`, `composer analyse` and `composer cs-check`. Use the injected Symfony clock for deterministic lifecycle tests. Follow the migration instructions in README.md when changing column declarations.

## Regression checks for 8.2.4

Keep null and existing DatePoint values intact. Test whole seconds, fractional seconds with trailing zeros and malformed input in `PrecisedDatePointTypeTest`. Set `CLOCK_TEST_DATABASE_URL` to a dedicated PostgreSQL database for `PrecisedDatePointRoundTripTest`. SQLite alone cannot verify column precision.
