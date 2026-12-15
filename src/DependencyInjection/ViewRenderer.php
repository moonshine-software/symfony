<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use Composer\InstalledVersions;
use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\DynamicComponent;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Illuminate\View\View;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\ViewRendererContract;
use MoonShine\Symfony\Security\Csrf;
use Symfony\Component\DependencyInjection\Container as SymfonyContainer;

final class ViewRenderer implements ViewRendererContract
{
    public function __construct(private SymfonyContainer $container) {}

    public function render(string $view, array $data = []): Renderable
    {
        $projectDir = $this->container->get('kernel')?->getProjectDir();
        $root = InstalledVersions::getInstallPath('moonshine/ui');

        $path = $root . '/resources/views';
        $pathAnonymous = $root . '/resources/views/components';

        $config = $this->container->get(ConfiguratorContract::class);
        $cache = $config->get('view.compiled');

        $compiler = new BladeCompiler(
            files: new Filesystem(),
            cachePath: $cache,
        );

        $compiler->componentNamespace('MoonShine\UI\Components', 'moonshine');
        $compiler->anonymousComponentNamespace($pathAnonymous, 'moonshine');


        $compiler->directive(
            'csrf',
            static fn (): string => '<input type="hidden" name="_token" value="<?php echo e($__env->shared(\'csrf_token\', \'\')); ?>">'
        );
        $compiler->directive(
            'defineEvent',
            static fn ($e): string => "<?php echo MoonShine\Support\AlpineJs::eventBlade($e); ?>"
        );

        $compiler->directive(
            'defineEventWhen',
            static fn ($e): string => "<?php echo MoonShine\Support\AlpineJs::eventBladeWhen($e); ?>"
        );

        $blade = new CompilerEngine(
            compiler: $compiler,
            files: new Filesystem()
        );


        $engines = new EngineResolver();
        $engines->register('blade', fn () => $blade);

        $factory = new Factory(
            engines: $engines,
            finder: new FileViewFinder(
                files: new Filesystem(),
                paths: [$path, $pathAnonymous],
                extensions: ['blade.php']
            ),
            events: new Dispatcher(),
        );

        $factory->share('csrf_token', $this->container->get(Csrf::class)->token());

        $factory = $factory->addNamespace('moonshine', $path);
        $factory = $factory->addNamespace('moonshine', $pathAnonymous);
        $factory = $factory->addNamespace(
            '__components',
            $cache
        );

        Container::getInstance()->bind(\Illuminate\Contracts\View\Factory::class, fn () => $factory);
        Container::getInstance()->bind(View::class, fn () => $factory);
        Container::getInstance()->bind('view.finder', function ($app) {
            return new FileViewFinder($app['files'], $app['config']['view.paths']);
        });
        Container::getInstance()->singleton('blade.compiler', function ($app) {
            return tap(new BladeCompiler(
                $app['files'],
                $app['config']['view.compiled'],
                $app['config']->get('view.relative_hash', false) ? $app->basePath() : '',
                $app['config']->get('view.cache', true),
                $app['config']->get('view.compiled_extension', 'php'),
            ), function ($blade) {
                $blade->component('dynamic-component', DynamicComponent::class);
            });
        });
        Container::getInstance()->bind('view', View::class);
        Container::getInstance()->instance('config', $config);
        Container::getInstance()->bind(Application::class, fn () => new class {
            public function getNamespace(): string
            {
                return 'App';
            }
        });

        return $factory->make($view, $data);
    }
}
