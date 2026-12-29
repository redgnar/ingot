<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Format;

final readonly class DateDefaults
{
    public function __construct(
        #[Format('date')]
        public \DateTimeImmutable $day = new \DateTimeImmutable(),
        public Day $wrapped = new Day(new \DateTimeImmutable()),
    ) {}
}
