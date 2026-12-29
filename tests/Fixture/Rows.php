<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class Rows
{
    /** @var list<list<int>> */
    public array $rows;

    /** @param list<int> ...$rows */
    public function __construct(array ...$rows)
    {
        $this->rows = array_values($rows);
    }
}
