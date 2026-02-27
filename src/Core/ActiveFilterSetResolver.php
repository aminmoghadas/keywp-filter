<?php

declare(strict_types=1);

namespace KeyWP\Filter\Core;

use KeyWP\Filter\Infrastructure\FilterSetStore;

final class ActiveFilterSetResolver
{
    private FilterSetStore $store;

    public function __construct(?FilterSetStore $store = null)
    {
        $this->store = $store ?? new FilterSetStore();
    }

    /**
     * Returns active set config for current request context.
     *
     * @return array{
     *   should_apply: bool,
     *   tax_relation: string,
     *   filter_items: array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>
     * }
     */
    public function getActiveSetConfig(): array
    {
        return $this->store->getActiveConfigForContext($this->currentContext());
    }

    /**
     * @return array{type: string, value: string}
     */
    private function currentContext(): array
    {
        if (is_shop()) {
            return ['type' => 'shop', 'value' => 'shop'];
        }
        if (is_product_category()) {
            $term = get_queried_object();
            return ['type' => 'product_cat', 'value' => $term instanceof \WP_Term ? (string) $term->slug : ''];
        }
        if (is_product_tag()) {
            $term = get_queried_object();
            return ['type' => 'product_tag', 'value' => $term instanceof \WP_Term ? (string) $term->slug : ''];
        }
        if (is_search()) {
            return ['type' => 'search', 'value' => 'search'];
        }

        return ['type' => 'unknown', 'value' => ''];
    }
}
