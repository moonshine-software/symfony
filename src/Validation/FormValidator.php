<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Validation;

use LogicException;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Crud\Contracts\HasFormValidationContract;
use MoonShine\Crud\Resources\CrudResource;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Collection;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Validates a submitted form with rules() of the form page. The engine is chosen by the value of a field's rule:
 * strings and Laravel rule objects ('required|min:3', Rule::...) go to illuminate/validation,
 * Constraint objects go to symfony/validator. Mixing both kinds in one field or an unknown type throws LogicException.
 */
final readonly class FormValidator
{
    public function __construct(
        private ?ValidatorInterface $validator = null,
        private ?LaravelValidator $laravel = null,
    ) {
    }

    /**
     * The data is read from the request after prepareForValidation(), so input changed by the hook through
     * Request::merge() is both validated and saved.
     *
     * @param string|null $only validate the rules of this field (and its nested "field.*" rules) only
     *
     * @return array<string, list<string>> errors by field name, empty when the data is valid
     */
    public function validate(CrudResource $resource, ?string $only = null): array
    {
        $page = $resource->getFormPage();

        if (! $page instanceof HasFormValidationContract) {
            return [];
        }

        $page->prepareForValidation();
        $data = $resource->getCore()->getRequest()->getAll()->all();
        $rules = $page->getRules();

        if ($only !== null) {
            $rules = array_filter(
                $rules,
                static fn (string|int $field): bool => (string) $field === $only || str_starts_with((string) $field, $only . '.'),
                ARRAY_FILTER_USE_KEY,
            );
        }

        [$symfony, $laravel] = self::split($rules);

        $errors = $symfony === [] ? [] : $this->symfonyErrors($data, $symfony);

        if ($laravel !== []) {
            if ($this->laravel === null) {
                throw new LogicException('String rules need "illuminate/validation": composer require illuminate/validation.');
            }

            $labels = [];
            $resource->getFormFields()->onlyFields()->each(
                static function (FieldContract $field) use (&$labels): void {
                    $labels[$field->getNameDot()] = $field->getLabel();
                },
            );

            $errors = array_merge_recursive($errors, $this->laravel->validate($data, $laravel, $page->validationMessages(), $labels));
        }

        return $errors;
    }

    /**
     * Splits rules by engine: [symfony rules, laravel rules]
     *
     * @param array<array-key, mixed> $rules
     *
     * @return array{array<string, Constraint|list<Constraint>>, array<string, mixed>}
     */
    public static function split(array $rules): array
    {
        $symfony = $laravel = [];

        foreach ($rules as $field => $rule) {
            $items = \is_array($rule) ? array_values($rule) : [$rule];
            $isConstraint = array_map(static fn (mixed $item): bool => $item instanceof Constraint, $items);

            foreach ($items as $item) {
                if (! $item instanceof Constraint && ! \is_string($item) && ! \is_object($item)) {
                    throw new LogicException(\sprintf('Unsupported rule type %s for "%s".', get_debug_type($item), $field));
                }
            }

            if (\in_array(true, $isConstraint, true) && \in_array(false, $isConstraint, true)) {
                throw new LogicException(\sprintf('Rules of "%s" mix Symfony constraints and Laravel rules: use one kind per field.', $field));
            }

            if (\in_array(true, $isConstraint, true)) {
                $symfony[$field] = $rule instanceof Constraint ? $rule : $items;
            } else {
                $laravel[$field] = $rule;
            }
        }

        return [$symfony, $laravel];
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, Constraint|list<Constraint>> $constraints
     *
     * @return array<string, list<string>>
     */
    private function symfonyErrors(array $data, array $constraints): array
    {
        if ($this->validator === null) {
            throw new LogicException('"symfony/validator" is required to validate Symfony constraints.');
        }

        $violations = $this->validator->validate($data, new Collection(
            fields: $constraints,
            allowExtraFields: true,
            // a missing required field must produce a violation instead of being skipped
            allowMissingFields: false,
        ));

        $errors = [];

        foreach ($violations as $violation) {
            // "[title][0]" -> "title.0"
            $path = trim(str_replace(['][', '[', ']'], ['.', '', ''], $violation->getPropertyPath()), '.');
            $errors[$path === '' ? '_form' : $path][] = (string) $violation->getMessage();
        }

        return $errors;
    }
}
