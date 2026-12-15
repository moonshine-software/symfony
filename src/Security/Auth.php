<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Security;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Optional bridge to symfony/security-bundle: without it the admin runs without authentication.
 */
final readonly class Auth
{
    public function __construct(
        private ?Security $security = null,
        private ?AuthenticationUtils $authenticationUtils = null,
        private ?TranslatorInterface $translator = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->security !== null;
    }

    public function getUser(): ?UserInterface
    {
        return $this->security?->getUser();
    }

    /** No security bundle or no authenticated user: everything is allowed, as the login page and anonymous panels expect */
    public function allows(string $attribute, mixed $subject = null): bool
    {
        if ($this->security === null || $this->security->getUser() === null) {
            return true;
        }

        return $this->security->isGranted($attribute, $subject);
    }

    public function getLastError(): ?string
    {
        $error = $this->authenticationUtils?->getLastAuthenticationError();

        if ($error === null) {
            return null;
        }

        return $this->translator?->trans($error->getMessageKey(), $error->getMessageData(), 'security')
            ?? strtr($error->getMessageKey(), $error->getMessageData());
    }
}
