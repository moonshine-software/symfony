<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Validation;

use Doctrine\ORM\EntityManagerInterface;
use Illuminate\Container\Container;
use Illuminate\Validation\Factory;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Validates data with Laravel rules ('required|min:3', Rule objects). Requires illuminate/validation */
final class LaravelValidator
{
    private ?Factory $factory = null;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ?EntityManagerInterface $entityManager = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, mixed> $messages
     * @param array<string, string> $attributes field labels used in messages
     *
     * @return array<string, list<string>> errors by field
     */
    public function validate(array $data, array $rules, array $messages = [], array $attributes = []): array
    {
        if ($rules === []) {
            return [];
        }

        $validator = $this->factory()->make($data, $rules, $messages, $attributes);

        /** @var array<string, list<string>> */
        return $validator->fails() ? $validator->errors()->toArray() : [];
    }

    private function factory(): Factory
    {
        if ($this->factory === null) {
            $this->factory = new Factory(new TranslatorBridge($this->translator), Container::getInstance());

            // Without Doctrine the "unique:" and "exists:" rules fail with Laravel's own "presence verifier not set" error
            if ($this->entityManager !== null) {
                $this->factory->setPresenceVerifier(new DoctrinePresenceVerifier($this->entityManager));
            }
        }

        return $this->factory;
    }
}
