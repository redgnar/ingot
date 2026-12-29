<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Constraints;
use Ingot\Attribute\Transparent;

#[Transparent]
final readonly class Slug
{
    public function __construct(
        #[Constraints(maxLength: 10, pattern: '^[a-z]+$')]
        public string $value,
    ) {
        if ($value === 'forbidden') {
            throw new \DomainException('This slug is taken.');
        }
    }
}
