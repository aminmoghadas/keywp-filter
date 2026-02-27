<?php

declare(strict_types=1);

namespace KeyWP\Filter\Core;

final class FilterSet
{
    public function __construct(
        public int $id,
        public string $name,
        public array $filters = [],
        public array $contextRules = []
    ) {
    }
}
