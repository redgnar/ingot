<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Discriminator;

#[Discriminator('type', map: ['any' => AnyValue::class])]
interface UnionOfTransparent {}
