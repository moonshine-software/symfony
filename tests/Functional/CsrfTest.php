<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

final class CsrfTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(1);
        $this->logIn();
    }

    public function testTokenIsPublishedInMetaFieldAndCookie(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/1');

        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression('/name="csrf-token"\\s+content="[^"]+"/', $this->content());
        self::assertNotSame('', $this->formToken());
        self::assertNotNull($this->client->getCookieJar()->get('XSRF-TOKEN'));
    }

    public function testUnsafeRequestNeedsValidToken(): void
    {
        $this->client->request('POST', self::RESOURCE . '/crud/1/update', ['subject' => 'x']);
        self::assertResponseStatusCodeSame(419);

        $this->client->request('POST', self::RESOURCE . '/crud/1/update', ['subject' => 'x', '_token' => 'bad']);
        self::assertResponseStatusCodeSame(419);
    }

    public function testFormFieldAndHeaderTokensPass(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        $token = $this->formToken();
        $cookie = $this->client->getCookieJar()->get('XSRF-TOKEN')?->getValue();

        $this->client->request('POST', self::RESOURCE . '/crud/1/update', ['subject' => 'xxx', 'status' => 'new', '_token' => $token]);
        self::assertResponseRedirects();

        $this->client->request('POST', self::RESOURCE . '/crud/1/update', ['subject' => 'yyy', 'status' => 'new'], [], ['HTTP_X_XSRF_TOKEN' => (string) $cookie]);
        self::assertResponseRedirects();
    }

    public function testAsyncMethodIsCheckedOnGet(): void
    {
        $this->client->request('GET', '/admin/method/index-page/test-item-resource?method=x');

        self::assertResponseStatusCodeSame(419);
    }
}
