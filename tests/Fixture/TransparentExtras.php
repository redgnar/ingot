<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Extras;
use Ingot\Attribute\Transparent;

#[Transparent]
final class TransparentExtras
{
    /** @param array<string, mixed> $value */
    public function __construct(#[Extras] public array $value) {}
}
