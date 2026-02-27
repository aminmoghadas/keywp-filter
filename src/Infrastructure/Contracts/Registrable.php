<?php

declare(strict_types=1);

namespace KeyWP\Filter\Infrastructure\Contracts;

interface Registrable
{
    public function register(): void;
}
