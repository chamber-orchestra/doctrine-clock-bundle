<?php

declare(strict_types=1);

namespace Tests\Unit\DependencyInjection;

use ChamberOrchestra\DoctrineClockBundle\DependencyInjection\ChamberOrchestraDoctrineClockExtension;
use ChamberOrchestra\DoctrineClockBundle\EventSubscriber\TimestampSubscriber;
use ChamberOrchestra\DoctrineClockBundle\Mapping\Driver\TimestampDriver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ChamberOrchestraDoctrineClockExtensionTest extends TestCase
{
    public function testLoadsServices(): void
    {
        $container = new ContainerBuilder();
        $extension = new ChamberOrchestraDoctrineClockExtension();

        $extension->load([], $container);

        self::assertTrue($container->hasDefinition(TimestampSubscriber::class));
        self::assertTrue($container->hasDefinition(TimestampDriver::class));
        self::assertTrue($container->getDefinition(TimestampSubscriber::class)->isAutoconfigured());
        self::assertTrue($container->getDefinition(TimestampDriver::class)->isAutoconfigured());
    }

    public function testPrependsPrecisedDatePointType(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends \Symfony\Component\DependencyInjection\Extension\Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        });

        (new ChamberOrchestraDoctrineClockExtension())->prepend($container);

        self::assertSame(
            \ChamberOrchestra\DoctrineClockBundle\Type\PrecisedDatePointType::class,
            $container->getExtensionConfig('doctrine')[0]['dbal']['types']['precised_date_point'],
        );
    }
}
