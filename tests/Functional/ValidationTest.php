<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Symfony\Tests\Fixtures\Entity\Item;
use MoonShine\Symfony\Tests\Fixtures\Entity\Ticket;
use MoonShine\Symfony\Validation\DoctrinePresenceVerifier;
use MoonShine\Symfony\Validation\FormValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Constraints\NotBlank;

/** A form is validated with rules() of the page before anything is written */
final class ValidationTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->logIn();
        $this->client->request('GET', self::RESOURCE . '/form-page');
    }

    private function post(array $data): array
    {
        $this->client->xmlHttpRequest('POST', self::RESOURCE . '/crud', $data + ['_token' => $this->formTokenFromPage()]);

        return json_decode($this->content(), true) ?? [];
    }

    private function formTokenFromPage(): string
    {
        $this->client->request('GET', self::RESOURCE . '/form-page');

        return $this->formToken();
    }

    public function testInvalidDataGives422WithFieldErrorsAndWritesNothing(): void
    {
        $json = $this->post(['subject' => 'x', 'status' => 'bogus']);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('subject', $json['errors']);
        self::assertArrayHasKey('status', $json['errors']);
        self::assertNotEmpty($json['message']);
        self::assertCount(0, $this->em()->getRepository(Item::class)->findAll());
    }

    public function testLaravelStringRulesWork(): void
    {
        $json = $this->post(['subject' => 'Valid subject', 'status' => 'new', 'priority' => '9']);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('priority', $json['errors']);
        self::assertArrayNotHasKey('subject', $json['errors']);
        self::assertCount(0, $this->em()->getRepository(Item::class)->findAll());
    }

    public function testLaravelAndSymfonyErrorsAreMerged(): void
    {
        $json = $this->post(['subject' => 'x', 'status' => 'new', 'priority' => 'abc']);

        self::assertArrayHasKey('subject', $json['errors']);
        self::assertArrayHasKey('priority', $json['errors']);
    }

    public function testMixedKindsInOneFieldAreRejected(): void
    {
        $this->expectException(\LogicException::class);

        FormValidator::split(['subject' => ['required', new NotBlank()]]);
    }

    public function testUnknownRuleTypeIsRejected(): void
    {
        $this->expectException(\LogicException::class);

        FormValidator::split(['subject' => [42]]);
    }

    public function testMissingRequiredFieldIsAViolation(): void
    {
        $this->post(['status' => 'new']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testNonAjaxInvalidFormGoesBackWithErrorsAndOldInput(): void
    {
        $form = self::RESOURCE . '/form-page';
        $this->client->request('GET', $form);
        $token = $this->formToken();

        $this->client->request('POST', self::RESOURCE . '/crud', ['subject' => 'x', 'status' => 'new', '_token' => $token], [], ['HTTP_REFERER' => 'http://localhost' . $form]);
        self::assertResponseRedirects('http://localhost' . $form);
        self::assertCount(0, $this->em()->getRepository(Item::class)->findAll());

        $this->client->followRedirect();
        self::assertStringContainsString('too short', $this->content());
        self::assertMatchesRegularExpression('/name="subject"[^>]*value="x"|value="x"[^>]*name="subject"/', $this->content());

        $this->client->request('GET', $form);
        self::assertStringNotContainsString('too short', $this->content());
    }

    public function testNonAjaxInvalidFormWithoutRefererFallsBackToTheFormPage(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page');

        $this->client->request('POST', self::RESOURCE . '/crud', ['subject' => 'x', 'status' => 'new', '_token' => $this->formToken()]);

        self::assertResponseRedirects(self::RESOURCE . '/form-page');
    }

    /** @return array<string, mixed> */
    private function postUnique(string $path, array $data): array
    {
        $uri = '/admin/resource/test-unique-item-resource';
        $this->client->request('GET', $uri . '/unique-form-page');
        $this->client->xmlHttpRequest('POST', $uri . $path, $data + ['_token' => $this->formToken()]);

        return json_decode($this->content(), true) ?? [];
    }

    public function testUniqueRuleRejectsADuplicateSubject(): void
    {
        $this->seed(1);

        $json = $this->postUnique('/crud', ['subject' => 'Item 1', 'status' => 'new']);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('subject', $json['errors']);
        self::assertSame(1, $this->itemCount());
    }

    public function testUniqueRuleIgnoresTheEditedRow(): void
    {
        $this->seed(2);

        $this->postUnique('/crud/1/update', ['subject' => 'Item 1', 'status' => 'new']);
        self::assertResponseIsSuccessful();

        $json = $this->postUnique('/crud/1/update', ['subject' => 'Item 2', 'status' => 'new']);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('subject', $json['errors']);
    }

    public function testExistsRuleChecksTheTableByName(): void
    {
        $this->seed(1);

        $json = $this->postUnique('/crud', ['subject' => 'Fresh', 'status' => 'bogus']);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('status', $json['errors']);
        self::assertArrayNotHasKey('subject', $json['errors']);

        $this->postUnique('/crud', ['subject' => 'Fresh', 'status' => 'new']);
        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->itemCount());
    }

    public function testPrepareForValidationMergeIsValidatedAndSaved(): void
    {
        $this->seed(1);

        $this->postUnique('/crud', ['subject' => '  Item 1  ', 'status' => 'new']);
        self::assertResponseStatusCodeSame(422);

        $this->postUnique('/crud', ['subject' => '  Spaced  ', 'status' => 'new']);
        self::assertResponseIsSuccessful();

        $subjects = array_map(static fn (Item $item): string => $item->getSubject(), $this->em()->getRepository(Item::class)->findAll());
        self::assertContains('Spaced', $subjects);
    }

    public function testOnlyKeepsTheRulesOfOneField(): void
    {
        $this->seed(1);
        $this->client->request('GET', '/admin');
        $resource = static::getContainer()->get(\MoonShine\Contracts\Core\DependencyInjection\CoreContract::class)
            ->getResources()->findByUri('test-unique-item-resource');
        $resource->setActivePage($resource->getFormPage());

        static::getContainer()->get('request_stack')->push(Request::create('/admin', 'POST', ['subject' => '', 'status' => 'bogus']));
        $validator = static::getContainer()->get(FormValidator::class);

        self::assertSame(['subject', 'status'], array_keys($validator->validate($resource)));
        self::assertSame(['status'], array_keys($validator->validate($resource, 'status')));
    }

    /** Ticket has no table name of its own and a camelCase column: the schema tool leaves both unquoted, which PostgreSQL folds to lower case and MySQL keeps */
    public function testPresenceVerifierQuotesNamesLikeTheSchemaTool(): void
    {
        $verifier = new DoctrinePresenceVerifier($this->em());

        self::assertSame(0, $verifier->getCount(Ticket::class, 'startsAt', '2030-01-01 00:00:00'));
    }

    public function testValidDataIsSaved(): void
    {
        $this->post(['subject' => 'Valid subject', 'status' => 'new']);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->em()->getRepository(Item::class)->findAll());
    }
}
