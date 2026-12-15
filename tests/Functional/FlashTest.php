<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Support\Enums\ToastType;
use MoonShine\Symfony\DependencyInjection\Request;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** Flash data written by one request is read by the next one through the MoonShine request */
final class FlashTest extends FunctionalTestCase
{
    private function service(): Request
    {
        return static::getContainer()->get(Request::class);
    }

    private function push(SymfonyRequest $request): void
    {
        static::getContainer()->get(RequestStack::class)->push($request);
    }

    private function withSession(string $method = 'GET', array $parameters = [], ?Session $session = null): SymfonyRequest
    {
        $request = SymfonyRequest::create('/', $method, $parameters);
        $session ??= new Session(new MockArraySessionStorage());
        $session->start();
        $request->setSession($session);

        return $request;
    }

    public function testToastIsReadBackInTheSameAndTheNextRequest(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $this->push($this->withSession(session: $session));

        $this->service()->toast('Hello', ToastType::SUCCESS, false);

        $expected = ['type' => 'success', 'message' => 'Hello', 'duration' => -1];
        self::assertSame($expected, $this->service()->getSession('toast'));
        self::assertSame($expected, $this->service()->getSession('toast'));

        $this->push($this->withSession(session: $session));

        self::assertSame($expected, $this->service()->getSession('toast'));

        $this->push($this->withSession(session: $session));

        self::assertNull($this->service()->getSession('toast'));
    }

    public function testFormErrorsAreKeptPerBag(): void
    {
        $this->push($this->withSession());

        $this->service()->flashErrors(['subject' => ['Too short']], 'test-item-resource');

        self::assertSame(['subject' => ['Too short']], $this->service()->getFormErrors('test-item-resource'));
        self::assertSame([], $this->service()->getFormErrors());
        self::assertSame([], $this->service()->getFormErrors('other'));
    }

    public function testFlashedInputSkipsSecretsAndToken(): void
    {
        $this->push($this->withSession('POST', [
            '_token' => 't',
            '_method' => 'PUT',
            'password' => 'p',
            'password_confirmation' => 'p',
            'current_password' => 'p',
            'subject' => 'Kept',
            'nested' => ['a' => 'b'],
        ]));

        $this->service()->flashInput();

        self::assertSame('Kept', $this->service()->getOld('subject'));
        self::assertSame('b', $this->service()->getOld('nested.a'));
        self::assertSame('none', $this->service()->getOld('_token', 'none'));
        self::assertSame('none', $this->service()->getOld('password', 'none'));
        self::assertSame('none', $this->service()->getOld('current_password', 'none'));
    }

    public function testWithoutASessionReadsGiveTheDefaultAndWritersDoNothing(): void
    {
        $this->push(SymfonyRequest::create('/'));

        $this->service()->toast('Lost');
        $this->service()->flash('key', 'value');
        $this->service()->flashErrors(['a' => ['b']], 'bag');
        $this->service()->flashInput();

        self::assertSame('default', $this->service()->getSession('toast', 'default'));
        self::assertSame([], $this->service()->getFormErrors('bag'));
        self::assertSame('default', $this->service()->getOld('a', 'default'));
    }

    public function testAnUnstartedSessionOfAFirstRequestStaysClosed(): void
    {
        $request = SymfonyRequest::create('/');
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $this->push($request);

        $this->service()->toast('Lost');

        self::assertFalse($session->isStarted());
        self::assertNull($this->service()->getSession('toast'));
    }

    public function testAsyncMethodAnswersWithTheToastOfTheResource(): void
    {
        $this->logIn();
        $this->client->request('GET', self::RESOURCE . '/form-page');
        $cookie = (string) $this->client->getCookieJar()->get('XSRF-TOKEN')?->getValue();

        $this->client->xmlHttpRequest('GET', '/admin/method/index-page/test-item-resource?method=ping', [], [], ['HTTP_X_XSRF_TOKEN' => $cookie]);

        self::assertResponseIsSuccessful();
        $json = json_decode($this->content(), true);
        self::assertSame('Pong', $json['message']);
        self::assertSame('success', $json['messageType']);
    }
}
