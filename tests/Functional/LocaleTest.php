<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

final class LocaleTest extends FunctionalTestCase
{
    public function testLoginPageIsEnglishByDefault(): void
    {
        $this->client->request('GET', '/admin/login');

        self::assertStringContainsString('Log in', $this->content());
    }

    public function testQueryKeySwitchesLocaleAndSessionKeepsIt(): void
    {
        $this->client->request('GET', '/admin/login?_lang=ru');
        self::assertStringContainsString('Войти', $this->content());

        $this->client->request('GET', '/admin/login');
        self::assertStringContainsString('Войти', $this->content());

        $this->client->request('GET', '/admin/login?_lang=EN');
        self::assertStringContainsString('Log in', $this->content());
    }

    public function testUnknownLocaleIsIgnored(): void
    {
        $this->client->request('GET', '/admin/login?_lang=xx');

        self::assertStringContainsString('Log in', $this->content());
        self::assertStringNotContainsString('Войти', $this->content());
    }

    public function testUnknownLocaleDoesNotReplaceTheStoredOne(): void
    {
        $this->client->request('GET', '/admin/login?_lang=ru');
        $this->client->request('GET', '/admin/login?_lang=xx');
        $this->client->request('GET', '/admin/login');

        self::assertStringContainsString('Войти', $this->content());
    }

    public function testRequestsOutsideMoonShineRoutesAreUntouched(): void
    {
        $this->client->request('GET', '/not-a-moonshine-route?_lang=ru');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin/login');
        self::assertStringContainsString('Log in', $this->content());
    }
}
