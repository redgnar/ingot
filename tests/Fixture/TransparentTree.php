<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class TransparentTree
{
    /** @var list<TransparentTree> */
    public array $children;

    public function __construct(TransparentTree ...$children)
    {
        $this->children = array_values($children);
    }
}
