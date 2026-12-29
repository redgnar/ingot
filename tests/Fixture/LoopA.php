<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class LoopA
{
    public function __construct(public LoopB $value) {}
}
