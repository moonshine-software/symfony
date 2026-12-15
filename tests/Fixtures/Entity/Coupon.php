<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Identifier assigned by the application, not by the database */
#[ORM\Entity]
class Coupon
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $code;

    #[ORM\Column]
    private int $discount = 0;

    public function __construct(string $code = '')
    {
        $this->code = $code;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getDiscount(): int
    {
        return $this->discount;
    }
}
