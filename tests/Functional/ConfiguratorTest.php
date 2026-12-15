<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Pages\Dashboard;
use MoonShine\ColorManager\Palettes\NeutralPalette;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Symfony\DependencyInjection\Endpoints;
use MoonShine\Symfony\DependencyInjection\Configurator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ConfiguratorTest extends FunctionalTestCase
{
    private function config(array $items = [], ?RequestStack $stack = null): Configurator
    {
        return new Configurator(static::getContainer(), $items, '/tmp/moonshine-cache', $stack ?? new RequestStack());
    }

    public function testLocaleOutsideRequestIsTheKernelDefault(): void
    {
        $container = static::getContainer();

        self::assertSame(
            $container->getParameter('kernel.default_locale'),
            $container->get(ConfiguratorContract::class)->getLocale(),
        );
    }

    public function testLocaleFollowsTheCurrentRequest(): void
    {
        $stack = new RequestStack();
        $request = new Request();
        $request->setLocale('ru');
        $stack->push($request);

        self::assertSame('ru', $this->config(['locale' => 'en'], $stack)->getLocale());
        self::assertSame('en', $this->config(['locale' => 'en'])->getLocale());
    }

    public function testCompiledViewsLiveInTheCacheDir(): void
    {
        $container = static::getContainer();
        $compiled = $container->get(ConfiguratorContract::class)->get('view.compiled');

        self::assertStringStartsWith($container->getParameter('kernel.cache_dir'), $compiled);
        self::assertSame('/tmp/moonshine-cache/views', $this->config()->get('view.compiled'));
    }

    public function testLocalesAcceptListAndMap(): void
    {
        self::assertSame(['en' => 'en', 'ru' => 'ru'], $this->config(['locales' => ['en', 'ru']])->getLocales());
        self::assertSame(['en' => 'English'], $this->config(['locales' => ['en' => 'English']])->getLocales());
        self::assertSame([], $this->config()->getLocales());
        self::assertSame('_lang', $this->config()->getLocaleKey());
        self::assertSame('lang', $this->config(['locale_key' => 'lang'])->getLocaleKey());
    }

    public function testSimpleGetters(): void
    {
        $config = $this->config([
            'palette' => 'App\\Palette',
            'disk' => 'local',
            'disk_options' => ['visibility' => 'private'],
            'logo' => '/big.svg',
            'logo_small' => '/small.svg',
            'allowed_extensions' => ['png', 'pdf'],
            'pages' => ['dashboard' => null, 'profile' => 'App\\Profile'],
        ]);

        self::assertSame('App\\Palette', $config->getPalette());
        self::assertSame('local', $config->getDisk());
        self::assertSame(['visibility' => 'private'], $config->getDiskOptions());
        self::assertSame('/big.svg', $config->getLogo());
        self::assertSame('/small.svg', $config->getLogo(true));
        self::assertSame(['png', 'pdf'], $config->getAllowedExtensions());
        self::assertSame(['App\\Profile'], $config->getPages());

        $fallback = $this->config(['logo' => '/big.svg']);
        self::assertSame('/big.svg', $fallback->getLogo(true));
    }

    public function testDefaultsFromTheBundleConfiguration(): void
    {
        $config = static::getContainer()->get(ConfiguratorContract::class);

        self::assertSame(NeutralPalette::class, $config->getPalette());
        self::assertSame('public', $config->getDisk());
        self::assertTrue($config->isEscapeLabel());
        self::assertTrue($config->isEscapeValueOnApply());
        self::assertTrue($config->isUseNotifications());
        self::assertSame([], $config->getPages());
    }

    public function testEscapeFlagsAndAuthSwitches(): void
    {
        $config = $this->config(['escapes' => ['label' => false, 'value' => false], 'use_notifications' => false]);

        self::assertFalse($config->isEscapeLabel());
        self::assertFalse($config->isEscapeValue());
        self::assertTrue($config->isEscapeHint());
        self::assertFalse($config->isUseNotifications());
        self::assertFalse($this->config(['auth' => ['enabled' => false]])->isAuthEnabled());
        self::assertFalse($this->config(['auth' => ['enabled' => false]])->isUseProfile());
        self::assertTrue($this->config(['auth' => ['enabled' => true]])->isAuthEnabled());
        self::assertFalse($this->config(['auth' => ['enabled' => true], 'use_profile' => false])->isUseProfile());
    }

    public function testHomeIsTheDashboardByDefault(): void
    {
        $core = static::getContainer()->get(CoreContract::class);

        self::assertSame('/admin', $core->getRouter()->getEndpoints()->home());
    }

    public function testHomeUrlAndHomeRouteOverrideTheDefault(): void
    {
        $container = static::getContainer();
        $router = $container->get(CoreContract::class)->getRouter();
        $urlGenerator = $container->get('router');

        self::assertSame('/custom', (new Endpoints($router, $this->config(['home_url' => '/custom']), $urlGenerator))->home());
        self::assertSame('/admin/login', (new Endpoints($router, $this->config(['home_route' => 'moonshine.login']), $urlGenerator))->home());
        self::assertSame('/admin', (new Endpoints($router, $this->config(['home_route' => 'moonshine.index', 'home_url' => '']), $urlGenerator))->home());
    }

    public function testHomeRouteOutsideMoonShineUsesTheUrlGenerator(): void
    {
        $router = static::getContainer()->get(CoreContract::class)->getRouter();
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnMap([['app_home', [], UrlGeneratorInterface::ABSOLUTE_PATH, '/start']]);

        self::assertSame('/start', (new Endpoints($router, $this->config(['home_route' => 'app_home']), $urlGenerator))->home());
    }

    public function testGetPageFallsBackToTheDefaultClass(): void
    {
        self::assertInstanceOf(Dashboard::class, $this->config()->getPage('dashboard', Dashboard::class));
    }
}
