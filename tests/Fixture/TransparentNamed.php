<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Name;
use Ingot\Attribute\Transparent;

#[Transparent]
final class TransparentNamed
{
    public function __construct(#[Name('other')] public string $value) {}
}
