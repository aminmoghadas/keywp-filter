<?php

declare(strict_types=1);

namespace KeyWP\Filter\Integrations\Shortcode;

use KeyWP\Filter\Core\ActiveFilterSetResolver;
use KeyWP\Filter\Core\QueryService;
use KeyWP\Filter\Core\UrlStateService;
use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class FilterShortcode implements Registrable
{
    private QueryService $queryService;

    public function __construct(?QueryService $queryService = null)
    {
        $this->queryService = $queryService ?? new QueryService();
    }

    public function register(): void
    {
        add_shortcode('keywp_filter', [$this, 'render']);
    }

    public function render(): string
    {
        $config = (new ActiveFilterSetResolver())->getActiveSetConfig();
        if (! $config['should_apply']) {
            return '';
        }

        $request = $this->queryService->requestFromGlobals();
        $resultCount = isset($GLOBALS['wp_query']) && $GLOBALS['wp_query'] instanceof \WP_Query ? (int) $GLOBALS['wp_query']->found_posts : 0;
        $loopPerPage = isset($GLOBALS['wp_query']) && $GLOBALS['wp_query'] instanceof \WP_Query ? (int) $GLOBALS['wp_query']->get('posts_per_page') : 0;
        if ($loopPerPage < 1) {
            $loopPerPage = (int) apply_filters('loop_shop_per_page', (int) get_option('posts_per_page', 12));
        }

        return $this->renderFromRequest($request, $config, $resultCount, '', $loopPerPage);
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     * @param array{should_apply?:bool,tax_relation?:string,filter_items?:array<int,array<string,mixed>>} $config
     */
    public function renderFromRequest(array $request, array $config, int $resultCount = 0, string $baseUrl = '', int $loopPerPage = 0): string
    {
        if (empty($config['should_apply'])) {
            return '';
        }

        $pluginSettings = (array) get_option('keywp_filter_settings', []);
        $class = ! empty($pluginSettings['inherit_theme']) ? 'kpf--inherit-theme' : 'kpf--default-theme';
        $filterOnClick = ! empty($pluginSettings['filter_on_click']);
        $applyButtonText = isset($pluginSettings['apply_button_text']) && trim((string) $pluginSettings['apply_button_text']) !== '' ? sanitize_text_field((string) $pluginSettings['apply_button_text']) : (string) __('Apply Filters', 'keywp-filter');
        $showResetButton = ! array_key_exists('show_reset_button', $pluginSettings) || ! empty($pluginSettings['show_reset_button']);
        $resetButtonText = isset($pluginSettings['reset_button_text']) && trim((string) $pluginSettings['reset_button_text']) !== '' ? sanitize_text_field((string) $pluginSettings['reset_button_text']) : (string) __('Reset', 'keywp-filter');
        $showResultsCount = ! array_key_exists('show_results_count', $pluginSettings) || ! empty($pluginSettings['show_results_count']);
        $showActiveFilters = ! array_key_exists('show_active_filters', $pluginSettings) || ! empty($pluginSettings['show_active_filters']);
        $activeFiltersPosition = isset($pluginSettings['active_filters_position']) && in_array((string) $pluginSettings['active_filters_position'], ['top', 'bottom'], true) ? (string) $pluginSettings['active_filters_position'] : 'top';
        $stateService = new UrlStateService();
        $resetUrl = $stateService->resetUrl($baseUrl);
        if ($loopPerPage < 1) {
            $loopPerPage = (int) apply_filters('loop_shop_per_page', (int) get_option('posts_per_page', 12));
        }
        $filterItems = isset($config['filter_items']) && is_array($config['filter_items']) ? $config['filter_items'] : [];
        [$priceFloor, $priceCeil] = $this->priceRangeBounds();
        $activeFiltersHtml = $showActiveFilters ? $this->renderActiveFiltersFromRequest($request, $config, $resetUrl) : '';

        $countContext = [
            'request' => $request,
            'config' => $config,
        ];

        ob_start();
        ?>
        <form class="kpf-form <?php echo esc_attr($class); ?>" method="get" aria-label="<?php esc_attr_e('Product Filters', 'keywp-filter'); ?>" data-kpf-per-page="<?php echo esc_attr((string) max(1, $loopPerPage)); ?>">
            <?php if ($showResultsCount) : ?>
                <p class="kpf-count kpf-count--top" aria-live="polite"><?php echo esc_html(sprintf(__('Results: %d', 'keywp-filter'), $resultCount)); ?></p>
            <?php endif; ?>
            <?php if ($activeFiltersHtml !== '' && $activeFiltersPosition === 'top') : ?>
                <?php echo $activeFiltersHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endif; ?>
            <?php foreach ($filterItems as $item) : ?>
                <?php
                if (! is_array($item)) {
                    continue;
                }
                $itemId = isset($item['id']) ? sanitize_key((string) $item['id']) : '';
                $type = isset($item['type']) ? sanitize_key((string) $item['type']) : '';
                $label = isset($item['label']) ? sanitize_text_field((string) $item['label']) : '';
                $itemSettings = isset($item['settings']) && is_array($item['settings']) ? $item['settings'] : [];
                if ($itemId === '' || ! in_array($type, ['price', 'taxonomy', 'on_sale', 'in_stock', 'featured', 'sort', 'search', 'rating'], true)) {
                    continue;
                }
                ?>
                <?php if ($type === 'search') : ?>
                    <?php
                    $searchMode = isset($itemSettings['mode']) && in_array((string) $itemSettings['mode'], ['text', 'sku', 'both'], true) ? (string) $itemSettings['mode'] : 'both';
                    $minChars = isset($itemSettings['min_chars']) ? max(1, min(10, absint((int) $itemSettings['min_chars']))) : 3;
                    $searchLabel = $label !== '' ? $label : (string) __('Search', 'keywp-filter');
                    $searchTerm = isset($request['search'][$itemId]) ? sanitize_text_field((string) $request['search'][$itemId]) : '';
                    $placeholder = $searchMode === 'sku' ? (string) __('Search SKU...', 'keywp-filter') : (string) __('Search products...', 'keywp-filter');
                    ?>
                    <div class="kpf-row">
                        <label><?php echo esc_html($searchLabel); ?></label>
                        <input type="text" class="kpf-search-input" data-kpf-min-chars="<?php echo esc_attr((string) $minChars); ?>" name="kpf_search[<?php echo esc_attr($itemId); ?>]" value="<?php echo esc_attr($searchTerm); ?>" placeholder="<?php echo esc_attr($placeholder); ?>" />
                    </div>
                    <?php continue; ?>
                <?php endif; ?>
                <?php if ($type === 'rating') : ?>
                    <?php
                    $ratingLabel = $label !== '' ? $label : (string) __('Rating', 'keywp-filter');
                    $selectedRating = isset($request['rating'][$itemId]) ? absint($request['rating'][$itemId]) : 0;
                    $showCount = ! isset($itemSettings['show_count']) || ! empty($itemSettings['show_count']);
                    $count5 = $showCount ? $this->facetedRatingCount($itemId, 5, $countContext) : null;
                    $count4 = $showCount ? $this->facetedRatingCount($itemId, 4, $countContext) : null;
                    $count3 = $showCount ? $this->facetedRatingCount($itemId, 3, $countContext) : null;
                    $count2 = $showCount ? $this->facetedRatingCount($itemId, 2, $countContext) : null;
                    $count1 = $showCount ? $this->facetedRatingCount($itemId, 1, $countContext) : null;
                    ?>
                    <div class="kpf-row">
                        <label><?php echo esc_html($ratingLabel); ?></label>
                        <select name="kpf_rating[<?php echo esc_attr($itemId); ?>]">
                            <option value=""><?php esc_html_e('All ratings', 'keywp-filter'); ?></option>
                            <option value="5" <?php selected($selectedRating, 5); ?>><?php echo esc_html((string) __('5 stars', 'keywp-filter') . ($count5 !== null ? ' (' . $count5 . ')' : '')); ?></option>
                            <option value="4" <?php selected($selectedRating, 4); ?>><?php echo esc_html((string) __('4 stars & up', 'keywp-filter') . ($count4 !== null ? ' (' . $count4 . ')' : '')); ?></option>
                            <option value="3" <?php selected($selectedRating, 3); ?>><?php echo esc_html((string) __('3 stars & up', 'keywp-filter') . ($count3 !== null ? ' (' . $count3 . ')' : '')); ?></option>
                            <option value="2" <?php selected($selectedRating, 2); ?>><?php echo esc_html((string) __('2 stars & up', 'keywp-filter') . ($count2 !== null ? ' (' . $count2 . ')' : '')); ?></option>
                            <option value="1" <?php selected($selectedRating, 1); ?>><?php echo esc_html((string) __('1 star & up', 'keywp-filter') . ($count1 !== null ? ' (' . $count1 . ')' : '')); ?></option>
                        </select>
                    </div>
                    <?php continue; ?>
                <?php endif; ?>
                <?php if ($type === 'sort') : ?>
                    <?php
                    $selectedSort = $request['sort'][$itemId] ?? '';
                    $sortLabel = $label !== '' ? $label : (string) __('Sort By', 'keywp-filter');
                    ?>
                    <div class="kpf-row">
                        <label><?php echo esc_html($sortLabel); ?></label>
                        <select name="kpf_sort[<?php echo esc_attr($itemId); ?>]">
                            <option value=""><?php esc_html_e('Default sorting', 'keywp-filter'); ?></option>
                            <option value="latest" <?php selected($selectedSort, 'latest'); ?>><?php esc_html_e('Latest', 'keywp-filter'); ?></option>
                            <option value="price_asc" <?php selected($selectedSort, 'price_asc'); ?>><?php esc_html_e('Price: low to high', 'keywp-filter'); ?></option>
                            <option value="price_desc" <?php selected($selectedSort, 'price_desc'); ?>><?php esc_html_e('Price: high to low', 'keywp-filter'); ?></option>
                            <option value="popularity" <?php selected($selectedSort, 'popularity'); ?>><?php esc_html_e('Popularity', 'keywp-filter'); ?></option>
                            <option value="rating" <?php selected($selectedSort, 'rating'); ?>><?php esc_html_e('Rating', 'keywp-filter'); ?></option>
                            <option value="title_asc" <?php selected($selectedSort, 'title_asc'); ?>><?php esc_html_e('Name: A to Z', 'keywp-filter'); ?></option>
                            <option value="title_desc" <?php selected($selectedSort, 'title_desc'); ?>><?php esc_html_e('Name: Z to A', 'keywp-filter'); ?></option>
                        </select>
                    </div>
                    <?php continue; ?>
                <?php endif; ?>
                <?php if ($type === 'on_sale' || $type === 'in_stock' || $type === 'featured') : ?>
                    <?php
                    $checked = ! empty($request['flag'][$itemId]);
                    $showCount = ! isset($itemSettings['show_count']) || ! empty($itemSettings['show_count']);
                    $countValue = $showCount ? $this->facetedToggleCount($type, $itemId, $countContext) : null;
                    $countText = $countValue !== null ? ' (' . $countValue . ')' : '';
                    $switchLabel = $label !== '' ? $label : ($type === 'on_sale' ? (string) __('Only On Sale', 'keywp-filter') : ($type === 'in_stock' ? (string) __('Only In Stock', 'keywp-filter') : (string) __('Featured', 'keywp-filter')));
                    ?>
                    <div class="kpf-row kpf-row-switch">
                        <label class="kpf-front-switch">
                            <input type="checkbox" name="kpf_flag[<?php echo esc_attr($itemId); ?>]" value="1" <?php checked($checked, true); ?> />
                            <span class="kpf-front-switch-ui" aria-hidden="true"></span>
                            <span class="kpf-front-switch-label"><?php echo esc_html($switchLabel . $countText); ?></span>
                        </label>
                    </div>
                    <?php continue; ?>
                <?php endif; ?>
                <?php if ($type === 'price') : ?>
                    <?php
                    $priceMode = isset($itemSettings['mode']) && in_array((string) $itemSettings['mode'], ['inputs', 'slider'], true) ? (string) $itemSettings['mode'] : 'inputs';
                    $selectedMin = isset($request['price'][$itemId]['min']) && $request['price'][$itemId]['min'] !== null ? (float) $request['price'][$itemId]['min'] : $priceFloor;
                    $selectedMax = isset($request['price'][$itemId]['max']) && $request['price'][$itemId]['max'] !== null ? (float) $request['price'][$itemId]['max'] : $priceCeil;
                    $selectedMin = max($priceFloor, min($selectedMin, $priceCeil));
                    $selectedMax = max($priceFloor, min($selectedMax, $priceCeil));
                    ?>
                    <?php if ($priceMode === 'slider') : ?>
                        <div class="kpf-row kpf-price-slider" data-min="<?php echo esc_attr((string) $priceFloor); ?>" data-max="<?php echo esc_attr((string) $priceCeil); ?>">
                            <label><?php echo esc_html($label !== '' ? $label : __('Price Range', 'keywp-filter')); ?></label>
                            <div class="kpf-slider-controls">
                                <input
                                    type="text"
                                    class="kpf-ion-range"
                                    data-min="<?php echo esc_attr((string) $priceFloor); ?>"
                                    data-max="<?php echo esc_attr((string) $priceCeil); ?>"
                                    data-from="<?php echo esc_attr((string) $selectedMin); ?>"
                                    data-to="<?php echo esc_attr((string) $selectedMax); ?>"
                                    value=""
                                />
                            </div>
                            <div class="kpf-slider-values">
                                <span class="kpf-slider-min-label"><?php echo esc_html((string) $selectedMin); ?></span>
                                <span class="kpf-slider-max-label"><?php echo esc_html((string) $selectedMax); ?></span>
                            </div>
                            <input type="hidden" name="kpf_price[<?php echo esc_attr($itemId); ?>][min]" class="kpf-min-price-hidden" value="<?php echo esc_attr((string) $selectedMin); ?>" />
                            <input type="hidden" name="kpf_price[<?php echo esc_attr($itemId); ?>][max]" class="kpf-max-price-hidden" value="<?php echo esc_attr((string) $selectedMax); ?>" />
                        </div>
                    <?php else : ?>
                        <div class="kpf-row">
                            <label><?php echo esc_html($label !== '' ? $label : __('Price', 'keywp-filter')); ?> - <?php esc_html_e('Min', 'keywp-filter'); ?></label>
                            <input type="number" name="kpf_price[<?php echo esc_attr($itemId); ?>][min]" min="0" value="<?php echo esc_attr(isset($request['price'][$itemId]['min']) && $request['price'][$itemId]['min'] !== null ? (string) $request['price'][$itemId]['min'] : ''); ?>" />
                        </div>
                        <div class="kpf-row">
                            <label><?php echo esc_html($label !== '' ? $label : __('Price', 'keywp-filter')); ?> - <?php esc_html_e('Max', 'keywp-filter'); ?></label>
                            <input type="number" name="kpf_price[<?php echo esc_attr($itemId); ?>][max]" min="0" value="<?php echo esc_attr(isset($request['price'][$itemId]['max']) && $request['price'][$itemId]['max'] !== null ? (string) $request['price'][$itemId]['max'] : ''); ?>" />
                        </div>
                    <?php endif; ?>
                    <?php continue; ?>
                <?php endif; ?>

                <?php
                $taxonomy = isset($itemSettings['taxonomy']) ? sanitize_key((string) $itemSettings['taxonomy']) : '';
                if ($taxonomy === '') {
                    continue;
                }
                $ui = isset($itemSettings['ui']) ? sanitize_key((string) $itemSettings['ui']) : 'dropdown';
                if (! in_array($ui, ['dropdown', 'multi_dropdown', 'list', 'radio', 'swatches'], true)) {
                    $ui = 'dropdown';
                }
                $searchEnabled = ! empty($itemSettings['search']);
                $collapsible = ! array_key_exists('collapsible', $itemSettings) || ! empty($itemSettings['collapsible']);
                $collapsedDefault = ! empty($itemSettings['collapsed_default']);
                $showCount = ! isset($itemSettings['show_count']) || ! empty($itemSettings['show_count']);
                $termSort = isset($itemSettings['term_sort']) && in_array((string) $itemSettings['term_sort'], ['default', 'name_asc', 'name_desc', 'count_desc', 'count_asc'], true) ? (string) $itemSettings['term_sort'] : 'default';
                $hierarchyEnabled = ! empty($itemSettings['hierarchy']);
                $moreLessEnabled = ! empty($itemSettings['more_less']) && in_array($ui, ['list', 'radio', 'swatches'], true);
                $moreLessLimit = isset($itemSettings['more_less_limit']) ? max(1, min(50, absint((int) $itemSettings['more_less_limit']))) : 8;
                $swatchSize = isset($itemSettings['swatch_size']) ? max(14, min(40, absint((int) $itemSettings['swatch_size']))) : 18;
                $swatchRadius = isset($itemSettings['swatch_radius']) ? max(0, min(999, absint((int) $itemSettings['swatch_radius']))) : 999;
                $swatchShape = isset($itemSettings['swatch_shape']) && in_array((string) $itemSettings['swatch_shape'], ['circle', 'rounded', 'square'], true) ? (string) $itemSettings['swatch_shape'] : 'circle';
                $swatchStyle = isset($itemSettings['swatch_style']) && in_array((string) $itemSettings['swatch_style'], ['solid', 'outline'], true) ? (string) $itemSettings['swatch_style'] : 'solid';
                $swatchColor = $this->normalizeCssColor($itemSettings['swatch_color'] ?? null, '#dbe4f3');
                $swatchSelectedColor = $this->normalizeCssColor($itemSettings['swatch_selected_color'] ?? null, '#7c3aed');
                $swatchShowText = ! array_key_exists('swatch_show_text', $itemSettings) || ! empty($itemSettings['swatch_show_text']);
                $excludeTerms = [];
                if (isset($itemSettings['exclude_terms']) && is_array($itemSettings['exclude_terms'])) {
                    foreach ($itemSettings['exclude_terms'] as $termSlug) {
                        $slug = sanitize_title((string) $termSlug);
                        if ($slug !== '') {
                            $excludeTerms[] = $slug;
                        }
                    }
                }
                $excludeTermIds = [];
                if ($excludeTerms !== []) {
                    foreach ($excludeTerms as $excludeSlug) {
                        $excludeTerm = get_term_by('slug', $excludeSlug, $taxonomy);
                        if ($excludeTerm instanceof \WP_Term) {
                            $excludeTermIds[] = (int) $excludeTerm->term_id;
                        }
                    }
                    $excludeTermIds = array_values(array_unique(array_filter($excludeTermIds)));
                }
                $termsArgs = [
                    'taxonomy' => $taxonomy,
                    'hide_empty' => true,
                ];
                if ($excludeTermIds !== []) {
                    $termsArgs['exclude'] = $excludeTermIds;
                }
                if ($termSort === 'name_asc') {
                    $termsArgs['orderby'] = 'name';
                    $termsArgs['order'] = 'ASC';
                } elseif ($termSort === 'name_desc') {
                    $termsArgs['orderby'] = 'name';
                    $termsArgs['order'] = 'DESC';
                } elseif ($termSort === 'count_desc') {
                    $termsArgs['orderby'] = 'count';
                    $termsArgs['order'] = 'DESC';
                } elseif ($termSort === 'count_asc') {
                    $termsArgs['orderby'] = 'count';
                    $termsArgs['order'] = 'ASC';
                }
                $terms = get_terms($termsArgs);
                if (is_wp_error($terms) || ! is_array($terms)) {
                    continue;
                }
                $selectedValues = $request['tax'][$itemId] ?? [];
                $taxonomyObject = get_taxonomy($taxonomy);
                $taxonomyLabel = $label !== '' ? $label : ($taxonomyObject instanceof \WP_Taxonomy ? (string) $taxonomyObject->labels->singular_name : ucfirst((string) $taxonomy));
                $useHierarchy = $hierarchyEnabled && $taxonomyObject instanceof \WP_Taxonomy && $taxonomyObject->hierarchical;
                $orderedTerms = $this->orderedTermsWithDepth($terms, $useHierarchy);
                $hierarchyUi = $useHierarchy && in_array($ui, ['list', 'radio'], true);
                $termIndexById = [];
                $expandedTermIds = [];
                $childCountByParent = [];
                if ($hierarchyUi) {
                    foreach ($orderedTerms as $termRow) {
                        $termObject = $termRow['term'];
                        $termId = (int) $termObject->term_id;
                        $termIndexById[$termId] = $termObject;
                        $parentId = (int) $termObject->parent;
                        if ($parentId > 0) {
                            $childCountByParent[$parentId] = isset($childCountByParent[$parentId]) ? ((int) $childCountByParent[$parentId] + 1) : 1;
                        }
                    }
                    foreach ($selectedValues as $selectedSlug) {
                        foreach ($orderedTerms as $termRow) {
                            $termObject = $termRow['term'];
                            if ((string) $termObject->slug !== (string) $selectedSlug) {
                                continue;
                            }
                            $expandedTermIds[(int) $termObject->term_id] = true;
                            $ancestorId = (int) $termObject->parent;
                            while ($ancestorId > 0 && isset($termIndexById[$ancestorId])) {
                                $expandedTermIds[$ancestorId] = true;
                                $ancestorId = (int) $termIndexById[$ancestorId]->parent;
                            }
                            break;
                        }
                    }
                }
                ?>
                <div class="kpf-row kpf-tax-filter <?php echo $collapsible ? 'kpf-tax-filter--collapsible' : ''; ?> <?php echo ($collapsible && $collapsedDefault) ? 'is-collapsed' : ''; ?>" data-tax-index="<?php echo esc_attr($itemId); ?>">
                    <?php if ($collapsible) : ?>
                        <button type="button" class="kpf-tax-toggle" aria-expanded="<?php echo $collapsedDefault ? 'false' : 'true'; ?>">
                            <span><?php echo esc_html($taxonomyLabel); ?></span>
                            <span class="kpf-tax-toggle-icon" aria-hidden="true">▾</span>
                        </button>
                    <?php else : ?>
                        <label><?php echo esc_html($taxonomyLabel); ?></label>
                    <?php endif; ?>
                    <div class="kpf-tax-content">
                    <?php if ($ui === 'dropdown' || $ui === 'multi_dropdown') : ?>
                        <select
                            name="kpf_tax[<?php echo esc_attr($itemId); ?>]<?php echo $ui === 'multi_dropdown' ? '[]' : ''; ?>"
                            class="kpf-tax-select <?php echo $searchEnabled ? 'kpf-select2' : ''; ?>"
                            <?php echo $searchEnabled ? 'data-enable-search="1"' : ''; ?>
                            data-placeholder="<?php echo esc_attr(sprintf(__('Select %s', 'keywp-filter'), $taxonomyLabel)); ?>"
                            data-allow-clear="<?php echo $ui === 'multi_dropdown' ? '1' : '0'; ?>"
                            <?php echo $ui === 'multi_dropdown' ? 'multiple' : ''; ?>
                        >
                            <?php if ($ui === 'dropdown') : ?>
                                <option value=""><?php esc_html_e('All', 'keywp-filter'); ?></option>
                            <?php endif; ?>
                            <?php foreach ($orderedTerms as $termRow) : ?>
                                <?php
                                $term = $termRow['term'];
                                $depth = (int) $termRow['depth'];
                                $termCount = $showCount ? $this->facetedTaxonomyTermCount($itemId, (string) $term->slug, $countContext) : null;
                                $prefix = $depth > 0 ? str_repeat('— ', $depth) : '';
                                $termLabel = $prefix . (string) $term->name . ($termCount !== null ? ' (' . $termCount . ')' : '');
                                ?>
                                <option value="<?php echo esc_attr((string) $term->slug); ?>" <?php selected(in_array((string) $term->slug, $selectedValues, true), true); ?>>
                                    <?php echo esc_html($termLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else : ?>
                        <?php if ($searchEnabled) : ?>
                            <input type="text" class="kpf-tax-search" placeholder="<?php esc_attr_e('Search terms...', 'keywp-filter'); ?>" />
                        <?php endif; ?>
                        <div class="kpf-tax-list <?php echo $ui === 'radio' ? 'kpf-tax-list--radio' : ''; ?> <?php echo $ui === 'swatches' ? 'kpf-tax-list--swatches' : ''; ?> <?php echo ($ui === 'swatches' && ! $swatchShowText) ? 'kpf-swatches--icon-only' : ''; ?> <?php echo $ui === 'swatches' ? 'kpf-swatches--shape-' . esc_attr($swatchShape) : ''; ?> <?php echo $ui === 'swatches' ? 'kpf-swatches--style-' . esc_attr($swatchStyle) : ''; ?>" data-more-enabled="<?php echo $moreLessEnabled ? '1' : '0'; ?>" data-more-limit="<?php echo esc_attr((string) $moreLessLimit); ?>" data-hierarchy="<?php echo $hierarchyUi ? '1' : '0'; ?>" style="<?php echo $ui === 'swatches' ? esc_attr('--kpf-swatch-size:' . $swatchSize . 'px;--kpf-swatch-radius:' . $swatchRadius . 'px;--kpf-swatch-color:' . $swatchColor . ';--kpf-swatch-selected-color:' . $swatchSelectedColor . ';') : ''; ?>">
                            <?php foreach ($orderedTerms as $idx => $termRow) : ?>
                                <?php
                                $term = $termRow['term'];
                                $depth = (int) $termRow['depth'];
                                $termId = (int) $term->term_id;
                                $parentId = (int) $term->parent;
                                $hasChildren = $hierarchyUi && ! empty($childCountByParent[$termId]);
                                $isExpanded = $hasChildren && ! empty($expandedTermIds[$termId]);
                                $isHierarchyHidden = false;
                                if ($hierarchyUi && $depth > 0) {
                                    $ancestorId = $parentId;
                                    while ($ancestorId > 0 && isset($termIndexById[$ancestorId])) {
                                        if (empty($expandedTermIds[$ancestorId])) {
                                            $isHierarchyHidden = true;
                                            break;
                                        }
                                        $ancestorId = (int) $termIndexById[$ancestorId]->parent;
                                    }
                                }
                                $termCount = $showCount ? $this->facetedTaxonomyTermCount($itemId, (string) $term->slug, $countContext) : null;
                                $termLabel = (string) $term->name . ($termCount !== null ? ' (' . $termCount . ')' : '');
                                $isSelected = in_array((string) $term->slug, $selectedValues, true);
                                $isMoreHidden = $moreLessEnabled && $idx >= $moreLessLimit && ! $isSelected;
                                ?>
                                <label class="kpf-tax-item <?php echo $isMoreHidden ? 'kpf-more-hidden' : ''; ?> <?php echo $isHierarchyHidden ? 'kpf-hierarchy-hidden' : ''; ?> <?php echo $hasChildren ? 'kpf-tax-item--has-children' : ''; ?> <?php echo $ui === 'swatches' ? 'kpf-tax-item--swatch' : ''; ?> <?php echo $isSelected ? 'is-selected' : ''; ?>" data-term-id="<?php echo esc_attr((string) $termId); ?>" data-parent-id="<?php echo esc_attr((string) $parentId); ?>" data-term-label="<?php echo esc_attr(strtolower((string) $term->name)); ?>" data-depth="<?php echo esc_attr((string) $depth); ?>" data-expanded="<?php echo $isExpanded ? '1' : '0'; ?>" <?php echo $ui === 'swatches' ? 'tabindex="0" role="checkbox" aria-checked="' . ($isSelected ? 'true' : 'false') . '" title="' . esc_attr((string) $term->name) . '"' : ''; ?> style="<?php echo esc_attr($depth > 0 && $ui !== 'swatches' ? 'padding-inline-start:' . (12 + ($depth * 16)) . 'px;' : ''); ?>">
                                    <?php if ($hasChildren) : ?>
                                        <button type="button" class="kpf-term-toggle" aria-expanded="<?php echo $isExpanded ? 'true' : 'false'; ?>" aria-label="<?php esc_attr_e('Toggle children', 'keywp-filter'); ?>">
                                            <span aria-hidden="true">▾</span>
                                        </button>
                                    <?php endif; ?>
                                    <input
                                        type="<?php echo $ui === 'radio' ? 'radio' : 'checkbox'; ?>"
                                        name="kpf_tax[<?php echo esc_attr($itemId); ?>]<?php echo $ui === 'radio' ? '' : '[]'; ?>"
                                        value="<?php echo esc_attr((string) $term->slug); ?>"
                                        <?php checked($isSelected, true); ?>
                                    />
                                    <?php if ($ui === 'swatches') : ?>
                                        <span class="kpf-swatch-icon" aria-hidden="true"><?php echo esc_html(strtoupper(substr((string) $term->name, 0, 1))); ?></span>
                                    <?php endif; ?>
                                    <span class="kpf-tax-item-text"><?php echo esc_html($termLabel); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($moreLessEnabled && count($orderedTerms) > $moreLessLimit) : ?>
                            <button type="button" class="kpf-more-toggle" data-expanded="0" data-more-text="<?php echo esc_attr__('Show more', 'keywp-filter'); ?>" data-less-text="<?php echo esc_attr__('Show less', 'keywp-filter'); ?>"><?php esc_html_e('Show more', 'keywp-filter'); ?></button>
                        <?php endif; ?>
                    <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if ($activeFiltersHtml !== '' && $activeFiltersPosition === 'bottom') : ?>
                <?php echo $activeFiltersHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endif; ?>

            <?php if (! $filterOnClick) : ?>
                <button type="submit" class="kpf-btn"><?php echo esc_html($applyButtonText); ?></button>
            <?php endif; ?>
            <?php if ($showResetButton) : ?>
                <a class="kpf-reset" href="<?php echo esc_url($resetUrl); ?>"><?php echo esc_html($resetButtonText); ?></a>
            <?php endif; ?>
            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $orderby = isset($_GET['orderby']) ? sanitize_text_field((string) wp_unslash($_GET['orderby'])) : '';
            if ($orderby !== '') :
            ?>
                <input type="hidden" name="orderby" value="<?php echo esc_attr($orderby); ?>" />
            <?php endif; ?>
        </form>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     * @param array{should_apply?:bool,tax_relation?:string,filter_items?:array<int,array<string,mixed>>} $config
     */
    public function renderActiveFiltersFromRequest(array $request, array $config, string $baseUrl = ''): string
    {
        $items = isset($config['filter_items']) && is_array($config['filter_items']) ? $config['filter_items'] : [];
        $groups = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $itemId = isset($item['id']) ? sanitize_key((string) $item['id']) : '';
            $type = isset($item['type']) ? sanitize_key((string) $item['type']) : '';
            $label = isset($item['label']) ? sanitize_text_field((string) $item['label']) : '';
            $itemSettings = isset($item['settings']) && is_array($item['settings']) ? $item['settings'] : [];
            if ($itemId === '' || ! in_array($type, ['price', 'taxonomy', 'on_sale', 'in_stock', 'featured', 'sort', 'search', 'rating'], true)) {
                continue;
            }

            if ($type === 'price') {
                if (! isset($request['price'][$itemId])) {
                    continue;
                }
                $min = $request['price'][$itemId]['min'] ?? null;
                $max = $request['price'][$itemId]['max'] ?? null;
                if ($min === null && $max === null) {
                    continue;
                }
                $text = $label !== '' ? $label : (string) __('Price', 'keywp-filter');
                $text .= ': ';
                $text .= $min !== null ? (string) $min : '...';
                $text .= ' - ';
                $text .= $max !== null ? (string) $max : '...';
                $newRequest = $request;
                unset($newRequest['price'][$itemId]);
                $groups[$itemId] = [
                    'title' => $label !== '' ? $label : (string) __('Price', 'keywp-filter'),
                    'type' => 'price',
                    'item_id' => $itemId,
                    'clear_url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                    'chips' => [[
                    'text' => $text,
                    'url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                    'type' => 'price',
                    'item_id' => $itemId,
                    'value' => '',
                    ]],
                ];
                continue;
            }

            if ($type === 'taxonomy') {
                $selected = $request['tax'][$itemId] ?? [];
                if ($selected === []) {
                    continue;
                }
                $taxonomy = isset($itemSettings['taxonomy']) ? sanitize_key((string) $itemSettings['taxonomy']) : '';
                if ($taxonomy === '') {
                    continue;
                }
                $taxonomyObject = get_taxonomy($taxonomy);
                $baseLabel = $label !== '' ? $label : ($taxonomyObject instanceof \WP_Taxonomy ? (string) $taxonomyObject->labels->singular_name : ucfirst((string) $taxonomy));
                $clearRequest = $request;
                unset($clearRequest['tax'][$itemId]);
                if (! isset($groups[$itemId])) {
                    $groups[$itemId] = [
                        'title' => $baseLabel,
                        'type' => 'tax',
                        'item_id' => $itemId,
                        'clear_url' => $this->buildUrlForRequest($clearRequest, $baseUrl),
                        'chips' => [],
                    ];
                }
                foreach ($selected as $slug) {
                    $term = get_term_by('slug', $slug, $taxonomy);
                    $termName = $term instanceof \WP_Term ? (string) $term->name : (string) $slug;
                    $newRequest = $request;
                    $remaining = [];
                    foreach ($selected as $currentSlug) {
                        if ($currentSlug !== $slug) {
                            $remaining[] = $currentSlug;
                        }
                    }
                    if ($remaining === []) {
                        unset($newRequest['tax'][$itemId]);
                    } else {
                        $newRequest['tax'][$itemId] = array_values($remaining);
                    }
                    $groups[$itemId]['chips'][] = [
                        'text' => $termName,
                        'url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                        'type' => 'tax',
                        'item_id' => $itemId,
                        'value' => (string) $slug,
                    ];
                }
                continue;
            }

            if ($type === 'on_sale' || $type === 'in_stock' || $type === 'featured') {
                if (empty($request['flag'][$itemId])) {
                    continue;
                }
                $switchLabel = $label !== '' ? $label : ($type === 'on_sale' ? (string) __('Only On Sale', 'keywp-filter') : ($type === 'in_stock' ? (string) __('Only In Stock', 'keywp-filter') : (string) __('Featured', 'keywp-filter')));
                $newRequest = $request;
                unset($newRequest['flag'][$itemId]);
                $groups[$itemId] = [
                    'title' => $switchLabel,
                    'type' => 'flag',
                    'item_id' => $itemId,
                    'clear_url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                    'chips' => [[
                    'text' => $switchLabel,
                    'url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                    'type' => 'flag',
                    'item_id' => $itemId,
                    'value' => '',
                    ]],
                ];
                continue;
            }

            if ($type === 'sort') {
                $choice = $request['sort'][$itemId] ?? '';
                if ($choice === '') {
                    continue;
                }
                $sortLabel = $label !== '' ? $label : (string) __('Sort By', 'keywp-filter');
                $newRequest = $request;
                unset($newRequest['sort'][$itemId]);
                $groups[$itemId] = [
                    'title' => $sortLabel,
                    'type' => 'sort',
                    'item_id' => $itemId,
                    'clear_url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                    'chips' => [[
                        'text' => $this->sortChoiceLabel($choice),
                        'url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                        'type' => 'sort',
                        'item_id' => $itemId,
                        'value' => '',
                    ]],
                ];
            }
            if ($type === 'rating') {
                $ratingValue = isset($request['rating'][$itemId]) ? absint($request['rating'][$itemId]) : 0;
                if ($ratingValue < 1 || $ratingValue > 5) {
                    continue;
                }
                $ratingLabel = $label !== '' ? $label : (string) __('Rating', 'keywp-filter');
                $newRequest = $request;
                unset($newRequest['rating'][$itemId]);
                $groups[$itemId] = [
                    'title' => $ratingLabel,
                    'type' => 'rating',
                    'item_id' => $itemId,
                    'clear_url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                    'chips' => [[
                        'text' => sprintf(__('%d stars & up', 'keywp-filter'), $ratingValue),
                        'url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                        'type' => 'rating',
                        'item_id' => $itemId,
                        'value' => '',
                    ]],
                ];
            }
            if ($type === 'search') {
                $term = isset($request['search'][$itemId]) ? sanitize_text_field((string) $request['search'][$itemId]) : '';
                $term = trim($term);
                if ($term === '') {
                    continue;
                }
                $searchLabel = $label !== '' ? $label : (string) __('Search', 'keywp-filter');
                $newRequest = $request;
                unset($newRequest['search'][$itemId]);
                $groups[$itemId] = [
                    'title' => $searchLabel,
                    'type' => 'search',
                    'item_id' => $itemId,
                    'clear_url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                    'chips' => [[
                        'text' => $term,
                        'url' => $this->buildUrlForRequest($newRequest, $baseUrl),
                        'type' => 'search',
                        'item_id' => $itemId,
                        'value' => '',
                    ]],
                ];
            }
        }

        if ($groups === []) {
            return '';
        }

        $clearUrl = $this->buildUrlForRequest([
            'price' => [],
            'tax' => [],
            'flag' => [],
            'sort' => [],
            'search' => [],
            'rating' => [],
        ], $baseUrl);

        ob_start();
        ?>
        <div class="kpf-active-filters" aria-live="polite">
            <span class="kpf-active-filters-title"><?php esc_html_e('Active filters:', 'keywp-filter'); ?></span>
            <?php foreach ($groups as $group) : ?>
                <?php if (! isset($group['chips']) || ! is_array($group['chips']) || $group['chips'] === []) { continue; } ?>
                <div class="kpf-active-group">
                    <span class="kpf-active-group-title"><?php echo esc_html((string) ($group['title'] ?? '')); ?></span>
                    <div class="kpf-active-filters-list">
                        <?php foreach ($group['chips'] as $chip) : ?>
                            <a
                                href="<?php echo esc_url((string) ($chip['url'] ?? '')); ?>"
                                class="kpf-chip kpf-chip-remove"
                                data-kpf-remove-type="<?php echo esc_attr((string) ($chip['type'] ?? '')); ?>"
                                data-kpf-item-id="<?php echo esc_attr((string) ($chip['item_id'] ?? '')); ?>"
                                data-kpf-value="<?php echo esc_attr((string) ($chip['value'] ?? '')); ?>"
                            >
                                <?php echo esc_html((string) ($chip['text'] ?? '')); ?> <span aria-hidden="true">×</span>
                            </a>
                        <?php endforeach; ?>
                        <a
                            href="<?php echo esc_url((string) ($group['clear_url'] ?? '')); ?>"
                            class="kpf-chip kpf-chip-clear kpf-chip-clear-group"
                            data-kpf-remove-type="group"
                            data-kpf-item-id="<?php echo esc_attr((string) ($group['item_id'] ?? '')); ?>"
                            data-kpf-group-type="<?php echo esc_attr((string) ($group['type'] ?? '')); ?>"
                        >
                            <?php esc_html_e('Clear', 'keywp-filter'); ?>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="kpf-active-filters-list">
                <a href="<?php echo esc_url($clearUrl); ?>" class="kpf-chip kpf-chip-clear" data-kpf-remove-type="all"><?php esc_html_e('Clear all', 'keywp-filter'); ?></a>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * @return array{0:float,1:float}
     */
    private function priceRangeBounds(): array
    {
        global $wpdb;

        $sql = "
            SELECT MIN(CAST(pm.meta_value AS DECIMAL(20,4))) AS min_price, MAX(CAST(pm.meta_value AS DECIMAL(20,4))) AS max_price
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key = '_price'
              AND p.post_type IN ('product', 'product_variation')
              AND p.post_status = 'publish'
        ";
        $row = $wpdb->get_row($sql, ARRAY_A);
        if (! is_array($row)) {
            return [0.0, 5000.0];
        }

        $min = isset($row['min_price']) && $row['min_price'] !== null ? (float) $row['min_price'] : 0.0;
        $max = isset($row['max_price']) && $row['max_price'] !== null ? (float) $row['max_price'] : 5000.0;
        if ($max <= $min) {
            $max = $min + 100;
        }

        return [max(0.0, floor($min)), ceil($max)];
    }

    /**
     * @param mixed $value
     */
    private function normalizeCssColor($value, string $fallback): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return $fallback;
        }
        $hex = sanitize_hex_color($raw);
        if (is_string($hex) && $hex !== '') {
            return $hex;
        }
        if (preg_match('/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})(?:\s*,\s*((?:0|1)(?:\.\d+)?|0?\.\d+))?\s*\)$/i', $raw) === 1) {
            return $raw;
        }

        return $fallback;
    }

    /**
     * @param array{request:array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>},config:array{should_apply?:bool,tax_relation?:string,filter_items?:array<int,array<string,mixed>>}} $context
     */
    private function facetedTaxonomyTermCount(string $itemId, string $termSlug, array $context): int
    {
        $request = $context['request'];
        unset($request['tax'][$itemId]);
        $request['tax'][$itemId] = [$termSlug];

        return $this->countFromRequest($request, $context['config']);
    }

    /**
     * @param array{request:array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>},config:array{should_apply?:bool,tax_relation?:string,filter_items?:array<int,array<string,mixed>>}} $context
     */
    private function facetedToggleCount(string $type, string $itemId, array $context): int
    {
        $request = $context['request'];
        unset($request['flag'][$itemId]);
        $request['flag'][$itemId] = true;

        return $this->countFromRequest($request, $context['config']);
    }

    /**
     * @param array{request:array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>},config:array{should_apply?:bool,tax_relation?:string,filter_items?:array<int,array<string,mixed>>}} $context
     */
    private function facetedRatingCount(string $itemId, int $rating, array $context): int
    {
        $request = $context['request'];
        unset($request['rating'][$itemId]);
        $request['rating'][$itemId] = max(1, min(5, $rating));

        return $this->countFromRequest($request, $context['config']);
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     * @param array{should_apply?:bool,tax_relation?:string,filter_items?:array<int,array<string,mixed>>} $config
     */
    private function countFromRequest(array $request, array $config): int
    {
        static $cache = [];

        $args = $this->queryService->buildQueryArgsFromRequest($request, $config);
        $baseContext = $this->archiveContextQueryArgs();
        $cacheKey = md5(wp_json_encode([$args, $baseContext]));
        if (isset($cache[$cacheKey])) {
            return (int) $cache[$cacheKey];
        }

        $queryArgs = [
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'no_found_rows' => false,
            'fields' => 'ids',
            'meta_query' => $args['meta_query'] ?? [],
            'tax_query' => $args['tax_query'] ?? [],
        ];
        if (isset($baseContext['tax_query']) && is_array($baseContext['tax_query']) && $baseContext['tax_query'] !== []) {
            if (isset($queryArgs['tax_query']) && is_array($queryArgs['tax_query']) && $queryArgs['tax_query'] !== []) {
                $queryArgs['tax_query'] = $this->mergeTaxQueries($queryArgs['tax_query'], $baseContext['tax_query']);
            } else {
                $queryArgs['tax_query'] = $baseContext['tax_query'];
            }
        }
        if (isset($baseContext['s']) && is_string($baseContext['s']) && $baseContext['s'] !== '') {
            $queryArgs['s'] = $baseContext['s'];
        }

        if (isset($args['post__in']) && is_array($args['post__in'])) {
            $queryArgs['post__in'] = $args['post__in'];
        }

        $query = new \WP_Query($queryArgs);
        $cache[$cacheKey] = (int) $query->found_posts;

        return (int) $cache[$cacheKey];
    }

    /**
     * @return array{tax_query?:array<int,mixed>,s?:string}
     */
    private function archiveContextQueryArgs(): array
    {
        if (is_product_category()) {
            $term = get_queried_object();
            if ($term instanceof \WP_Term) {
                return [
                    'tax_query' => [[
                        'taxonomy' => 'product_cat',
                        'field' => 'term_id',
                        'terms' => [(int) $term->term_id],
                        'operator' => 'IN',
                    ]],
                ];
            }
        }
        if (is_product_tag()) {
            $term = get_queried_object();
            if ($term instanceof \WP_Term) {
                return [
                    'tax_query' => [[
                        'taxonomy' => 'product_tag',
                        'field' => 'term_id',
                        'terms' => [(int) $term->term_id],
                        'operator' => 'IN',
                    ]],
                ];
            }
        }
        if (is_search()) {
            $search = get_search_query();
            if ($search !== '') {
                return ['s' => $search];
            }
        }

        return [];
    }

    /**
     * @param array<int,mixed> $first
     * @param array<int,mixed> $second
     * @return array<int,mixed>
     */
    private function mergeTaxQueries(array $first, array $second): array
    {
        $clauses = [];
        foreach ($first as $clause) {
            if (is_array($clause) && ! isset($clause['relation'])) {
                $clauses[] = $clause;
            }
        }
        foreach ($second as $clause) {
            if (is_array($clause) && ! isset($clause['relation'])) {
                $clauses[] = $clause;
            }
        }

        if ($clauses === []) {
            return [];
        }

        array_unshift($clauses, ['relation' => 'AND']);

        return $clauses;
    }

    /**
     * @param array<int,\WP_Term> $terms
     * @return array<int,array{term:\WP_Term,depth:int}>
     */
    private function orderedTermsWithDepth(array $terms, bool $hierarchical): array
    {
        $ordered = [];
        if (! $hierarchical) {
            foreach ($terms as $term) {
                $ordered[] = [
                    'term' => $term,
                    'depth' => 0,
                ];
            }

            return $ordered;
        }

        $children = [];
        foreach ($terms as $term) {
            $parent = (int) $term->parent;
            if (! isset($children[$parent])) {
                $children[$parent] = [];
            }
            $children[$parent][] = $term;
        }

        $appendChildren = function (int $parentId, int $depth) use (&$appendChildren, &$ordered, $children): void {
            if (! isset($children[$parentId]) || ! is_array($children[$parentId])) {
                return;
            }
            foreach ($children[$parentId] as $childTerm) {
                $ordered[] = [
                    'term' => $childTerm,
                    'depth' => $depth,
                ];
                $appendChildren((int) $childTerm->term_id, $depth + 1);
            }
        };

        $appendChildren(0, 0);
        if ($ordered === []) {
            foreach ($terms as $term) {
                $ordered[] = [
                    'term' => $term,
                    'depth' => 0,
                ];
            }
        }

        return $ordered;
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     */
    private function buildUrlForRequest(array $request, string $baseUrl = ''): string
    {
        $state = [
            'kpf_price' => $request['price'],
            'kpf_tax' => $request['tax'],
            'kpf_flag' => $request['flag'],
            'kpf_sort' => $request['sort'],
            'kpf_search' => $request['search'],
            'kpf_rating' => $request['rating'],
        ];
        $args = (new UrlStateService())->toQueryArgs($state);
        $cleanBase = (new UrlStateService())->resetUrl($baseUrl);

        return (string) add_query_arg($args, $cleanBase);
    }

    private function sortChoiceLabel(string $choice): string
    {
        switch (sanitize_key($choice)) {
            case 'latest':
                return (string) __('Latest', 'keywp-filter');
            case 'price_asc':
                return (string) __('Price: low to high', 'keywp-filter');
            case 'price_desc':
                return (string) __('Price: high to low', 'keywp-filter');
            case 'popularity':
                return (string) __('Popularity', 'keywp-filter');
            case 'rating':
                return (string) __('Rating', 'keywp-filter');
            case 'title_asc':
                return (string) __('Name: A to Z', 'keywp-filter');
            case 'title_desc':
                return (string) __('Name: Z to A', 'keywp-filter');
            default:
                return $choice;
        }
    }
}
