<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class Forgetful
{
    public readonly int $length;

    public function __construct(string $value)
    {
        $this->length = \strlen($value);
    }
}
