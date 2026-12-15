<?php

declare(strict_types=1);

namespace MoonShine\Symfony;

use MoonShine\AssetManager\AssetManager;
use MoonShine\ColorManager\ColorManager;
use MoonShine\ColorManager\Palettes\NeutralPalette;
use MoonShine\Contracts\AssetManager\AssetManagerContract;
use MoonShine\Contracts\AssetManager\AssetResolverContract;
use MoonShine\Contracts\ColorManager\ColorManagerContract;
use MoonShine\Contracts\Core\DependencyInjection\AppliesRegisterContract;
use MoonShine\Contracts\Core\DependencyInjection\CacheAttributesContract;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\Core\DependencyInjection\FieldsContract;
use MoonShine\Contracts\Core\DependencyInjection\OptimizerCollectionContract;
use MoonShine\Contracts\Core\DependencyInjection\RequestContract;
use MoonShine\Contracts\Core\DependencyInjection\RouterContract;
use MoonShine\Contracts\Core\DependencyInjection\TranslatorContract;
use MoonShine\Contracts\Core\DependencyInjection\ViewRendererContract;
use MoonShine\Contracts\Core\PageContract;
use MoonShine\Contracts\Core\ResourceContract;
use MoonShine\Contracts\MenuManager\MenuAutoloaderContract;
use MoonShine\Contracts\MenuManager\MenuManagerContract;
use MoonShine\Core\Collections\OptimizerCollection;
use MoonShine\Core\Support\CacheAttributes;
use MoonShine\Crud\Collections\Fields;
use MoonShine\Crud\Contracts\Notifications\MoonShineNotificationContract;
use MoonShine\Crud\Contracts\Page\DetailPageContract;
use MoonShine\Crud\Contracts\Page\FormPageContract;
use MoonShine\Crud\Contracts\Page\IndexPageContract;
use MoonShine\Crud\Contracts\PageComponents\DefaultListComponentContract;
use MoonShine\Crud\Notifications\MemoryNotification;
use MoonShine\Crud\Pages\DetailPage;
use MoonShine\Crud\Pages\FormPage;
use MoonShine\Crud\Pages\IndexPage;
use MoonShine\Crud\Pages\PageComponents\DefaultDetailComponent;
use MoonShine\Crud\Pages\PageComponents\DefaultForm;
use MoonShine\Crud\Pages\PageComponents\DefaultListComponent;
use MoonShine\MenuManager\MenuAutoloader;
use MoonShine\MenuManager\MenuManager;
use MoonShine\Symfony\Command\InstallCommand;
use MoonShine\Symfony\DependencyInjection\AssetResolver;
use MoonShine\Symfony\DependencyInjection\Configurator;
use MoonShine\Symfony\DependencyInjection\CrudRequest;
use MoonShine\Symfony\DependencyInjection\MoonShine;
use MoonShine\Symfony\DependencyInjection\Request;
use MoonShine\Symfony\DependencyInjection\RequestFactory;
use MoonShine\Symfony\DependencyInjection\Router;
use MoonShine\Symfony\DependencyInjection\Translator;
use MoonShine\Symfony\DependencyInjection\ViewRenderer;
use MoonShine\Symfony\EventSubscriber\ExceptionSubscriber;
use MoonShine\Symfony\EventSubscriber\LocaleSubscriber;
use MoonShine\Symfony\Layout\AppLayout;
use MoonShine\Symfony\Pages\LoginPage;
use MoonShine\Symfony\Security\Auth;
use MoonShine\Symfony\Security\Csrf;
use MoonShine\Symfony\Translation\LangPaths;
use MoonShine\Symfony\Translation\LangResourcesPass;
use MoonShine\Symfony\Translation\LaravelLangLoader;
use MoonShine\Symfony\Applies\Filters\CheckboxDoctrineApply;
use MoonShine\Symfony\Applies\Filters\DateDoctrineApply;
use MoonShine\Symfony\Applies\Filters\DateRangeDoctrineApply;
use MoonShine\Symfony\Applies\Filters\RangeDoctrineApply;
use MoonShine\Symfony\Applies\Filters\SelectDoctrineApply;
use MoonShine\Symfony\Applies\Filters\TextDoctrineApply;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\UI\Applies\AppliesRegister;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\DateRange;
use MoonShine\UI\Fields\Enum;
use MoonShine\UI\Fields\Range;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;
use Psr\Http\Message\ServerRequestInterface;
use Psr\SimpleCache\CacheInterface;
use MoonShine\Symfony\Validation\FormValidator;
use MoonShine\Symfony\Validation\LaravelValidator;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class MoonShineSymfonyBundle extends AbstractBundle
{
    protected string $name = 'moonshine';

    protected string $version = '0.0.1';

    /** Config keys exposed as moonshine.* container parameters */
    private const PARAMETER_KEYS = ['prefix', 'page_prefix', 'resource_prefix', 'domain', 'use_routes'];

    public function getPath(): string
    {
        $reflected = new \ReflectionObject($this);

        return \dirname($reflected->getFileName(), 2);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $trimSlashes = static fn (string $value): string => trim($value, '/');

        $root = $definition->rootNode()->children();

        // Empty prefix mounts the panel at the site root
        $root->scalarNode('prefix')
            ->defaultValue('admin')
            ->beforeNormalization()->ifString()->then($trimSlashes)->end()
            ->end();
        $root->scalarNode('page_prefix')
            ->defaultValue('page')
            ->cannotBeEmpty()
            ->beforeNormalization()->ifString()->then($trimSlashes)->end()
            ->end();
        $root->scalarNode('resource_prefix')
            ->defaultValue('resource')
            ->cannotBeEmpty()
            ->beforeNormalization()->ifString()->then($trimSlashes)->end()
            ->end();
        $root->scalarNode('domain')->defaultNull()->end();
        $root->scalarNode('home_route')->defaultValue('moonshine.index')->end();
        $root->scalarNode('home_url')->defaultNull()->end();
        $root->booleanNode('use_routes')->defaultTrue()->end();

        $root->scalarNode('namespace')->defaultValue('App\MoonShine')->end();
        $root->scalarNode('title')->defaultValue('MoonShine')->end();
        $root->scalarNode('logo')->defaultValue('/vendor/moonshine/logo-app.svg')->end();
        $root->scalarNode('logo_small')->defaultNull()->end();
        $root->variableNode('favicons')->defaultValue([])->end();
        $root->scalarNode('layout')->defaultValue(AppLayout::class)->end();
        $root->scalarNode('palette')->defaultValue(NeutralPalette::class)->end();

        $root->scalarNode('locale')->defaultNull()->end();
        $root->scalarNode('locale_key')->defaultValue('_lang')->end();
        // Accepts a list of codes ([en, ru]) or a map of code => label
        $root->arrayNode('locales')->normalizeKeys(false)->scalarPrototype()->end()->defaultValue([])->end();
        // Directories in Laravel layout (<dir>/<locale>/<group>.php), absolute or relative to the project directory;
        // later entries override earlier ones, the application's translations/moonshine.<locale>.php overrides all of them
        $root->arrayNode('lang_paths')
            ->beforeNormalization()->ifString()->then(static fn (string $value): array => [$value])->end()
            ->scalarPrototype()->end()
            ->defaultValue([])
            ->end();

        $root->scalarNode('disk')->defaultValue('public')->end();
        $root->variableNode('disk_options')->defaultValue([])->end();
        $root->arrayNode('allowed_extensions')->scalarPrototype()->end()->defaultValue([])->end();

        $auth = $root->arrayNode('auth')->addDefaultsIfNotSet()->children();
        $auth->booleanNode('enabled')->defaultTrue()->end();
        $auth->booleanNode('use_profile')->defaultTrue()->end();
        $auth->booleanNode('use_notifications')->defaultTrue()->end();

        $escapes = $root->arrayNode('escapes')->addDefaultsIfNotSet()->children();
        foreach (['label', 'hint', 'prefix', 'suffix', 'before_render', 'after_render', 'value', 'value_on_apply'] as $key) {
            $escapes->booleanNode($key)->defaultTrue()->end();
        }

        $pages = $root->arrayNode('pages')->addDefaultsIfNotSet()->children();
        foreach (['dashboard', 'profile', 'login', 'error'] as $key) {
            $pages->scalarNode($key)->defaultNull()->end();
        }

        $forms = $root->arrayNode('forms')->addDefaultsIfNotSet()->children();
        foreach (['login', 'filters'] as $key) {
            $forms->scalarNode($key)->defaultNull()->end();
        }
    }

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new LangResourcesPass());
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $this->commands($container, $builder);
        $config['locale'] ??= '%kernel.default_locale%';

        $this->routing($container, $config);
        $this->core($config, $builder);
        $this->translations($config, $builder);
        $this->request($builder);
        $this->layouts($container, $builder);
        $this->view($builder);
        $this->fields($builder);
        $this->assets($builder);
        $this->menu($builder);
        $this->cache($builder);
        $this->notifications($builder);
        $this->security($builder);
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('framework', [
            'csrf_protection' => true,
            'session' => true,
        ]);

        // The moonshine.* parameters are defined here, not in loadExtension(): other extensions (SecurityBundle
        // firewall patterns) read them while they load, and the load order of bundles is up to the application.
        // Configs are processed with the bundle's own configuration, so normalization is the same. Values with
        // %env()% or %parameter% references cannot be validated yet: they are kept as they are and resolved by the container.
        $dynamic = [];
        $configs = array_map(static function (array $config) use (&$dynamic): array {
            foreach (self::PARAMETER_KEYS as $key) {
                if (! isset($config[$key])) {
                    continue;
                }

                if (\is_string($config[$key]) && str_contains($config[$key], '%')) {
                    $dynamic[$key] = $config[$key];
                    unset($config[$key]);
                } else {
                    unset($dynamic[$key]);
                }
            }

            return $config;
        }, $builder->getExtensionConfig('moonshine'));

        $config = $dynamic + (new Processor())->processConfiguration(
            $this->getContainerExtension()->getConfiguration([], $builder),
            $configs,
        );

        foreach (self::PARAMETER_KEYS as $key) {
            $builder->setParameter('moonshine.' . $key, $config[$key]);
        }

        $builder->setParameter('moonshine.cache_dir', '%kernel.cache_dir%/moonshine');
    }

    private function security(ContainerBuilder $builder): void
    {
        $builder
            ->register(ExceptionSubscriber::class)
            ->setAutoconfigured(true);

        $builder
            ->register(LocaleSubscriber::class)
            ->setAutowired(true)
            ->addTag('kernel.event_subscriber');

        $builder
            ->register(Auth::class)
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(LoginPage::class)
            ->setPublic(true)
            ->setAutowired(true)
            ->setAutoconfigured(true);

        $builder
            ->register(Csrf::class)
            ->setPublic(true)
            ->setAutowired(true)
            ->setAutoconfigured(true);
    }

    private function commands(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container
            ->services()
            ->set(InstallCommand::class)
            ->public()
            ->arg(0, '%kernel.project_dir%')
            ->arg(1, '%moonshine.prefix%')
            ->tag('console.command');
    }

    private function routing(ContainerConfigurator $container, array $config): void
    {
        $services = $container->services();

        $services
            ->set(Routing::class)
            ->args(['%moonshine.prefix%', '%moonshine.domain%', '%moonshine.use_routes%'])
            ->tag('routing.loader');

        if (class_exists(\Illuminate\Validation\Factory::class)) {
            $services->set(LaravelValidator::class)->autowire();
        }

        $services
            ->set(FormValidator::class)
            ->autowire();

        $services
            ->load('MoonShine\\Symfony\\Controller\\', $this->getPath() . '/src/Controller/*')
            ->autowire()
            // Not autoconfigure: it would tag every #[Route] class as routing.controller and an application
            // importing routing.controllers would load the bridge routes a second time without the prefix
            ->tag('controller.service_arguments');
    }

    private function request(ContainerBuilder $builder): void
    {
        $builder
            ->register(ServerRequestInterface::class, RequestFactory::class)
            ->addTag('moonshine.request_factory')
            ->setFactory([RequestFactory::class, 'create'])
            ->setAutowired(true);

        $builder
            ->register(RequestContract::class, Request::class)
            ->addTag('moonshine.request')
            ->setPublic(true)
            ->setAutowired(true);

        // Controllers type the concrete class to reach the flash writers
        $builder->setAlias(Request::class, RequestContract::class)->setPublic(true);

        $builder
            ->register(CrudRequestContract::class, CrudRequest::class)
            ->addTag('moonshine.crud_request')
            ->setPublic(true)
            ->setAutowired(true);
    }

    private function core(array $config, ContainerBuilder $builder): void
    {
        // MoonShine fetches resources and pages from the container by class name, so private services do not work
        $builder->registerForAutoconfiguration(ResourceContract::class)
            ->addTag('moonshine.resource')
            ->setPublic(true);

        $builder->registerForAutoconfiguration(PageContract::class)
            ->addTag('moonshine.page')
            ->setPublic(true);

        $builder->register(Instances::class)
            ->addArgument(new TaggedIteratorArgument('moonshine.resource'))
            ->addArgument(new TaggedIteratorArgument('moonshine.page'))
        ;

        $builder
            ->register(CoreContract::class, MoonShine::class)
            ->addArgument(new Reference('service_container'))
            ->addTag('moonshine.core')
            // Resources and pages keep the current item between requests otherwise
            ->addTag('kernel.reset', ['method' => 'flushState'])
            ->setPublic(true)
            ->setAutowired(true);


        $builder
            ->register(RouterContract::class, Router::class)
            ->addTag('moonshine.router')
            ->setAutowired(true);

        $builder
            ->register(ConfiguratorContract::class, Configurator::class)
            ->addArgument(new Reference('service_container'))
            ->addArgument($config)
            ->addArgument('%moonshine.cache_dir%')
            ->addTag('moonshine.configurator')
            // Read by the Blade container binding in ViewRenderer
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(TranslatorContract::class, Translator::class)
            ->addTag('moonshine.translator')
            ->setAutowired(true);
    }

    private function translations(array $config, ContainerBuilder $builder): void
    {
        // shortcut: lang directories are scanned when the container is compiled, run cache:clear after adding a locale directory
        $builder->setParameter('moonshine.lang_paths', LangPaths::resolve(
            array_map($builder->getParameterBag()->resolveValue(...), $config['lang_paths']),
            $builder->getParameterBag()->resolveValue('%kernel.project_dir%'),
            LangPaths::detect(),
        ));

        $builder
            ->register(LaravelLangLoader::class)
            ->addTag('translation.loader', ['alias' => LangResourcesPass::FORMAT]);
    }

    private function layouts(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();

        $services
            ->load('MoonShine\\Symfony\\Layout\\', $this->getPath() . '/src/Layout/*')
            ->autowire()
            ->autoconfigure()
            ->public();

        $builder
            ->register(IndexPageContract::class, IndexPage::class)
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(DefaultListComponent::class)
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(DetailPageContract::class, DetailPage::class)
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(DefaultDetailComponent::class)
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(FormPageContract::class, FormPage::class)
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(DefaultForm::class)
            ->setPublic(true)
            ->setAutowired(true);
    }

    private function view(ContainerBuilder $builder): void
    {
        $builder
            ->register(ViewRendererContract::class, ViewRenderer::class)
            ->addArgument(new Reference('service_container'))
            ->addTag('moonshine.view_renderer')
            ->setAutowired(true);
    }

    /** @var array<class-string, class-string> field class => filter apply class, for DoctrineResource */
    private const array FILTER_APPLIES = [
        Text::class => TextDoctrineApply::class,
        Textarea::class => TextDoctrineApply::class,
        Select::class => SelectDoctrineApply::class,
        Enum::class => SelectDoctrineApply::class,
        Checkbox::class => CheckboxDoctrineApply::class,
        Date::class => DateDoctrineApply::class,
        Range::class => RangeDoctrineApply::class,
        DateRange::class => DateRangeDoctrineApply::class,
    ];

    private function fields(ContainerBuilder $builder): void
    {
        $builder
            ->register(FieldsContract::class, Fields::class)
            ->addTag('moonshine.fields_collection')
            ->setPublic(true)
            ->setShared(false)
            ->setAutowired(true);

        // the register is stateful: for() and the type switch apply to the push() that follows, fields() restores the default type
        $builder
            ->register(AppliesRegisterContract::class, AppliesRegister::class)
            ->addTag('moonshine.applies')
            ->addMethodCall('defaultFor', [DoctrineResource::class])
            ->addMethodCall('for', [DoctrineResource::class])
            ->addMethodCall('filters')
            ->addMethodCall('push', [self::FILTER_APPLIES])
            ->addMethodCall('fields')
            ->setPublic(true)
            ->setAutowired(true);

        // the core fetches apply classes from the container by class name
        foreach (array_unique(self::FILTER_APPLIES) as $apply) {
            $builder->register($apply)->setPublic(true);
        }
    }

    private function assets(ContainerBuilder $builder): void
    {
        $builder
            ->register(AssetManagerContract::class, AssetManager::class)
            ->addTag('moonshine.asset_manager')
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(AssetResolverContract::class, AssetResolver::class)
            ->addTag('moonshine.asset_resolver')
            ->setAutowired(true);

        $builder
            ->register(ColorManagerContract::class, ColorManager::class)
            ->addTag('moonshine.color_manager')
            ->setPublic(true)
            ->setAutowired(true);
    }

    private function menu(ContainerBuilder $builder): void
    {
        $builder
            ->register(MenuManagerContract::class, MenuManager::class)
            ->addTag('moonshine.menu_manager')
            ->setPublic(true)
            ->setAutowired(true);

        $builder
            ->register(MenuAutoloaderContract::class, MenuAutoloader::class)
            ->addTag('moonshine.menu_autoloader')
            ->setAutowired(true);
    }

    private function cache(ContainerBuilder $builder): void
    {
        $builder
            ->register(CacheInterface::class, Psr16Cache::class)
            ->setArguments([new Reference('cache.app')])
            ->setAutowired(true);

        $builder
            ->register(OptimizerCollectionContract::class, OptimizerCollection::class)
            ->addArgument('%kernel.cache_dir%/moonshine/optimizer.php')
            ->addTag('moonshine.optimizer')
            ->setAutowired(true);

        $builder
            ->register(CacheAttributesContract::class, CacheAttributes::class)
            ->addTag('moonshine.cache_attributes')
            ->setPublic(true)
            ->setAutowired(true);
    }

    private function notifications(ContainerBuilder $builder): void
    {
        $builder
            ->register(MoonShineNotificationContract::class, MemoryNotification::class)
            ->addTag('moonshine.notifications')
            ->setPublic(true)
            ->setAutowired(true);
    }
}
