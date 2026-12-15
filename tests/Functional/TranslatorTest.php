<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Contracts\Core\DependencyInjection\TranslatorContract;
use MoonShine\Symfony\Validation\LaravelValidator;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/** The interface is translated into the requested locale and :name placeholders are replaced */
final class TranslatorTest extends FunctionalTestCase
{
    public function testLocaleIsRespected(): void
    {
        self::assertSame('Save', $this->translator()->get('moonshine::ui.save', locale: 'en'));
        self::assertSame('Сохранить', $this->translator()->get('moonshine::ui.save', locale: 'ru'));
    }

    public function testPlaceholdersAreReplaced(): void
    {
        self::assertSame('Добро пожаловать в Admin!', $this->translator()->get('moonshine::ui.login.title', ['moonshine_title' => 'Admin'], 'ru'));
        self::assertSame('Only 3 values can be added', $this->translator()->get('moonshine::ui.select.max_item', ['count' => 3], 'en'));
        self::assertSame('Press Enter to add x', $this->translator()->get('moonshine::ui.select.add_item', ['value' => 'x'], 'en'));
    }

    public function testPlaceholderCaseVariants(): void
    {
        // a missing key is returned as is and still goes through the replacement
        self::assertSame('Hi bob, Bob, BOB', $this->translator()->get('Hi :name, :Name, :NAME', ['name' => 'bob'], 'en'));
    }

    public function testMissingKeyReturnsTheOriginalKey(): void
    {
        self::assertSame('moonshine::ui.missing', $this->translator()->get('moonshine::ui.missing', locale: 'en'));
        self::assertSame('moonshine::ui.missing', $this->translator()->choice('moonshine::ui.missing', 2, locale: 'en'));
    }

    public function testAllReturnsNestedUiMessagesOfTheLocale(): void
    {
        $en = $this->translator()->all('en');
        self::assertSame('Only :count values can be added', $en['select']['max_item']);
        self::assertSame('Home', $en['home']);

        $ru = $this->translator()->all('ru');
        self::assertSame('Можно добавить только :count значений', $ru['select']['max_item']);
        self::assertSame('Войти', $ru['login']['login']);

        foreach ([$en, $ru] as $messages) {
            self::assertSame([], array_filter(array_keys($messages), static fn (string|int $key): bool => str_contains((string) $key, '.')));
        }
    }

    public function testAllMergesFallbackCataloguesNearerWins(): void
    {
        $ru = $this->translator()->all('ru');

        self::assertSame('Сохранить', $ru['save']);
        // keys missing in the ru catalogue come from the fallback locale
        self::assertSame('Profile', $ru['profile']);
    }

    public function testChoiceReplacesCount(): void
    {
        self::assertSame('Only 3 values can be added', $this->translator()->choice('moonshine::ui.select.max_item', [1, 2, 3], locale: 'en'));
        self::assertSame('Можно добавить только 2 значений', $this->translator()->choice('moonshine::ui.select.max_item', 2, locale: 'ru'));
    }

    public function testRenderedPageExposesTranslatesToTheFrontEnd(): void
    {
        $this->client->request('GET', '/admin/login');

        self::assertMatchesRegularExpression('/const translates = JSON\.parse\(.*select/', $this->content());
    }

    public function testLaravelLangDirectoryIsLoaded(): void
    {
        // a flat key and a nested key of lang/ru/ui.php
        self::assertSame('Панель управления', $this->translator()->get('moonshine::ui.dashboard', locale: 'ru'));
        self::assertSame('Войдите в свой аккаунт', $this->translator()->get('moonshine::ui.login.description', locale: 'ru'));
        self::assertSame('Уведомления', $this->translator()->all('ru')['notifications']['title']);
        // other groups are prefixed with their file name
        self::assertSame('Неверное имя пользователя или пароль.', static::getContainer()->get('translator')->trans('auth.failed', [], 'moonshine', 'ru'));
        self::assertSame('Вперёд &raquo;', static::getContainer()->get('translator')->trans('pagination.next', [], 'moonshine', 'ru'));
    }

    public function testLaravelValidationMessagesReachTheValidator(): void
    {
        $translator = static::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('ru');

        $errors = (new LaravelValidator($translator))->validate(
            ['title' => '', 'name' => 'ab'],
            ['title' => 'required', 'name' => 'min:3'],
        );

        self::assertSame(['Поле title обязательно для заполнения.'], $errors['title']);
        self::assertSame(['Поле name должно содержать не менее 3 символов.'], $errors['name']);
        // nested keys are addressable as validation.custom.<attribute>.<rule>
        self::assertSame(
            ['Укажите тему.'],
            (new LaravelValidator($translator))->validate(['subject' => ''], ['subject' => 'required'])['subject'],
        );
    }

    public function testApplicationCatalogueOverridesLangDirectory(): void
    {
        // both define ui.save and ui.login.title: translations/moonshine.ru.php wins
        self::assertSame('Сохранить', $this->translator()->get('moonshine::ui.save', locale: 'ru'));
        self::assertSame('Добро пожаловать в Admin!', $this->translator()->get('moonshine::ui.login.title', ['moonshine_title' => 'Admin'], 'ru'));
        self::assertSame('Сохранить', $this->translator()->all('ru')['save']);
    }

    public function testKeyMissingInRussianFallsBackToEnglish(): void
    {
        self::assertSame('Add', $this->translator()->get('moonshine::ui.add', locale: 'ru'));
        self::assertSame('Add', $this->translator()->all('ru')['add']);
    }

    public function testEnglishIsTheFallbackEvenWhenItIsNotTheFrameworkFallback(): void
    {
        $this->bootClient(['environment' => 'ru_default']);

        self::assertSame('ru', $this->translator()->getLocale());
        self::assertSame('Add', $this->translator()->get('moonshine::ui.add'));
        self::assertSame('Add', $this->translator()->all()['add']);
        self::assertSame('Панель управления', $this->translator()->get('moonshine::ui.dashboard'));
        self::assertSame('moonshine::ui.missing', $this->translator()->get('moonshine::ui.missing'));
    }

    public function testRussianPageRendersLaravelLangMessages(): void
    {
        $this->client->request('GET', '/admin/login?_lang=ru');

        self::assertStringContainsString('Войдите в свой аккаунт', $this->content());
    }

    private function translator(): TranslatorContract
    {
        return static::getContainer()->get(TranslatorContract::class);
    }
}
