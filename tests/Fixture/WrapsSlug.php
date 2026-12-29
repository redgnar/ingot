<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class WrapsSlug
{
    public function __construct(public ?Slug $value) {}
}
