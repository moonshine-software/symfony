<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Crud\Pages\FormPage;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class TestItemFormPage extends FormPage
{
    protected ?string $alias = 'form-page';

    protected function rules(DataWrapperContract $item): array
    {
        return [
            'subject' => [new NotBlank(), new Length(min: 3, max: 255)],
            'status' => new Choice(choices: ['new', 'open', 'closed']),
            // a Laravel rule next to Symfony constraints in the same form
            'priority' => 'nullable|integer|min:1|max:5',
        ];
    }
}
