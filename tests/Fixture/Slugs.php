<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Constraints;
use Ingot\Attribute\Transparent;

#[Transparent]
final class Slugs
{
    /** @var list<Slug> */
    public readonly array $slugs;

    /** Neither read from the document nor written to it. */
    public readonly int|string $count;

    public function __construct(
        #[Constraints(minItems: 1, maxItems: 3)]
        Slug ...$slugs,
    ) {
        $this->slugs = array_values($slugs);
        $this->count = \count($slugs);
    }
}
