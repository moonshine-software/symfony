<?php

declare(strict_types=1);

namespace App\MoonShine\Security;

use MoonShine\Support\Enums\Ability;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Grants every ability except deleting the item 'Protected' and updating a 'closed' one */
final class TestItemVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return Ability::tryFrom($attribute) !== null && ($subject === null || $subject instanceof Item);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if (! $subject instanceof Item) {
            return true;
        }

        return match (Ability::from($attribute)) {
            Ability::DELETE => $subject->getSubject() !== 'Protected',
            Ability::UPDATE => $subject->getStatus() !== 'closed',
            default => true,
        };
    }
}
