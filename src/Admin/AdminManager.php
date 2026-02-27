<?php

declare(strict_types=1);

namespace KeyWP\Filter\Admin;

use KeyWP\Filter\Infrastructure\Contracts\Registrable;
use KeyWP\Filter\Infrastructure\CacheService;
use KeyWP\Filter\Infrastructure\FilterSetStore;

final class AdminManager implements Registrable
{
    private FilterSetStore $store;

    public function __construct()
    {
        $this->store = new FilterSetStore();
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminAssets']);
        add_action('admin_post_keywp_filter_save_builder', [$this, 'handleSaveBuilder']);
        add_action('admin_post_keywp_filter_reset_ui', [$this, 'handleResetUi']);
        add_action('admin_post_keywp_filter_export_diagnostic', [$this, 'handleDiagnosticExport']);
    }

    public function registerMenu(): void
    {
        add_menu_page(
            __('KeyWP Filter', 'keywp-filter'),
            __('KeyWP Filter', 'keywp-filter'),
            'manage_options',
            'keywp-filter',
            [$this, 'renderBuilderPage'],
            'dashicons-filter',
            56
        );

        add_submenu_page(
            'keywp-filter',
            __('Filter Builder', 'keywp-filter'),
            __('Filter Builder', 'keywp-filter'),
            'manage_options',
            'keywp-filter',
            [$this, 'renderBuilderPage']
        );

        add_submenu_page(
            'keywp-filter',
            __('Debug', 'keywp-filter'),
            __('Debug', 'keywp-filter'),
            'manage_options',
            'keywp-filter-debug',
            [$this, 'renderDebugPage']
        );
    }

    public function registerSettings(): void
    {
        register_setting('keywp_filter_settings', 'keywp_filter_settings', [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitizeSettings'],
            'default' => [],
        ]);
    }

    public function enqueueAdminAssets(string $hook): void
    {
        $allowed = [
            'toplevel_page_keywp-filter',
            'keywp-filter_page_keywp-filter-debug',
        ];
        if (! in_array($hook, $allowed, true)) {
            return;
        }

        wp_enqueue_style('dashicons');
        wp_enqueue_style('keywp-pickr', KEYWP_FILTER_URL . 'assets/vendor/pickr/themes/monolith.min.css', [], '1.9.1');
        wp_enqueue_style('keywp-filter-admin', KEYWP_FILTER_URL . 'assets/css/admin.css', [], KEYWP_FILTER_VERSION);
        wp_enqueue_script('keywp-pickr', KEYWP_FILTER_URL . 'assets/vendor/pickr/pickr.min.js', [], '1.9.1', true);
        wp_enqueue_script('keywp-filter-admin-builder', KEYWP_FILTER_URL . 'assets/js/admin-builder.js', ['jquery', 'jquery-ui-sortable', 'keywp-pickr'], KEYWP_FILTER_VERSION, true);
        wp_localize_script('keywp-filter-admin-builder', 'KeywpFilterAdmin', [
            'i18n' => [
                'priceRange' => (string) __('Price Range', 'keywp-filter'),
                'onlyOnSale' => (string) __('Only On Sale', 'keywp-filter'),
                'onlyInStock' => (string) __('Only In Stock', 'keywp-filter'),
                'featured' => (string) __('Featured', 'keywp-filter'),
                'sortBy' => (string) __('Sort By', 'keywp-filter'),
                'search' => (string) __('Search', 'keywp-filter'),
                'rating' => (string) __('Rating', 'keywp-filter'),
                'filter' => (string) __('Filter', 'keywp-filter'),
                'taxonomy' => (string) __('Taxonomy', 'keywp-filter'),
                'minimumCharacters' => (string) __('Minimum Characters', 'keywp-filter'),
                'noTermsSelected' => (string) __('No terms selected', 'keywp-filter'),
                'oneTermSelected' => (string) __('1 term selected', 'keywp-filter'),
                'termsSelected' => (string) __('%d terms selected', 'keywp-filter'),
                'searchTerms' => (string) __('Search terms...', 'keywp-filter'),
                'selectAll' => (string) __('Select all', 'keywp-filter'),
                'clearAll' => (string) __('Clear all', 'keywp-filter'),
            ],
        ]);
    }

    public function sanitizeSettings(array $input): array
    {
        $accent = $this->sanitizeColorValue($input['accent_color'] ?? null, '#7c3aed');
        $buttonText = $this->sanitizeColorValue($input['button_text_color'] ?? null, '#ffffff');
        $borderColor = $this->sanitizeColorValue($input['border_color'] ?? null, '#cfd7e2');
        $formBackground = $this->sanitizeColorValue($input['form_background_color'] ?? null, '#ffffff');
        $formText = $this->sanitizeColorValue($input['form_text_color'] ?? null, '#1f2a37');
        $inputBackground = $this->sanitizeColorValue($input['input_background_color'] ?? null, '#ffffff');
        $inputText = $this->sanitizeColorValue($input['input_text_color'] ?? null, '#1f2937');
        $resetBg = $this->sanitizeColorValue($input['reset_button_bg_color'] ?? null, '#f8fafc');
        $resetText = $this->sanitizeColorValue($input['reset_button_text_color'] ?? null, '#334155');
        $resetBorder = $this->sanitizeColorValue($input['reset_button_border_color'] ?? null, '#c7d2e4');

        $cleanupOnUninstall = ! empty($input['cleanup_on_uninstall']) ? 1 : 0;
        if (function_exists('update_option')) {
            update_option('keywp_filter_cleanup_on_uninstall', $cleanupOnUninstall);
            (new CacheService())->invalidate();
        }

        return [
            'inherit_theme' => ! empty($input['inherit_theme']) ? 1 : 0,
            'accent_color' => $accent,
            'button_text_color' => $buttonText,
            'border_color' => $borderColor,
            'form_background_color' => $formBackground,
            'form_text_color' => $formText,
            'input_background_color' => $inputBackground,
            'input_text_color' => $inputText,
            'reset_button_bg_color' => $resetBg,
            'reset_button_text_color' => $resetText,
            'reset_button_border_color' => $resetBorder,
            'font_size' => isset($input['font_size']) ? max(12, min(20, absint($input['font_size']))) : 14,
            'radius' => isset($input['radius']) ? max(0, min(24, absint($input['radius']))) : 12,
            'spacing' => isset($input['spacing']) ? max(8, min(32, absint($input['spacing']))) : 16,
            'row_spacing' => isset($input['row_spacing']) ? max(6, min(28, absint($input['row_spacing']))) : 14,
            'border_width' => isset($input['border_width']) ? max(1, min(4, absint($input['border_width']))) : 1,
            'filter_on_click' => ! empty($input['filter_on_click']) ? 1 : 0,
            'ajax_enabled' => ! array_key_exists('ajax_enabled', $input) || ! empty($input['ajax_enabled']) ? 1 : 0,
            'apply_button_text' => isset($input['apply_button_text']) && trim((string) $input['apply_button_text']) !== '' ? sanitize_text_field((string) $input['apply_button_text']) : (string) __('Apply Filters', 'keywp-filter'),
            'show_reset_button' => ! array_key_exists('show_reset_button', $input) || ! empty($input['show_reset_button']) ? 1 : 0,
            'reset_button_text' => isset($input['reset_button_text']) && trim((string) $input['reset_button_text']) !== '' ? sanitize_text_field((string) $input['reset_button_text']) : (string) __('Reset', 'keywp-filter'),
            'show_results_count' => ! array_key_exists('show_results_count', $input) || ! empty($input['show_results_count']) ? 1 : 0,
            'show_active_filters' => ! array_key_exists('show_active_filters', $input) || ! empty($input['show_active_filters']) ? 1 : 0,
            'active_filters_position' => isset($input['active_filters_position']) && in_array((string) $input['active_filters_position'], ['top', 'bottom'], true) ? (string) $input['active_filters_position'] : 'top',
            'cleanup_on_uninstall' => $cleanupOnUninstall,
        ];
    }

    public function renderBuilderPage(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $set = $this->store->getPrimarySet();
        if ($set === null) {
            $this->store->ensureDefaultSetExists();
            $set = $this->store->getPrimarySet();
        }
        if (! is_array($set)) {
            return;
        }

        $uiSettings = (array) get_option('keywp_filter_settings', []);
        $saveBuilderUrl = wp_nonce_url(admin_url('admin-post.php?action=keywp_filter_save_builder'), 'keywp_filter_save_builder');
        $resetUiUrl = wp_nonce_url(admin_url('admin-post.php?action=keywp_filter_reset_ui'), 'keywp_filter_reset_ui');
        $taxonomies = get_object_taxonomies('product', 'objects');
        $taxonomyOptions = '';
        $taxTermsMap = [];
        foreach ($taxonomies as $key => $taxObject) {
            $taxonomyOptions .= '<option value="' . esc_attr((string) $key) . '">' . esc_html((string) $taxObject->labels->name) . '</option>';
            $terms = get_terms([
                'taxonomy' => (string) $key,
                'hide_empty' => false,
            ]);
            if (is_wp_error($terms) || ! is_array($terms)) {
                continue;
            }
            $taxTermsMap[(string) $key] = array_map(static function ($term): array {
                if (! $term instanceof \WP_Term) {
                    return ['slug' => '', 'name' => ''];
                }

                return [
                    'slug' => (string) $term->slug,
                    'name' => (string) $term->name,
                ];
            }, $terms);
        }
        $filterItems = isset($set['filter_items']) && is_array($set['filter_items']) ? $set['filter_items'] : [];

        echo '<div class="wrap kpf-admin-wrap">';
        echo '<div class="kpf-admin-hero">';
        echo '<div class="kpf-admin-logo" aria-hidden="true">K</div>';
        echo '<div class="kpf-admin-title-wrap">';
        echo '<h1>' . esc_html__('Product Filters', 'keywp-filter') . '</h1>';
        echo '<p class="kpf-admin-subtitle">' . esc_html__('Professional WooCommerce filtering for Lite edition.', 'keywp-filter') . '</p>';
        echo '</div>';
        echo '<div class="kpf-admin-hero-actions">';
        echo '<button type="button" id="kpf-top-save" class="button button-primary kpf-btn-main">' . esc_html__('Save', 'keywp-filter') . '</button>';
        echo '</div>';
        echo '</div>';

        echo '<h2 class="nav-tab-wrapper kpf-tabs kpf-tabs-main">';
        echo '<a href="#" class="nav-tab nav-tab-active" data-kpf-tab="filters">' . esc_html__('Filter Presets', 'keywp-filter') . '</a>';
        echo '<a href="#" class="nav-tab" data-kpf-tab="settings">' . esc_html__('Settings', 'keywp-filter') . '</a>';
        echo '<a href="#" class="nav-tab" data-kpf-tab="usage">' . esc_html__('Usage', 'keywp-filter') . '</a>';
        echo '</h2>';

        echo '<div class="kpf-tab-panel is-active" data-kpf-panel="filters">';
        echo '<form id="kpf-builder-form" method="post" action="' . esc_url($saveBuilderUrl) . '">';
        echo '<div class="kpf-admin-card">';
        echo '<div class="kpf-toolbar">';
        echo '<div><span class="kpf-toolbar-label">' . esc_html__('Filter Preset', 'keywp-filter') . '</span> ';
        echo '<select><option>' . esc_html((string) $set['name']) . ' (lite)</option></select></div>';
        echo '<div class="kpf-preset-actions"><button type="button" class="button" disabled>' . esc_html__('Duplicate', 'keywp-filter') . '</button> <button type="button" class="button" disabled>' . esc_html__('New', 'keywp-filter') . '</button> <button type="button" class="button" disabled>' . esc_html__('Delete', 'keywp-filter') . '</button></div>';
        echo '</div>';

        echo '<h2 class="nav-tab-wrapper kpf-tabs kpf-tabs-sub">';
        echo '<a href="#" class="nav-tab nav-tab-active" data-kpf-subtab="filters-core">' . esc_html__('Filters', 'keywp-filter') . '</a>';
        echo '<a href="#" class="nav-tab" data-kpf-subtab="filters-general">' . esc_html__('General', 'keywp-filter') . '</a>';
        echo '</h2>';

        echo '<div class="kpf-subpanel is-active" data-kpf-subpanel="filters-core">';
        echo '<h3>' . esc_html__('Filters', 'keywp-filter') . '</h3>';
        echo '<div class="kpf-list-actions">';
        echo '<button type="button" class="button" id="kpf-expand-all">' . esc_html__('Expand All', 'keywp-filter') . '</button>';
        echo '<button type="button" class="button" id="kpf-collapse-all">' . esc_html__('Collapse All', 'keywp-filter') . '</button>';
        echo '</div>';
        echo '<div id="kpf-filter-items" class="kpf-filter-list">';
        foreach ($filterItems as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $this->renderFilterItemRow((int) $idx, $item, $taxonomies);
        }
        echo '</div>';

        echo '<div class="kpf-add-row">';
        echo '<label>' . esc_html__('Filter Type', 'keywp-filter') . ' <select id="kpf-new-filter-type"><option value="price">' . esc_html__('Price', 'keywp-filter') . '</option><option value="taxonomy">' . esc_html__('Taxonomy', 'keywp-filter') . '</option><option value="on_sale">' . esc_html__('Only On Sale', 'keywp-filter') . '</option><option value="in_stock">' . esc_html__('Only In Stock', 'keywp-filter') . '</option><option value="featured">' . esc_html__('Featured', 'keywp-filter') . '</option><option value="sort">' . esc_html__('Sort By', 'keywp-filter') . '</option><option value="search">' . esc_html__('Search', 'keywp-filter') . '</option><option value="rating">' . esc_html__('Rating', 'keywp-filter') . '</option></select></label> ';
        echo '<button type="button" class="button button-primary" id="kpf-add-filter-item">' . esc_html__('Add Filter +', 'keywp-filter') . '</button>';
        echo '</div>';
        echo '</div>';

        echo '<div class="kpf-subpanel" data-kpf-subpanel="filters-general">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row">' . esc_html__('Set Name', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="set_name" value="' . esc_attr((string) $set['name']) . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Context Type', 'keywp-filter') . '</th><td><select name="context_type">';
        foreach ([
            'all' => __('All', 'keywp-filter'),
            'shop' => __('Shop', 'keywp-filter'),
            'product_cat' => __('Product Category', 'keywp-filter'),
            'product_tag' => __('Product Tag', 'keywp-filter'),
            'search' => __('Search', 'keywp-filter'),
        ] as $k => $label) {
            echo '<option value="' . esc_attr($k) . '" ' . selected((string) $set['context_type'], $k, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Context Value (slug)', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="context_value" value="' . esc_attr((string) $set['context_value']) . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Taxonomy Logic', 'keywp-filter') . '</th><td><select name="tax_relation"><option value="AND" ' . selected((string) $set['tax_relation'], 'AND', false) . '>AND</option><option value="OR" ' . selected((string) $set['tax_relation'], 'OR', false) . '>OR</option></select></td></tr>';
        echo '</tbody></table>';
        echo '</div>';

        echo '<template id="kpf-price-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Price Range', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="price" /><input type="hidden" name="filter_items[__INDEX__][id]" value="price___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Price Range', 'keywp-filter') . '" /></label><label>' . esc_html__('Price UI Type', 'keywp-filter') . ' <select name="filter_items[__INDEX__][settings][mode]"><option value="inputs">' . esc_html__('Min/Max Inputs', 'keywp-filter') . '</option><option value="slider">' . esc_html__('Range Slider', 'keywp-filter') . '</option></select></label></div></div></div></template>';
        echo '<template id="kpf-tax-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Taxonomy', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="taxonomy" /><input type="hidden" name="filter_items[__INDEX__][id]" value="tax___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Taxonomy', 'keywp-filter') . '" /></label><label>' . esc_html__('Taxonomy', 'keywp-filter') . ' <select name="filter_items[__INDEX__][settings][taxonomy]">__TAX_OPTIONS__</select></label><label>' . esc_html__('UI Type', 'keywp-filter') . ' <select name="filter_items[__INDEX__][settings][ui]"><option value="dropdown">' . esc_html__('Dropdown', 'keywp-filter') . '</option><option value="multi_dropdown">' . esc_html__('Multi Dropdown', 'keywp-filter') . '</option><option value="list">' . esc_html__('List', 'keywp-filter') . '</option><option value="radio">' . esc_html__('Radio', 'keywp-filter') . '</option><option value="swatches">' . esc_html__('Swatches', 'keywp-filter') . '</option></select></label><label>' . esc_html__('Term Sorting', 'keywp-filter') . ' <select name="filter_items[__INDEX__][settings][term_sort]"><option value="default">' . esc_html__('Default', 'keywp-filter') . '</option><option value="name_asc">' . esc_html__('Name A-Z', 'keywp-filter') . '</option><option value="name_desc">' . esc_html__('Name Z-A', 'keywp-filter') . '</option><option value="count_desc">' . esc_html__('Count High-Low', 'keywp-filter') . '</option><option value="count_asc">' . esc_html__('Count Low-High', 'keywp-filter') . '</option></select></label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][hierarchy]" value="1" /> ' . esc_html__('Enable hierarchy display', 'keywp-filter') . '</label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][collapsible]" value="1" checked /> ' . esc_html__('Enable collapse/expand', 'keywp-filter') . '</label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][collapsed_default]" value="1" /> ' . esc_html__('Collapsed by default', 'keywp-filter') . '</label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][more_less]" value="1" /> ' . esc_html__('Enable more/less button', 'keywp-filter') . '</label><label>' . esc_html__('Initial visible terms', 'keywp-filter') . ' <input type="number" min="1" max="50" name="filter_items[__INDEX__][settings][more_less_limit]" value="8" /></label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][search]" value="1" checked /> ' . esc_html__('Enable search in terms', 'keywp-filter') . '</label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][show_count]" value="1" checked /> ' . esc_html__('Show count next to terms', 'keywp-filter') . '</label><label>' . esc_html__('Swatch Icon Size', 'keywp-filter') . ' <input type="number" min="14" max="40" name="filter_items[__INDEX__][settings][swatch_size]" value="18" /> px</label><label>' . esc_html__('Swatch Radius', 'keywp-filter') . ' <input type="number" min="0" max="999" name="filter_items[__INDEX__][settings][swatch_radius]" value="999" /> px</label><label>' . esc_html__('Swatch Shape', 'keywp-filter') . ' <select name="filter_items[__INDEX__][settings][swatch_shape]"><option value="circle">' . esc_html__('Circle', 'keywp-filter') . '</option><option value="rounded">' . esc_html__('Rounded', 'keywp-filter') . '</option><option value="square">' . esc_html__('Square', 'keywp-filter') . '</option></select></label><label>' . esc_html__('Swatch Style', 'keywp-filter') . ' <select name="filter_items[__INDEX__][settings][swatch_style]"><option value="solid">' . esc_html__('Solid', 'keywp-filter') . '</option><option value="outline">' . esc_html__('Outline', 'keywp-filter') . '</option></select></label><label>' . esc_html__('Swatch Color', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][settings][swatch_color]" value="#dbe4f3" /></label><label>' . esc_html__('Selected Swatch Color', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][settings][swatch_selected_color]" value="#7c3aed" /></label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][swatch_show_text]" value="1" checked /> ' . esc_html__('Show term text in swatches', 'keywp-filter') . '</label><label>' . esc_html__('Hidden Terms', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][exclude_terms_text]" placeholder="uncategorized, hidden-term" /></label></div></div></div></template>';
        echo '<template id="kpf-on-sale-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Only On Sale', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="on_sale" /><input type="hidden" name="filter_items[__INDEX__][id]" value="onsale___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Only On Sale', 'keywp-filter') . '" /></label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][show_count]" value="1" checked /> ' . esc_html__('Show count next to switch', 'keywp-filter') . '</label></div></div></div></template>';
        echo '<template id="kpf-in-stock-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Only In Stock', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="in_stock" /><input type="hidden" name="filter_items[__INDEX__][id]" value="instock___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Only In Stock', 'keywp-filter') . '" /></label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][show_count]" value="1" checked /> ' . esc_html__('Show count next to switch', 'keywp-filter') . '</label></div></div></div></template>';
        echo '<template id="kpf-featured-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Featured', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="featured" /><input type="hidden" name="filter_items[__INDEX__][id]" value="featured___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Featured', 'keywp-filter') . '" /></label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][show_count]" value="1" checked /> ' . esc_html__('Show count next to switch', 'keywp-filter') . '</label></div></div></div></template>';
        echo '<template id="kpf-sort-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Sort By', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="sort" /><input type="hidden" name="filter_items[__INDEX__][id]" value="sort___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Sort By', 'keywp-filter') . '" /></label></div></div></div></template>';
        echo '<template id="kpf-search-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Search', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="search" /><input type="hidden" name="filter_items[__INDEX__][id]" value="search___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Search', 'keywp-filter') . '" /></label><label>' . esc_html__('Search In', 'keywp-filter') . ' <select name="filter_items[__INDEX__][settings][mode]"><option value="both">' . esc_html__('Text + SKU', 'keywp-filter') . '</option><option value="text">' . esc_html__('Text Only', 'keywp-filter') . '</option><option value="sku">' . esc_html__('SKU Only', 'keywp-filter') . '</option></select></label><label>' . esc_html__('Minimum Characters', 'keywp-filter') . ' <input type="number" min="1" max="10" name="filter_items[__INDEX__][settings][min_chars]" value="3" /></label></div></div></div></template>';
        echo '<template id="kpf-rating-item-template"><div class="kpf-tax-row is-expanded" data-row-index="__INDEX__"><div class="kpf-tax-row-head"><button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html__('Rating', 'keywp-filter') . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div class="kpf-row-actions"><button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></div></div><input type="hidden" name="filter_items[__INDEX__][type]" value="rating" /><input type="hidden" name="filter_items[__INDEX__][id]" value="rating___INDEX__" /><div class="kpf-tax-row-body"><div class="kpf-tax-row-grid"><label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[__INDEX__][label]" value="' . esc_attr__('Rating', 'keywp-filter') . '" /></label><label class="kpf-check-row"><input type="checkbox" name="filter_items[__INDEX__][settings][show_count]" value="1" checked /> ' . esc_html__('Show count next to options', 'keywp-filter') . '</label></div></div></div></template>';
        echo '<input type="hidden" id="kpf-tax-options-html" value="' . esc_attr($taxonomyOptions) . '" />';
        echo '<input type="hidden" id="kpf-tax-terms-map-json" value="' . esc_attr((string) wp_json_encode($taxTermsMap)) . '" />';

        echo '<div class="kpf-footer-actions">';
        echo '<button type="submit" class="button button-primary kpf-btn-main">' . esc_html__('Save', 'keywp-filter') . '</button>';
        echo '</div>';
        echo '</div>';
        echo '</form>';
        echo '</div>';

        echo '<div class="kpf-tab-panel" data-kpf-panel="settings">';
        echo '<form id="kpf-settings-form" method="post" action="options.php">';
        settings_fields('keywp_filter_settings');
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row">' . esc_html__('Inherit From Theme', 'keywp-filter') . '</th><td><label class="kpf-switch"><input type="checkbox" name="keywp_filter_settings[inherit_theme]" value="1" ' . checked(! empty($uiSettings['inherit_theme']), true, false) . ' /><span class="kpf-switch-ui" aria-hidden="true"></span><span class="kpf-switch-text">' . esc_html__('Try to inherit typography/colors from active theme.', 'keywp-filter') . '</span></label></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Accent Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[accent_color]" value="' . esc_attr(isset($uiSettings['accent_color']) ? (string) $uiSettings['accent_color'] : '#7c3aed') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Button Text Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[button_text_color]" value="' . esc_attr(isset($uiSettings['button_text_color']) ? (string) $uiSettings['button_text_color'] : '#ffffff') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Border Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[border_color]" value="' . esc_attr(isset($uiSettings['border_color']) ? (string) $uiSettings['border_color'] : '#cfd7e2') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Form Background Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[form_background_color]" value="' . esc_attr(isset($uiSettings['form_background_color']) ? (string) $uiSettings['form_background_color'] : '#ffffff') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Form Text Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[form_text_color]" value="' . esc_attr(isset($uiSettings['form_text_color']) ? (string) $uiSettings['form_text_color'] : '#1f2a37') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Input Background Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[input_background_color]" value="' . esc_attr(isset($uiSettings['input_background_color']) ? (string) $uiSettings['input_background_color'] : '#ffffff') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Input Text Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[input_text_color]" value="' . esc_attr(isset($uiSettings['input_text_color']) ? (string) $uiSettings['input_text_color'] : '#1f2937') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Reset Button Background', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[reset_button_bg_color]" value="' . esc_attr(isset($uiSettings['reset_button_bg_color']) ? (string) $uiSettings['reset_button_bg_color'] : '#f8fafc') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Reset Button Text Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[reset_button_text_color]" value="' . esc_attr(isset($uiSettings['reset_button_text_color']) ? (string) $uiSettings['reset_button_text_color'] : '#334155') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Reset Button Border Color', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[reset_button_border_color]" value="' . esc_attr(isset($uiSettings['reset_button_border_color']) ? (string) $uiSettings['reset_button_border_color'] : '#c7d2e4') . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Font Size', 'keywp-filter') . '</th><td><input type="number" min="12" max="20" name="keywp_filter_settings[font_size]" value="' . esc_attr((string) (isset($uiSettings['font_size']) ? (int) $uiSettings['font_size'] : 14)) . '" /> px</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Radius', 'keywp-filter') . '</th><td><input type="number" min="0" max="24" name="keywp_filter_settings[radius]" value="' . esc_attr((string) (isset($uiSettings['radius']) ? (int) $uiSettings['radius'] : 12)) . '" /> px</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Spacing', 'keywp-filter') . '</th><td><input type="number" min="8" max="32" name="keywp_filter_settings[spacing]" value="' . esc_attr((string) (isset($uiSettings['spacing']) ? (int) $uiSettings['spacing'] : 16)) . '" /> px</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Row Spacing', 'keywp-filter') . '</th><td><input type="number" min="6" max="28" name="keywp_filter_settings[row_spacing]" value="' . esc_attr((string) (isset($uiSettings['row_spacing']) ? (int) $uiSettings['row_spacing'] : 14)) . '" /> px</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Border Width', 'keywp-filter') . '</th><td><input type="number" min="1" max="4" name="keywp_filter_settings[border_width]" value="' . esc_attr((string) (isset($uiSettings['border_width']) ? (int) $uiSettings['border_width'] : 1)) . '" /> px</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Filter On Click', 'keywp-filter') . '</th><td><label class="kpf-switch"><input type="checkbox" name="keywp_filter_settings[filter_on_click]" value="1" ' . checked(! empty($uiSettings['filter_on_click']), true, false) . ' /><span class="kpf-switch-ui" aria-hidden="true"></span><span class="kpf-switch-text">' . esc_html__('Apply filters immediately when user changes a filter.', 'keywp-filter') . '</span></label></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Apply Button Text', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[apply_button_text]" value="' . esc_attr(isset($uiSettings['apply_button_text']) ? (string) $uiSettings['apply_button_text'] : (string) __('Apply Filters', 'keywp-filter')) . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Show Reset Button', 'keywp-filter') . '</th><td><label class="kpf-switch"><input type="checkbox" name="keywp_filter_settings[show_reset_button]" value="1" ' . checked(! array_key_exists('show_reset_button', $uiSettings) || ! empty($uiSettings['show_reset_button']), true, false) . ' /><span class="kpf-switch-ui" aria-hidden="true"></span><span class="kpf-switch-text">' . esc_html__('Display reset action under the filters.', 'keywp-filter') . '</span></label></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Reset Button Text', 'keywp-filter') . '</th><td><input type="text" class="regular-text" name="keywp_filter_settings[reset_button_text]" value="' . esc_attr(isset($uiSettings['reset_button_text']) ? (string) $uiSettings['reset_button_text'] : (string) __('Reset', 'keywp-filter')) . '" /></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Enable AJAX Filtering', 'keywp-filter') . '</th><td><label class="kpf-switch"><input type="checkbox" name="keywp_filter_settings[ajax_enabled]" value="1" ' . checked(! array_key_exists('ajax_enabled', $uiSettings) || ! empty($uiSettings['ajax_enabled']), true, false) . ' /><span class="kpf-switch-ui" aria-hidden="true"></span><span class="kpf-switch-text">' . esc_html__('Filter products without page reload.', 'keywp-filter') . '</span></label></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Show Results Count', 'keywp-filter') . '</th><td><label class="kpf-switch"><input type="checkbox" name="keywp_filter_settings[show_results_count]" value="1" ' . checked(! array_key_exists('show_results_count', $uiSettings) || ! empty($uiSettings['show_results_count']), true, false) . ' /><span class="kpf-switch-ui" aria-hidden="true"></span><span class="kpf-switch-text">' . esc_html__('Show the results count in filter box.', 'keywp-filter') . '</span></label></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Show Active Filters', 'keywp-filter') . '</th><td><label class="kpf-switch"><input type="checkbox" name="keywp_filter_settings[show_active_filters]" value="1" ' . checked(! array_key_exists('show_active_filters', $uiSettings) || ! empty($uiSettings['show_active_filters']), true, false) . ' /><span class="kpf-switch-ui" aria-hidden="true"></span><span class="kpf-switch-text">' . esc_html__('Display selected filters as removable chips.', 'keywp-filter') . '</span></label></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Active Filters Position', 'keywp-filter') . '</th><td><select name="keywp_filter_settings[active_filters_position]"><option value="top" ' . selected(isset($uiSettings['active_filters_position']) ? (string) $uiSettings['active_filters_position'] : 'top', 'top', false) . '>' . esc_html__('Top of form', 'keywp-filter') . '</option><option value="bottom" ' . selected(isset($uiSettings['active_filters_position']) ? (string) $uiSettings['active_filters_position'] : 'top', 'bottom', false) . '>' . esc_html__('Bottom of form', 'keywp-filter') . '</option></select></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Cleanup On Uninstall', 'keywp-filter') . '</th><td><label class="kpf-switch"><input type="checkbox" name="keywp_filter_settings[cleanup_on_uninstall]" value="1" ' . checked(! empty($uiSettings['cleanup_on_uninstall']), true, false) . ' /><span class="kpf-switch-ui" aria-hidden="true"></span><span class="kpf-switch-text">' . esc_html__('Delete all plugin data when plugin is uninstalled.', 'keywp-filter') . '</span></label></td></tr>';
        echo '</tbody></table>';
        echo '<div class="kpf-settings-actions">';
        echo '<button type="submit" class="button button-primary kpf-btn-main">' . esc_html__('Save Settings', 'keywp-filter') . '</button>';
        echo '<a class="button kpf-btn-ghost" href="' . esc_url($resetUiUrl) . '">' . esc_html__('Reset To Default Preset', 'keywp-filter') . '</a>';
        echo '</div>';
        echo '</form>';
        echo '</div>';

        echo '<div class="kpf-tab-panel" data-kpf-panel="usage">';
        echo '<h3>' . esc_html__('How To Use', 'keywp-filter') . '</h3>';
        echo '<ol>';
        echo '<li>' . esc_html__('Build your filters in the Filters tab and save.', 'keywp-filter') . '</li>';
        echo '<li>' . esc_html__('Place shortcode [keywp_filter] in the shop sidebar/content.', 'keywp-filter') . '</li>';
        echo '<li>' . esc_html__('Or add the KeyWP Filter Widget from Appearance > Widgets.', 'keywp-filter') . '</li>';
        echo '</ol>';
        echo '<p><strong>' . esc_html__('Shortcode:', 'keywp-filter') . '</strong> <code>[keywp_filter]</code></p>';
        echo '<p><strong>' . esc_html__('Widget:', 'keywp-filter') . '</strong> ' . esc_html__('KeyWP Filter Widget', 'keywp-filter') . '</p>';
        echo '<p>' . esc_html__('Lite and Pro share the same UI language. Pro adds advanced capabilities on top of this builder.', 'keywp-filter') . '</p>';
        echo '</div>';

        echo '</div>';
    }

    /**
     * @param array<string,mixed> $item
     * @param array<string,\WP_Taxonomy> $taxonomies
     */
    private function renderFilterItemRow(int $idx, array $item, array $taxonomies): void
    {
        $type = isset($item['type']) ? sanitize_key((string) $item['type']) : '';
        $itemId = isset($item['id']) ? sanitize_key((string) $item['id']) : ($type . '_' . $idx);
        $label = isset($item['label']) ? sanitize_text_field((string) $item['label']) : ($type === 'price' ? (string) __('Price Range', 'keywp-filter') : (string) __('Taxonomy', 'keywp-filter'));
        $settings = isset($item['settings']) && is_array($item['settings']) ? $item['settings'] : [];

        if ($type === 'price') {
            $mode = isset($settings['mode']) && (string) $settings['mode'] === 'slider' ? 'slider' : 'inputs';
            echo '<div class="kpf-tax-row is-expanded" data-row-index="' . esc_attr((string) $idx) . '">';
            echo '<div class="kpf-tax-row-head">';
            echo '<button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html($label) . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
            echo '<div class="kpf-row-actions">';
            echo '<button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
            echo '</div></div>';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][type]" value="price" />';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][id]" value="' . esc_attr($itemId) . '" />';
            echo '<div class="kpf-tax-row-body">';
            echo '<div class="kpf-tax-row-grid">';
            echo '<label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][label]" value="' . esc_attr($label) . '" /></label>';
            echo '<label>' . esc_html__('Price UI Type', 'keywp-filter') . ' <select name="filter_items[' . esc_attr((string) $idx) . '][settings][mode]"><option value="inputs" ' . selected($mode, 'inputs', false) . '>' . esc_html__('Min/Max Inputs', 'keywp-filter') . '</option><option value="slider" ' . selected($mode, 'slider', false) . '>' . esc_html__('Range Slider', 'keywp-filter') . '</option></select></label>';
            echo '</div></div></div>';
            return;
        }

        if ($type === 'on_sale' || $type === 'in_stock' || $type === 'featured') {
            $defaultTitle = $type === 'on_sale' ? __('Only On Sale', 'keywp-filter') : ($type === 'in_stock' ? __('Only In Stock', 'keywp-filter') : __('Featured', 'keywp-filter'));
            $showCount = ! isset($settings['show_count']) || ! empty($settings['show_count']);
            echo '<div class="kpf-tax-row is-expanded" data-row-index="' . esc_attr((string) $idx) . '">';
            echo '<div class="kpf-tax-row-head">';
            echo '<button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html($label !== '' ? $label : (string) $defaultTitle) . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
            echo '<div class="kpf-row-actions">';
            echo '<button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
            echo '</div></div>';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][type]" value="' . esc_attr($type) . '" />';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][id]" value="' . esc_attr($itemId) . '" />';
            echo '<div class="kpf-tax-row-body"><div class="kpf-tax-row-grid">';
            echo '<label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][label]" value="' . esc_attr($label !== '' ? $label : (string) $defaultTitle) . '" /></label>';
            echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][show_count]" value="1" ' . checked($showCount, true, false) . ' /> ' . esc_html__('Show count next to switch', 'keywp-filter') . '</label>';
            echo '</div></div></div>';
            return;
        }
        if ($type === 'rating') {
            $defaultTitle = __('Rating', 'keywp-filter');
            $showCount = ! isset($settings['show_count']) || ! empty($settings['show_count']);
            echo '<div class="kpf-tax-row is-expanded" data-row-index="' . esc_attr((string) $idx) . '">';
            echo '<div class="kpf-tax-row-head">';
            echo '<button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html($label !== '' ? $label : (string) $defaultTitle) . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
            echo '<div class="kpf-row-actions">';
            echo '<button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
            echo '</div></div>';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][type]" value="rating" />';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][id]" value="' . esc_attr($itemId) . '" />';
            echo '<div class="kpf-tax-row-body"><div class="kpf-tax-row-grid">';
            echo '<label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][label]" value="' . esc_attr($label !== '' ? $label : (string) $defaultTitle) . '" /></label>';
            echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][show_count]" value="1" ' . checked($showCount, true, false) . ' /> ' . esc_html__('Show count next to options', 'keywp-filter') . '</label>';
            echo '</div></div></div>';
            return;
        }
        if ($type === 'sort') {
            $defaultTitle = __('Sort By', 'keywp-filter');
            echo '<div class="kpf-tax-row is-expanded" data-row-index="' . esc_attr((string) $idx) . '">';
            echo '<div class="kpf-tax-row-head">';
            echo '<button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html($label !== '' ? $label : (string) $defaultTitle) . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
            echo '<div class="kpf-row-actions">';
            echo '<button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
            echo '</div></div>';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][type]" value="sort" />';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][id]" value="' . esc_attr($itemId) . '" />';
            echo '<div class="kpf-tax-row-body"><div class="kpf-tax-row-grid">';
            echo '<label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][label]" value="' . esc_attr($label !== '' ? $label : (string) $defaultTitle) . '" /></label>';
            echo '</div></div></div>';
            return;
        }
        if ($type === 'search') {
            $defaultTitle = __('Search', 'keywp-filter');
            $mode = isset($settings['mode']) && in_array((string) $settings['mode'], ['text', 'sku', 'both'], true) ? (string) $settings['mode'] : 'both';
            $minChars = isset($settings['min_chars']) ? max(1, min(10, absint((int) $settings['min_chars']))) : 3;
            echo '<div class="kpf-tax-row is-expanded" data-row-index="' . esc_attr((string) $idx) . '">';
            echo '<div class="kpf-tax-row-head">';
            echo '<button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html($label !== '' ? $label : (string) $defaultTitle) . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
            echo '<div class="kpf-row-actions">';
            echo '<button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>';
            echo '<button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
            echo '</div></div>';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][type]" value="search" />';
            echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][id]" value="' . esc_attr($itemId) . '" />';
            echo '<div class="kpf-tax-row-body"><div class="kpf-tax-row-grid">';
            echo '<label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][label]" value="' . esc_attr($label !== '' ? $label : (string) $defaultTitle) . '" /></label>';
            echo '<label>' . esc_html__('Search In', 'keywp-filter') . ' <select name="filter_items[' . esc_attr((string) $idx) . '][settings][mode]"><option value="both" ' . selected($mode, 'both', false) . '>' . esc_html__('Text + SKU', 'keywp-filter') . '</option><option value="text" ' . selected($mode, 'text', false) . '>' . esc_html__('Text Only', 'keywp-filter') . '</option><option value="sku" ' . selected($mode, 'sku', false) . '>' . esc_html__('SKU Only', 'keywp-filter') . '</option></select></label>';
            echo '<label>' . esc_html__('Minimum Characters', 'keywp-filter') . ' <input type="number" min="1" max="10" name="filter_items[' . esc_attr((string) $idx) . '][settings][min_chars]" value="' . esc_attr((string) $minChars) . '" /></label>';
            echo '</div></div></div>';
            return;
        }

        if ($type !== 'taxonomy') {
            return;
        }

        $taxonomy = isset($settings['taxonomy']) ? sanitize_key((string) $settings['taxonomy']) : '';
        $ui = isset($settings['ui']) ? sanitize_key((string) $settings['ui']) : 'dropdown';
        if (! in_array($ui, ['dropdown', 'multi_dropdown', 'list', 'radio', 'swatches'], true)) {
            $ui = 'dropdown';
        }
        $search = ! empty($settings['search']);
        $collapsible = ! array_key_exists('collapsible', $settings) || ! empty($settings['collapsible']);
        $collapsedDefault = ! empty($settings['collapsed_default']);
        $termSort = isset($settings['term_sort']) && in_array((string) $settings['term_sort'], ['default', 'name_asc', 'name_desc', 'count_desc', 'count_asc'], true) ? (string) $settings['term_sort'] : 'default';
        $hierarchy = ! empty($settings['hierarchy']);
        $moreLess = ! empty($settings['more_less']);
        $moreLessLimit = isset($settings['more_less_limit']) ? max(1, min(50, absint((int) $settings['more_less_limit']))) : 8;
        $showCount = ! isset($settings['show_count']) || ! empty($settings['show_count']);
        $swatchSize = isset($settings['swatch_size']) ? max(14, min(40, absint((int) $settings['swatch_size']))) : 18;
        $swatchRadius = isset($settings['swatch_radius']) ? max(0, min(999, absint((int) $settings['swatch_radius']))) : 999;
        $swatchShowText = ! array_key_exists('swatch_show_text', $settings) || ! empty($settings['swatch_show_text']);
        $swatchShape = isset($settings['swatch_shape']) && in_array((string) $settings['swatch_shape'], ['circle', 'rounded', 'square'], true) ? (string) $settings['swatch_shape'] : 'circle';
        $swatchStyle = isset($settings['swatch_style']) && in_array((string) $settings['swatch_style'], ['solid', 'outline'], true) ? (string) $settings['swatch_style'] : 'solid';
        $swatchColor = $this->sanitizeColorValue($settings['swatch_color'] ?? null, '#dbe4f3');
        $swatchSelectedColor = $this->sanitizeColorValue($settings['swatch_selected_color'] ?? null, '#7c3aed');
        $excludeTerms = [];
        if (isset($settings['exclude_terms']) && is_array($settings['exclude_terms'])) {
            foreach ($settings['exclude_terms'] as $slug) {
                $safe = sanitize_title((string) $slug);
                if ($safe !== '') {
                    $excludeTerms[] = $safe;
                }
            }
        }
        $excludeTermsText = implode(', ', $excludeTerms);
        $taxonomyTitle = isset($taxonomies[$taxonomy]) ? (string) $taxonomies[$taxonomy]->labels->name : $label;

        echo '<div class="kpf-tax-row is-expanded" data-row-index="' . esc_attr((string) $idx) . '">';
        echo '<div class="kpf-tax-row-head">';
        echo '<button type="button" class="kpf-row-toggle" aria-expanded="true"><span class="kpf-tax-title">' . esc_html($taxonomyTitle) . '</span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
        echo '<div class="kpf-row-actions">';
        echo '<button type="button" class="kpf-icon-btn kpf-drag-handle" title="' . esc_attr__('Drag to reorder', 'keywp-filter') . '" aria-label="' . esc_attr__('Drag to reorder', 'keywp-filter') . '"><span class="dashicons dashicons-move" aria-hidden="true"></span></button>';
        echo '<button type="button" class="kpf-icon-btn kpf-duplicate-filter-row" title="' . esc_attr__('Duplicate', 'keywp-filter') . '" aria-label="' . esc_attr__('Duplicate', 'keywp-filter') . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>';
        echo '<button type="button" class="kpf-icon-btn kpf-remove-filter-row" title="' . esc_attr__('Remove', 'keywp-filter') . '" aria-label="' . esc_attr__('Remove', 'keywp-filter') . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
        echo '</div></div>';
        echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][type]" value="taxonomy" />';
        echo '<input type="hidden" name="filter_items[' . esc_attr((string) $idx) . '][id]" value="' . esc_attr($itemId) . '" />';
        echo '<div class="kpf-tax-row-body">';
        echo '<div class="kpf-tax-row-grid">';
        echo '<label>' . esc_html__('Label', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][label]" value="' . esc_attr($label) . '" /></label>';
        echo '<label>' . esc_html__('Taxonomy', 'keywp-filter') . ' <select name="filter_items[' . esc_attr((string) $idx) . '][settings][taxonomy]">';
        foreach ($taxonomies as $key => $taxObject) {
            echo '<option value="' . esc_attr((string) $key) . '" ' . selected($taxonomy, (string) $key, false) . '>' . esc_html((string) $taxObject->labels->name) . '</option>';
        }
        echo '</select></label>';
        echo '<label>' . esc_html__('UI Type', 'keywp-filter') . ' <select name="filter_items[' . esc_attr((string) $idx) . '][settings][ui]"><option value="dropdown" ' . selected($ui, 'dropdown', false) . '>' . esc_html__('Dropdown', 'keywp-filter') . '</option><option value="multi_dropdown" ' . selected($ui, 'multi_dropdown', false) . '>' . esc_html__('Multi Dropdown', 'keywp-filter') . '</option><option value="list" ' . selected($ui, 'list', false) . '>' . esc_html__('List', 'keywp-filter') . '</option><option value="radio" ' . selected($ui, 'radio', false) . '>' . esc_html__('Radio', 'keywp-filter') . '</option><option value="swatches" ' . selected($ui, 'swatches', false) . '>' . esc_html__('Swatches', 'keywp-filter') . '</option></select></label>';
        echo '<label>' . esc_html__('Term Sorting', 'keywp-filter') . ' <select name="filter_items[' . esc_attr((string) $idx) . '][settings][term_sort]"><option value="default" ' . selected($termSort, 'default', false) . '>' . esc_html__('Default', 'keywp-filter') . '</option><option value="name_asc" ' . selected($termSort, 'name_asc', false) . '>' . esc_html__('Name A-Z', 'keywp-filter') . '</option><option value="name_desc" ' . selected($termSort, 'name_desc', false) . '>' . esc_html__('Name Z-A', 'keywp-filter') . '</option><option value="count_desc" ' . selected($termSort, 'count_desc', false) . '>' . esc_html__('Count High-Low', 'keywp-filter') . '</option><option value="count_asc" ' . selected($termSort, 'count_asc', false) . '>' . esc_html__('Count Low-High', 'keywp-filter') . '</option></select></label>';
        echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][hierarchy]" value="1" ' . checked($hierarchy, true, false) . ' /> ' . esc_html__('Enable hierarchy display', 'keywp-filter') . '</label>';
        echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][collapsible]" value="1" ' . checked($collapsible, true, false) . ' /> ' . esc_html__('Enable collapse/expand', 'keywp-filter') . '</label>';
        echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][collapsed_default]" value="1" ' . checked($collapsedDefault, true, false) . ' /> ' . esc_html__('Collapsed by default', 'keywp-filter') . '</label>';
        echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][more_less]" value="1" ' . checked($moreLess, true, false) . ' /> ' . esc_html__('Enable more/less button', 'keywp-filter') . '</label>';
        echo '<label>' . esc_html__('Initial visible terms', 'keywp-filter') . ' <input type="number" min="1" max="50" name="filter_items[' . esc_attr((string) $idx) . '][settings][more_less_limit]" value="' . esc_attr((string) $moreLessLimit) . '" /></label>';
        echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][search]" value="1" ' . checked($search, true, false) . ' /> ' . esc_html__('Enable search in terms', 'keywp-filter') . '</label>';
        echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][show_count]" value="1" ' . checked($showCount, true, false) . ' /> ' . esc_html__('Show count next to terms', 'keywp-filter') . '</label>';
        echo '<label>' . esc_html__('Swatch Icon Size', 'keywp-filter') . ' <input type="number" min="14" max="40" name="filter_items[' . esc_attr((string) $idx) . '][settings][swatch_size]" value="' . esc_attr((string) $swatchSize) . '" /> px</label>';
        echo '<label>' . esc_html__('Swatch Radius', 'keywp-filter') . ' <input type="number" min="0" max="999" name="filter_items[' . esc_attr((string) $idx) . '][settings][swatch_radius]" value="' . esc_attr((string) $swatchRadius) . '" /> px</label>';
        echo '<label>' . esc_html__('Swatch Shape', 'keywp-filter') . ' <select name="filter_items[' . esc_attr((string) $idx) . '][settings][swatch_shape]"><option value="circle" ' . selected($swatchShape, 'circle', false) . '>' . esc_html__('Circle', 'keywp-filter') . '</option><option value="rounded" ' . selected($swatchShape, 'rounded', false) . '>' . esc_html__('Rounded', 'keywp-filter') . '</option><option value="square" ' . selected($swatchShape, 'square', false) . '>' . esc_html__('Square', 'keywp-filter') . '</option></select></label>';
        echo '<label>' . esc_html__('Swatch Style', 'keywp-filter') . ' <select name="filter_items[' . esc_attr((string) $idx) . '][settings][swatch_style]"><option value="solid" ' . selected($swatchStyle, 'solid', false) . '>' . esc_html__('Solid', 'keywp-filter') . '</option><option value="outline" ' . selected($swatchStyle, 'outline', false) . '>' . esc_html__('Outline', 'keywp-filter') . '</option></select></label>';
        echo '<label>' . esc_html__('Swatch Color', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][settings][swatch_color]" value="' . esc_attr($swatchColor) . '" /></label>';
        echo '<label>' . esc_html__('Selected Swatch Color', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][settings][swatch_selected_color]" value="' . esc_attr($swatchSelectedColor) . '" /></label>';
        echo '<label class="kpf-check-row"><input type="checkbox" name="filter_items[' . esc_attr((string) $idx) . '][settings][swatch_show_text]" value="1" ' . checked($swatchShowText, true, false) . ' /> ' . esc_html__('Show term text in swatches', 'keywp-filter') . '</label>';
        echo '<label>' . esc_html__('Hidden Terms', 'keywp-filter') . ' <input type="text" name="filter_items[' . esc_attr((string) $idx) . '][exclude_terms_text]" value="' . esc_attr($excludeTermsText) . '" placeholder="uncategorized, hidden-term" /></label>';
        echo '</div></div></div>';
    }

    public function handleSaveBuilder(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'keywp-filter'));
        }
        check_admin_referer('keywp_filter_save_builder');

        $items = [];
        if (isset($_POST['filter_items']) && is_array($_POST['filter_items'])) {
            foreach (wp_unslash($_POST['filter_items']) as $raw) {
                if (! is_array($raw)) {
                    continue;
                }
                $type = isset($raw['type']) ? sanitize_key((string) $raw['type']) : '';
                if (! in_array($type, ['price', 'taxonomy', 'on_sale', 'in_stock', 'featured', 'sort', 'search', 'rating'], true)) {
                    continue;
                }
                $id = isset($raw['id']) ? sanitize_key((string) $raw['id']) : '';
                if ($id === '') {
                    $id = $type . '_' . (count($items) + 1);
                }
                $label = isset($raw['label']) ? sanitize_text_field((string) $raw['label']) : ($type === 'price' ? (string) __('Price Range', 'keywp-filter') : ($type === 'on_sale' ? (string) __('Only On Sale', 'keywp-filter') : ($type === 'in_stock' ? (string) __('Only In Stock', 'keywp-filter') : ($type === 'featured' ? (string) __('Featured', 'keywp-filter') : ($type === 'sort' ? (string) __('Sort By', 'keywp-filter') : ($type === 'search' ? (string) __('Search', 'keywp-filter') : ($type === 'rating' ? (string) __('Rating', 'keywp-filter') : (string) __('Taxonomy', 'keywp-filter'))))))));
                $settings = [];
                if ($type === 'price') {
                    $mode = isset($raw['settings']['mode']) ? sanitize_key((string) $raw['settings']['mode']) : 'inputs';
                    $settings = ['mode' => in_array($mode, ['inputs', 'slider'], true) ? $mode : 'inputs'];
                } elseif ($type === 'on_sale' || $type === 'in_stock' || $type === 'featured') {
                    $settings = [
                        'show_count' => ! array_key_exists('show_count', (array) ($raw['settings'] ?? [])) || ! empty($raw['settings']['show_count']),
                    ];
                } elseif ($type === 'sort') {
                    $settings = [];
                } elseif ($type === 'search') {
                    $mode = isset($raw['settings']['mode']) ? sanitize_key((string) $raw['settings']['mode']) : 'both';
                    $settings = [
                        'mode' => in_array($mode, ['text', 'sku', 'both'], true) ? $mode : 'both',
                        'min_chars' => isset($raw['settings']['min_chars']) ? max(1, min(10, absint($raw['settings']['min_chars']))) : 3,
                    ];
                } elseif ($type === 'rating') {
                    $settings = [
                        'show_count' => ! array_key_exists('show_count', (array) ($raw['settings'] ?? [])) || ! empty($raw['settings']['show_count']),
                    ];
                } else {
                    $taxonomy = isset($raw['settings']['taxonomy']) ? sanitize_key((string) $raw['settings']['taxonomy']) : '';
                    if ($taxonomy === '') {
                        continue;
                    }
                    $ui = isset($raw['settings']['ui']) ? sanitize_key((string) $raw['settings']['ui']) : 'dropdown';
                    if (! in_array($ui, ['dropdown', 'multi_dropdown', 'list', 'radio', 'swatches'], true)) {
                        $ui = 'dropdown';
                    }
                    $excludeTerms = [];
                    $excludeRaw = isset($raw['exclude_terms_text']) ? (string) $raw['exclude_terms_text'] : '';
                    foreach (explode(',', $excludeRaw) as $value) {
                        $slug = sanitize_title(trim($value));
                        if ($slug !== '') {
                            $excludeTerms[] = $slug;
                        }
                    }
                    $settings = [
                        'taxonomy' => $taxonomy,
                        'ui' => $ui,
                        'search' => ! empty($raw['settings']['search']),
                        'collapsible' => ! array_key_exists('collapsible', (array) ($raw['settings'] ?? [])) || ! empty($raw['settings']['collapsible']),
                        'collapsed_default' => ! empty($raw['settings']['collapsed_default']),
                        'term_sort' => isset($raw['settings']['term_sort']) && in_array((string) $raw['settings']['term_sort'], ['default', 'name_asc', 'name_desc', 'count_desc', 'count_asc'], true) ? (string) $raw['settings']['term_sort'] : 'default',
                        'hierarchy' => ! empty($raw['settings']['hierarchy']),
                        'more_less' => ! empty($raw['settings']['more_less']),
                        'more_less_limit' => isset($raw['settings']['more_less_limit']) ? max(1, min(50, absint($raw['settings']['more_less_limit']))) : 8,
                        'show_count' => ! array_key_exists('show_count', (array) ($raw['settings'] ?? [])) || ! empty($raw['settings']['show_count']),
                        'swatch_size' => isset($raw['settings']['swatch_size']) ? max(14, min(40, absint($raw['settings']['swatch_size']))) : 18,
                        'swatch_radius' => isset($raw['settings']['swatch_radius']) ? max(0, min(999, absint($raw['settings']['swatch_radius']))) : 999,
                        'swatch_shape' => isset($raw['settings']['swatch_shape']) && in_array((string) $raw['settings']['swatch_shape'], ['circle', 'rounded', 'square'], true) ? (string) $raw['settings']['swatch_shape'] : 'circle',
                        'swatch_style' => isset($raw['settings']['swatch_style']) && in_array((string) $raw['settings']['swatch_style'], ['solid', 'outline'], true) ? (string) $raw['settings']['swatch_style'] : 'solid',
                        'swatch_color' => $this->sanitizeColorValue($raw['settings']['swatch_color'] ?? null, '#dbe4f3'),
                        'swatch_selected_color' => $this->sanitizeColorValue($raw['settings']['swatch_selected_color'] ?? null, '#7c3aed'),
                        'swatch_show_text' => ! array_key_exists('swatch_show_text', (array) ($raw['settings'] ?? [])) || ! empty($raw['settings']['swatch_show_text']),
                        'exclude_terms' => array_values(array_unique($excludeTerms)),
                    ];
                }

                $items[] = [
                    'id' => $id,
                    'type' => $type,
                    'label' => $label,
                    'settings' => $settings,
                ];
            }
        }

        $this->store->savePrimarySet([
            'name' => isset($_POST['set_name']) ? sanitize_text_field((string) wp_unslash($_POST['set_name'])) : (string) __('Default Filter Set', 'keywp-filter'),
            'context_type' => isset($_POST['context_type']) ? sanitize_key((string) wp_unslash($_POST['context_type'])) : 'all',
            'context_value' => isset($_POST['context_value']) ? sanitize_title((string) wp_unslash($_POST['context_value'])) : '',
            'tax_relation' => isset($_POST['tax_relation']) ? strtoupper(sanitize_key((string) wp_unslash($_POST['tax_relation']))) : 'AND',
            'filter_items' => $items,
            'is_active' => true,
        ]);
        (new CacheService())->invalidate();

        wp_safe_redirect(admin_url('admin.php?page=keywp-filter&updated=1'));
        exit;
    }

    public function handleResetUi(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'keywp-filter'));
        }
        check_admin_referer('keywp_filter_reset_ui');

        update_option('keywp_filter_settings', [
            'inherit_theme' => 0,
            'accent_color' => '#7c3aed',
            'button_text_color' => '#ffffff',
            'border_color' => '#cfd7e2',
            'form_background_color' => '#ffffff',
            'form_text_color' => '#1f2a37',
            'input_background_color' => '#ffffff',
            'input_text_color' => '#1f2937',
            'reset_button_bg_color' => '#f8fafc',
            'reset_button_text_color' => '#334155',
            'reset_button_border_color' => '#c7d2e4',
            'font_size' => 14,
            'radius' => 12,
            'spacing' => 16,
            'row_spacing' => 14,
            'border_width' => 1,
            'filter_on_click' => 0,
            'ajax_enabled' => 1,
            'apply_button_text' => (string) __('Apply Filters', 'keywp-filter'),
            'show_reset_button' => 1,
            'reset_button_text' => (string) __('Reset', 'keywp-filter'),
            'show_results_count' => 1,
            'show_active_filters' => 1,
            'active_filters_position' => 'top',
            'cleanup_on_uninstall' => 0,
        ]);
        if (function_exists('update_option')) {
            update_option('keywp_filter_cleanup_on_uninstall', 0);
        }
        (new CacheService())->invalidate();

        wp_safe_redirect(admin_url('admin.php?page=keywp-filter'));
        exit;
    }

    /**
     * @param mixed $value
     */
    private function sanitizeColorValue($value, string $fallback): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return $fallback;
        }

        $hex = sanitize_hex_color($raw);
        if (is_string($hex) && $hex !== '') {
            return $hex;
        }

        if (preg_match('/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})(?:\s*,\s*((?:0|1)(?:\.\d+)?|0?\.\d+))?\s*\)$/i', $raw, $m) === 1) {
            $r = max(0, min(255, (int) $m[1]));
            $g = max(0, min(255, (int) $m[2]));
            $b = max(0, min(255, (int) $m[3]));
            $a = isset($m[4]) && $m[4] !== '' ? (float) $m[4] : 1.0;
            $a = max(0.0, min(1.0, $a));
            if ($a >= 0.999) {
                return sprintf('rgb(%d, %d, %d)', $r, $g, $b);
            }

            return sprintf('rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim(rtrim(sprintf('%.3F', $a), '0'), '.'));
        }

        return $fallback;
    }

    public function handleDiagnosticExport(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'keywp-filter'));
        }
        check_admin_referer('keywp_filter_export_diagnostic');

        $payload = [
            'plugin_version' => KEYWP_FILTER_VERSION,
            'php' => PHP_VERSION,
            'wp' => get_bloginfo('version'),
            'wc' => defined('WC_VERSION') ? WC_VERSION : null,
            'settings' => (array) get_option('keywp_filter_settings', []),
            'filter_set' => $this->store->getPrimarySet(),
            'cache_version' => (string) get_option('keywp_filter_cache_version', '1'),
            'generated_at' => gmdate('c'),
        ];

        nocache_headers();
        header('Content-Type: application/json; charset=' . get_option('blog_charset'));
        header('Content-Disposition: attachment; filename=keywp-filter-diagnostic.json');
        echo wp_json_encode($payload, JSON_PRETTY_PRINT);
        exit;
    }

    public function renderDebugPage(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        global $wpdb;
        $exportUrl = wp_nonce_url(admin_url('admin-post.php?action=keywp_filter_export_diagnostic'), 'keywp_filter_export_diagnostic');
        $set = $this->store->getPrimarySet();
        $tableExists = (string) $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $this->store->tableName())
        ) === $this->store->tableName();

        echo '<div class="wrap kpf-admin-wrap">';
        echo '<h1>' . esc_html__('KeyWP Filter Debug', 'keywp-filter') . '</h1>';
        echo '<table class="widefat striped"><tbody>';
        echo '<tr><td>PHP</td><td>' . esc_html(PHP_VERSION) . '</td></tr>';
        echo '<tr><td>WordPress</td><td>' . esc_html(get_bloginfo('version')) . '</td></tr>';
        echo '<tr><td>WooCommerce</td><td>' . esc_html(defined('WC_VERSION') ? WC_VERSION : '-') . '</td></tr>';
        echo '<tr><td>Filter Table</td><td>' . esc_html($tableExists ? 'ok' : 'missing') . '</td></tr>';
        echo '<tr><td>Active Set</td><td><code>' . esc_html(wp_json_encode($set)) . '</code></td></tr>';
        echo '<tr><td>Health Endpoint</td><td><code>' . esc_html((string) rest_url('keywp-filter/v1/health')) . '</code></td></tr>';
        echo '</tbody></table>';
        echo '<p><a href="' . esc_url($exportUrl) . '" class="button button-secondary">' . esc_html__('Download Diagnostic Export', 'keywp-filter') . '</a></p>';
        echo '</div>';
    }
}
