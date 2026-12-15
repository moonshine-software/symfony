<?php

declare(strict_types=1);

namespace App\MoonShine\Resources;

use App\MoonShine\Pages\TestItemFormPage;
use App\MoonShine\Pages\TestItemIndexPage;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Crud\Contracts\Page\DetailPageContract;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Attributes\AsyncMethod;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\Enums\ToastType;
use MoonShine\Support\ListOf;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;

/** @extends DoctrineResource<Item> */
final class TestItemResource extends DoctrineResource
{
    protected string $entity = Item::class;

    /** @var list<Ability> abilities refused by isCan() */
    public static array $denied = [];

    /** @var list<Action>|null */
    public static ?array $actions = null;

    /** @var \Closure(QueryBuilder): QueryBuilder|null applied to single-item lookups */
    public static ?\Closure $itemScope = null;

    /** @var array{before?: array, after?: array} keys received by the mass delete hooks */
    public static array $hookIds = [];

    /** Thrown by beforeCreating() and beforeUpdating() when set */
    public static ?\Throwable $saveError = null;

    protected function beforeCreating(DataWrapperContract $item): DataWrapperContract
    {
        return self::$saveError === null ? parent::beforeCreating($item) : throw self::$saveError;
    }

    protected function beforeUpdating(DataWrapperContract $item): DataWrapperContract
    {
        return self::$saveError === null ? parent::beforeUpdating($item) : throw self::$saveError;
    }

    #[AsyncMethod]
    public function ping(CrudRequestContract $request): void
    {
        $this->getCore()->getRequest()->toast('Pong', ToastType::SUCCESS);
    }

    protected function beforeMassDeleting(array $ids): void
    {
        self::$hookIds['before'] = $ids;
    }

    protected function afterMassDeleted(array $ids): void
    {
        self::$hookIds['after'] = $ids;
    }

    protected function modifyItemQueryBuilder(QueryBuilder $builder): QueryBuilder
    {
        return self::$itemScope === null ? $builder : (self::$itemScope)($builder);
    }

    public static bool $policy = false;

    public static bool $saveState = false;

    protected function isSaveQueryState(): bool
    {
        return self::$saveState;
    }

    public function isWithPolicy(): bool
    {
        return self::$policy;
    }

    public function cacheKeySuffix(): string
    {
        return $this->getQueryCacheKeySuffix();
    }

    protected function isCan(Ability $ability): bool
    {
        return ! \in_array($ability, self::$denied, true) && parent::isCan($ability);
    }

    protected function activeActions(): ListOf
    {
        return self::$actions === null ? parent::activeActions() : new ListOf(Action::class, self::$actions);
    }

    protected function pages(): array
    {
        return [TestItemIndexPage::class, TestItemFormPage::class, DetailPageContract::class];
    }

    protected function indexFields(): iterable
    {
        return [
            ID::make()->sortable(),
            Text::make('Subject', 'subject')->sortable(),
            Text::make('Status', 'status'),
            Number::make('Priority', 'priority'),
        ];
    }

    protected function formFields(): iterable
    {
        return [ID::make(), Text::make('Subject', 'subject'), Text::make('Status', 'status'), Number::make('Priority', 'priority')];
    }

    protected function detailFields(): iterable
    {
        return $this->formFields();
    }

    protected function search(): array
    {
        return ['id', 'subject'];
    }
}
