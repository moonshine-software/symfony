<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Resources\TestItemResource;
use MoonShine\Symfony\Security\Auth;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;
use MoonShine\Symfony\Tests\Fixtures\TestKernel;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/** Resources with a policy delegate abilities to Symfony voters */
final class PolicyTest extends FunctionalTestCase
{
    private const int PROTECTED = 1;

    private const int CLOSED = 2;

    private const int PLAIN = 3;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $em = $this->em();

        foreach ([['Protected', 'new'], ['Closed one', 'closed'], ['Plain', 'new']] as [$subject, $status]) {
            $item = new Item();
            $item->setSubject($subject);
            $item->setStatus($status);
            $em->persist($item);
        }

        $em->flush();
        $em->clear();

        TestItemResource::$policy = true;
        $this->logIn();

        $this->client->request('GET', self::RESOURCE . '/form-page/' . self::PLAIN);
        $this->token = $this->formToken();
    }

    private function send(string $uri, array $data = []): void
    {
        $this->client->xmlHttpRequest('POST', self::RESOURCE . $uri, $data + ['_token' => $this->token]);
    }

    public function testVoterDecidesDeleteAndUpdate(): void
    {
        $this->send('/crud/' . self::PROTECTED . '/delete');
        self::assertResponseStatusCodeSame(403);

        $this->send('/crud/' . self::CLOSED . '/update', ['subject' => 'Changed', 'status' => 'closed']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('Closed one', $this->em()->find(Item::class, self::CLOSED)?->getSubject());

        $this->client->request('GET', self::RESOURCE . '/form-page/' . self::CLOSED);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', self::RESOURCE . '/form-page/' . self::PLAIN);
        self::assertResponseIsSuccessful();

        self::assertSame(3, $this->itemCount());
    }

    public function testMassDeleteWithProtectedItemIsDenied(): void
    {
        $this->send('/crud/mass-delete', ['ids' => [self::PROTECTED, self::PLAIN]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(3, $this->itemCount());
    }

    public function testWithoutPolicyTheSameDeleteSucceeds(): void
    {
        TestItemResource::$policy = false;

        $this->send('/crud/' . self::PROTECTED . '/delete');

        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->itemCount());
    }

    public function testAllowsWithoutUserIsTrue(): void
    {
        $this->bootClient();

        self::assertTrue(static::getContainer()->get(Auth::class)->allows('anything'));
    }

    public function testQueryCacheKeySuffixIsPerUserAndSafe(): void
    {
        $admin = $this->cacheKeySuffix(TestKernel::USERNAME);
        $editor = $this->cacheKeySuffix(TestKernel::EDITOR);

        self::assertNotSame($admin, $editor);
        self::assertDoesNotMatchRegularExpression('/[{}()\/\\\\@:]/', $admin . $editor);
    }

    private function cacheKeySuffix(string $username): string
    {
        $this->bootClient();

        $user = new InMemoryUser($username, TestKernel::PASSWORD, ['ROLE_ADMIN']);
        static::getContainer()->get('security.token_storage')->setToken(
            new UsernamePasswordToken($user, 'moonshine', $user->getRoles()),
        );

        return static::getContainer()->get(TestItemResource::class)->cacheKeySuffix();
    }
}
