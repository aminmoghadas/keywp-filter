<?php

declare(strict_types=1);

namespace KeyWP\Filter\Core;

final class Filter
{
    public function __construct(
        public string $type,
        public string $label,
        public array $options = []
    ) {
    }
}
