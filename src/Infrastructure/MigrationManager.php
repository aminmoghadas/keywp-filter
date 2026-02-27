<?php

declare(strict_types=1);

namespace KeyWP\Filter\Infrastructure;

use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class MigrationManager implements Registrable
{
    private const OPTION_SCHEMA = 'keywp_filter_schema_version';
    private const CURRENT_SCHEMA = '2.2.0';

    public function register(): void
    {
        add_action('init', [$this, 'maybeMigrate']);
    }

    public function maybeMigrate(): void
    {
        $installed = (string) get_option(self::OPTION_SCHEMA, '0.0.0');
        if (version_compare($installed, self::CURRENT_SCHEMA, '>=')) {
            return;
        }

        $this->createFilterSetTable();
        $defaults = [
            'inherit_theme' => 0,
            'accent_color' => '#7c3aed',
            'radius' => 12,
            'spacing' => 16,
            'row_spacing' => 14,
            'border_width' => 1,
            'border_color' => '#cfd7e2',
            'form_background_color' => '#ffffff',
            'form_text_color' => '#1f2a37',
            'input_background_color' => '#ffffff',
            'input_text_color' => '#1f2937',
            'font_size' => 14,
            'button_text_color' => '#ffffff',
            'reset_button_bg_color' => '#f8fafc',
            'reset_button_text_color' => '#334155',
            'reset_button_border_color' => '#c7d2e4',
            'filter_on_click' => 0,
            'ajax_enabled' => 1,
            'apply_button_text' => (string) __('Apply Filters', 'keywp-filter'),
            'show_reset_button' => 1,
            'reset_button_text' => (string) __('Reset', 'keywp-filter'),
            'show_results_count' => 1,
            'cleanup_on_uninstall' => 0,
        ];

        $current = (array) get_option('keywp_filter_settings', []);
        update_option('keywp_filter_settings', wp_parse_args($current, $defaults));
        if (get_option('keywp_filter_cleanup_on_uninstall', null) === null) {
            update_option('keywp_filter_cleanup_on_uninstall', 0);
        }
        $this->migrateLegacyPostTypeData();
        (new FilterSetStore())->ensureDefaultSetExists();
        update_option(self::OPTION_SCHEMA, self::CURRENT_SCHEMA);
    }

    private function createFilterSetTable(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = $wpdb->prefix . FilterSetStore::TABLE_SUFFIX;
        $charsetCollate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            context_type VARCHAR(32) NOT NULL DEFAULT 'all',
            context_value VARCHAR(190) NOT NULL DEFAULT '',
            enable_price TINYINT(1) NOT NULL DEFAULT 1,
            price_mode VARCHAR(16) NOT NULL DEFAULT 'inputs',
            tax_relation VARCHAR(3) NOT NULL DEFAULT 'AND',
            filters_json LONGTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY context_type (context_type),
            KEY is_active (is_active)
        ) {$charsetCollate};";

        dbDelta($sql);
    }

    private function migrateLegacyPostTypeData(): void
    {
        $store = new FilterSetStore();
        if ($store->getPrimarySet() !== null) {
            return;
        }

        $posts = get_posts([
            'post_type' => 'keywp_filter_set',
            'post_status' => 'publish',
            'numberposts' => 1,
        ]);
        if (! is_array($posts) || $posts === []) {
            return;
        }

        $post = $posts[0];
        $filterItems = [];
        if ((int) get_post_meta((int) $post->ID, '_kpf_enable_price', true) !== 0) {
            $filterItems[] = [
                'id' => 'price_1',
                'type' => 'price',
                'label' => (string) __('Price Range', 'keywp-filter'),
                'settings' => ['mode' => 'inputs'],
            ];
        }

        if ((int) get_post_meta((int) $post->ID, '_kpf_enable_category', true) !== 0) {
            $filterItems[] = [
                'id' => 'tax_1',
                'type' => 'taxonomy',
                'label' => (string) __('Categories', 'keywp-filter'),
                'settings' => [
                    'taxonomy' => 'product_cat',
                    'ui' => 'dropdown',
                    'search' => true,
                    'exclude_terms' => [],
                ],
            ];
        }
        if ((int) get_post_meta((int) $post->ID, '_kpf_enable_attribute', true) !== 0) {
            $attr = sanitize_key((string) get_post_meta((int) $post->ID, '_kpf_attribute_taxonomy', true));
            if ($attr !== '') {
                $filterItems[] = [
                    'id' => 'tax_2',
                    'type' => 'taxonomy',
                    'label' => 'Attribute',
                    'settings' => [
                        'taxonomy' => 'pa_' . $attr,
                        'ui' => 'dropdown',
                        'search' => true,
                        'exclude_terms' => [],
                    ],
                ];
            }
        }

        $store->savePrimarySet([
            'name' => isset($post->post_title) ? (string) $post->post_title : (string) __('Default Filter Set', 'keywp-filter'),
            'context_type' => (string) get_post_meta((int) $post->ID, '_kpf_context_type', true),
            'context_value' => (string) get_post_meta((int) $post->ID, '_kpf_context_value', true),
            'tax_relation' => 'AND',
            'filter_items' => $filterItems,
            'is_active' => true,
        ]);
    }
}
