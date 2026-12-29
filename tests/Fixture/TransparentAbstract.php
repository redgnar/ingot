<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
abstract class TransparentAbstract
{
    public function __construct(public string $value) {}
}
