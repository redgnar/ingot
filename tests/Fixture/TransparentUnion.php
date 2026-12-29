<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Discriminator;
use Ingot\Attribute\Transparent;

#[Transparent]
#[Discriminator('type')]
class TransparentUnion
{
    public function __construct(public string $value) {}
}
