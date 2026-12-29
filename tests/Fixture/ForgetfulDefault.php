<?php

declare(strict_types=1);

namespace Ingot\Tests\Fixture;

final readonly class ForgetfulDefault
{
    public function __construct(public Forgetful $value = new Forgetful('news')) {}
}
