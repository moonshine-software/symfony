<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Symfony\Tests\Fixtures\TestKernel;

final class AuthTest extends FunctionalTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testWrongPasswordShowsError(): void
    {
        $this->client->request('GET', '/admin/login');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('name="username"', $this->content());

        $this->client->request('POST', '/admin/login', [
            'username' => TestKernel::USERNAME,
            'password' => 'wrong',
            '_token' => $this->formToken(),
        ]);
        self::assertResponseRedirects('http://localhost/admin/login');

        $this->client->request('GET', '/admin/login');
        self::assertStringContainsString('Invalid credentials', $this->content());
    }

    public function testLoginWithoutTokenIsRejected(): void
    {
        $this->client->request('POST', '/admin/login', [
            'username' => TestKernel::USERNAME,
            'password' => TestKernel::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(419);
    }

    public function testLogoutRejectsGetAndRequiresToken(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/logout');
        self::assertResponseStatusCodeSame(405);

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/admin/logout');
        self::assertResponseStatusCodeSame(419);
    }

    public function testLoginShowsProfileAndLogoutEndsSession(): void
    {
        $this->client->request('GET', '/admin/login');
        $this->client->request('POST', '/admin/login', [
            'username' => TestKernel::USERNAME,
            'password' => TestKernel::PASSWORD,
            '_token' => $this->formToken(),
        ]);
        self::assertResponseRedirects('http://localhost/admin');

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('>' . TestKernel::USERNAME . '<', $this->content());
        self::assertStringContainsString('/admin/logout', $this->content());

        $this->client->request('GET', '/admin/login');
        self::assertResponseRedirects('/admin');

        $this->client->request('GET', '/admin');
        $this->client->request('POST', '/admin/logout', ['_method' => 'delete', '_token' => $this->formToken()]);
        self::assertResponseRedirects('http://localhost/admin/login');

        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('http://localhost/admin/login');
    }
}
