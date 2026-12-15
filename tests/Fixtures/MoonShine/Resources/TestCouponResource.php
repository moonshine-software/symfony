<?php

declare(strict_types=1);

namespace App\MoonShine\Resources;

use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Coupon;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;

/** @extends DoctrineResource<Coupon> */
final class TestCouponResource extends DoctrineResource
{
    protected string $entity = Coupon::class;

    protected function indexFields(): iterable
    {
        return [Text::make('Code', 'code'), Number::make('Discount', 'discount')];
    }

    protected function formFields(): iterable
    {
        return [Text::make('Code', 'code'), Number::make('Discount', 'discount')];
    }

    protected function detailFields(): iterable
    {
        return $this->formFields();
    }
}
