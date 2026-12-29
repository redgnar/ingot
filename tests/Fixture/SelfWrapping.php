<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class SelfWrapping
{
    public function __construct(public ?SelfWrapping $value) {}
}
