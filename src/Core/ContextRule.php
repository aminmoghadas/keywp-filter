<?php

declare(strict_types=1);

namespace KeyWP\Filter\Core;

final class ContextRule
{
    public function __construct(
        public string $type,
        public string $value
    ) {
    }
}
