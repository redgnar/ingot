<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

use Ingot\Attribute\Transparent;

#[Transparent]
final class Uninitialized
{
    public string $value;

    public function __construct(string $value)
    {
        if ($value !== '') {
            $this->value = $value;
        }
    }
}
