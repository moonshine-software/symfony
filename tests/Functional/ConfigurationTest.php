<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Symfony\MoonShineSymfonyBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class ConfigurationTest extends FunctionalTestCase
{
    public function testParameterDefaults(): void
    {
        $container = static::getContainer();

        self::assertSame('admin', $container->getParameter('moonshine.prefix'));
        self::assertSame('page', $container->getParameter('moonshine.page_prefix'));
        self::assertSame('resource', $container->getParameter('moonshine.resource_prefix'));
        self::assertNull($container->getParameter('moonshine.domain'));
        self::assertTrue($container->getParameter('moonshine.use_routes'));
        self::assertSame($container->getParameter('kernel.cache_dir') . '/moonshine', $container->getParameter('moonshine.cache_dir'));
    }

    /** @param list<array<string, mixed>> $configs */
    private function process(array $configs): array
    {
        $configuration = (new MoonShineSymfonyBundle())
            ->getContainerExtension()
            ->getConfiguration([], new ContainerBuilder());

        return (new Processor())->processConfiguration($configuration, $configs);
    }

    public function testUnknownKeyIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([['middleware' => []]]);
    }

    public function testLocalesKeepTheirShape(): void
    {
        self::assertSame(['en', 'ru'], $this->process([['locales' => ['en', 'ru']]])['locales']);
        self::assertSame(['en' => 'English'], $this->process([['locales' => ['en' => 'English']]])['locales']);
    }

    public function testPrefixesAreTrimmed(): void
    {
        $config = $this->process([['prefix' => '/x/', 'page_prefix' => '/p/', 'resource_prefix' => 'r/']]);

        self::assertSame(['x', 'p', 'r'], [$config['prefix'], $config['page_prefix'], $config['resource_prefix']]);
        self::assertSame('', $this->process([['prefix' => '/']])['prefix']);
    }

    public function testParametersAreDefinedWhileBundlesPrepend(): void
    {
        $bundle = new MoonShineSymfonyBundle();
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.cache_dir', '/cache');
        $builder->registerExtension($bundle->getContainerExtension());
        $builder->loadFromExtension('moonshine', ['prefix' => '/panel/', 'domain' => 'admin.test']);
        $builder->loadFromExtension('moonshine', [
            'page_prefix' => 'p',
            'use_routes' => '%env(bool:MOONSHINE_TEST_ROUTES)%',
        ]);

        $instanceof = [];
        $bundle->prependExtension(
            new ContainerConfigurator($builder, new PhpFileLoader($builder, new FileLocator()), $instanceof, '', ''),
            $builder,
        );

        self::assertSame('panel', $builder->getParameter('moonshine.prefix'));
        self::assertSame('p', $builder->getParameter('moonshine.page_prefix'));
        self::assertSame('resource', $builder->getParameter('moonshine.resource_prefix'));
        self::assertSame('admin.test', $builder->getParameter('moonshine.domain'));
        self::assertSame('%kernel.cache_dir%/moonshine', $builder->getParameter('moonshine.cache_dir'));
        self::assertSame('%env(bool:MOONSHINE_TEST_ROUTES)%', $builder->getParameter('moonshine.use_routes'));
    }

    public function testProductionFlagFollowsDebug(): void
    {
        self::assertFalse(static::getContainer()->get(CoreContract::class)->isProduction());
        self::assertTrue(static::getContainer()->get(CoreContract::class)->runningUnitTests());

        $this->bootClient(['debug' => false]);

        self::assertTrue(static::getContainer()->get(CoreContract::class)->isProduction());
    }
}
