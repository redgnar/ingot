<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class AnyValue
{
    public function __construct(public mixed $value) {}
}
