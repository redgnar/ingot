<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Format;
use Ingot\Attribute\Transparent;

#[Transparent]
final readonly class Day
{
    public function __construct(
        #[Format('date')]
        public \DateTimeImmutable $value,
    ) {}
}
