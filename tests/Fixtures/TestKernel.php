<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Fixtures;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use MoonShine\Symfony\MoonShineSymfonyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string USERNAME = 'admin';

    public const string PASSWORD = 'secret';

    public const string EDITOR = 'editor';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        // SecurityBundle first, as in an application: its patterns read the moonshine.* parameters
        yield new SecurityBundle();
        yield new MoonShineSymfonyBundle();
        yield new DoctrineBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return $this->varDir() . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->varDir() . '/log';
    }

    /** One directory per environment and debug flag: a container compiled without debug is never rebuilt */
    private function varDir(): string
    {
        return sys_get_temp_dir() . '/moonshine-symfony-tests/' . $this->environment . ($this->debug ? '' : '-nodebug');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            // test-only catalogues; the bundle itself ships only the English one
            'translator' => ['paths' => [__DIR__ . '/translations']],
        ] + ($this->environment === 'ru_default' ? ['default_locale' => 'ru'] : []));

        $container->extension('moonshine', match ($this->environment) {
            'prefixed' => [
                'prefix' => 'backoffice/panel',
                'page_prefix' => 'p',
                'resource_prefix' => 'r',
                'domain' => 'admin.example.test',
            ],
            'envprefix' => ['prefix' => '%env(MOONSHINE_TEST_PREFIX)%', 'domain' => '%env(MOONSHINE_TEST_DOMAIN)%'],
            // an absent directory is skipped; 'lang' is relative to the project directory
            default => ['locales' => ['en', 'ru'], 'lang_paths' => ['lang', __DIR__ . '/lang-missing']],
        });

        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => [
                'users' => ['memory' => ['users' => [
                    self::USERNAME => ['password' => self::PASSWORD, 'roles' => ['ROLE_ADMIN']],
                    self::EDITOR => ['password' => self::PASSWORD, 'roles' => ['ROLE_ADMIN']],
                ]]],
            ],
            'firewalls' => [
                'moonshine' => [
                    'pattern' => '^/%moonshine.prefix%',
                    'provider' => 'users',
                    'form_login' => [
                        'login_path' => 'moonshine.login',
                        'check_path' => 'moonshine.authenticate',
                        'username_parameter' => 'username',
                        'password_parameter' => 'password',
                        'enable_csrf' => true,
                        'csrf_parameter' => '_token',
                        'csrf_token_id' => 'moonshine',
                        'default_target_path' => 'moonshine.index',
                    ],
                    'logout' => ['path' => 'moonshine.logout', 'target' => 'moonshine.login'],
                ],
            ],
            'access_control' => [
                ['path' => '^/%moonshine.prefix%/login', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/%moonshine.prefix%', 'roles' => 'ROLE_ADMIN'],
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => ['url' => getenv('TEST_DATABASE_URL') ?: 'sqlite:///%kernel.cache_dir%/test.db'],
            'orm' => [
                'mappings' => [
                    'Fixtures' => [
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'MoonShine\\Symfony\\Tests\\Fixtures\\Entity',
                        'is_bundle' => false,
                    ],
                ],
            ],
        ]);

        $container->services()
            ->defaults()->autowire()->autoconfigure()
            ->load('App\\MoonShine\\', __DIR__ . '/MoonShine/');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'moonshine.routes');
        $routes->import('routing.controllers');
    }
}
