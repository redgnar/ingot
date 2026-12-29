<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class SelfWrappingDocblock
{
    /** @param ?SelfWrappingDocblock $value */
    public function __construct(public ?SelfWrappingDocblock $value) {}
}
