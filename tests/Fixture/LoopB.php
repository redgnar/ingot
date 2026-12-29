<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class LoopB
{
    public function __construct(public LoopA $value) {}
}
