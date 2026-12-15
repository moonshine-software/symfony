<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Exception;

/** A submitted value cannot be converted: the controller answers 422 instead of 500 */
final class InvalidInputException extends \InvalidArgumentException
{
}
