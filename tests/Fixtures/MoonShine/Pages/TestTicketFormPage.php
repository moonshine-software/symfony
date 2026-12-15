<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Crud\Pages\FormPage;

final class TestTicketFormPage extends FormPage
{
    protected ?string $alias = 'form-page';

    protected function rules(DataWrapperContract $item): array
    {
        // string rules are skipped for an absent field, so forms that omit these fields stay valid
        return [
            'title' => 'max:20',
            'status' => 'in:open,closed',
        ];
    }
}
