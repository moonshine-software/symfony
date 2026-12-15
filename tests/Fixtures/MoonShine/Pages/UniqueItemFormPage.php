<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use Illuminate\Validation\Rule;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Crud\Pages\FormPage;
use MoonShine\Symfony\DependencyInjection\Request;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;

final class UniqueItemFormPage extends FormPage
{
    protected ?string $alias = 'unique-form-page';

    public function prepareForValidation(): void
    {
        /** @var Request $request */
        $request = $this->getCore()->getRequest();

        $request->merge(['subject' => trim((string) $request->get('subject'))]);
    }

    protected function rules(DataWrapperContract $item): array
    {
        return [
            'subject' => ['required', Rule::unique(Item::class, 'subject')->ignore($item->getKey())],
            'status' => 'required|exists:item,status',
        ];
    }
}
