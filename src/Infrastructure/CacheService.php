<?php

declare(strict_types=1);

namespace KeyWP\Filter\Infrastructure;

use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class CacheService implements Registrable
{
    private const VERSION_OPTION = 'keywp_filter_cache_version';

    public function register(): void
    {
        add_action('save_post_product', [$this, 'invalidate']);
        add_action('created_term', [$this, 'invalidateForTaxonomy'], 10, 3);
        add_action('edited_term', [$this, 'invalidateForTaxonomy'], 10, 3);
        add_action('delete_term', [$this, 'invalidateForTaxonomy'], 10, 5);
    }

    public function get(string $key): mixed
    {
        return get_transient($this->prefix() . $key);
    }

    public function set(string $key, mixed $value, int $ttl = 300): void
    {
        set_transient($this->prefix() . $key, $value, $ttl);
    }

    public function invalidate(): void
    {
        update_option(self::VERSION_OPTION, time());
    }

    public function invalidateForTaxonomy($termId, $ttId, $taxonomy): void
    {
        if (in_array((string) $taxonomy, ['product_cat', 'product_tag'], true) || str_starts_with((string) $taxonomy, 'pa_')) {
            $this->invalidate();
        }
    }

    private function prefix(): string
    {
        $version = (string) get_option(self::VERSION_OPTION, '1');

        return 'kpf_' . $version . '_';
    }
}
