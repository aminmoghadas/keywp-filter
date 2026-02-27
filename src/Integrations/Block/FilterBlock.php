<?php

declare(strict_types=1);

namespace KeyWP\Filter\Integrations\Block;

use KeyWP\Filter\Integrations\Shortcode\FilterShortcode;
use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class FilterBlock implements Registrable
{
    public function register(): void
    {
        add_action('init', [$this, 'registerBlock']);
    }

    public function registerBlock(): void
    {
        if (! function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'keywp-filter-block-editor',
            KEYWP_FILTER_URL . 'assets/js/block.js',
            ['wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor'],
            KEYWP_FILTER_VERSION,
            true
        );

        register_block_type('keywp/filter', [
            'api_version' => 2,
            'editor_script' => 'keywp-filter-block-editor',
            'render_callback' => [$this, 'renderBlock'],
        ]);
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public function renderBlock(array $attributes = []): string
    {
        return (new FilterShortcode())->render();
    }
}
