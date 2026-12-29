<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

final readonly class Article
{
    public function __construct(
        public Slug $slug,
        public Slugs $related,
        public ?Slug $parent = null,
    ) {}
}
