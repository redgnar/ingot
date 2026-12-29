<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class TransparentPair
{
    public function __construct(public string $first, public string $second) {}
}
