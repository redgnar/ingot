<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

final readonly class ObjectDefaults
{
    public function __construct(
        public Slug $slug = new Slug('news'),
        public Slugs $related = new Slugs(new Slug('a'), new Slug('b')),
        public ?AnyValue $value = new AnyValue(1),
    ) {}
}
