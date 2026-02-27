<?php

declare(strict_types=1);

namespace KeyWP\Filter\Infrastructure;

final class FilterSetStore
{
    public const TABLE_SUFFIX = 'keywp_filter_sets';

    /**
     * @return array{id:int,name:string,context_type:string,context_value:string,tax_relation:string,filter_items:array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>,is_active:bool}|null
     */
    public function getPrimarySet(): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            "SELECT * FROM {$this->tableName()} WHERE is_active = 1 ORDER BY id ASC LIMIT 1",
            ARRAY_A
        );
        if (! is_array($row)) {
            return null;
        }

        return $this->mapRow($row);
    }

    /**
     * @return array<int,array{id:int,name:string,context_type:string,context_value:string,tax_relation:string,filter_items:array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>,is_active:bool}>
     */
    public function getAllSets(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT * FROM {$this->tableName()} ORDER BY id ASC",
            ARRAY_A
        );

        if (! is_array($rows)) {
            return [];
        }

        return array_map(fn(array $row): array => $this->mapRow($row), $rows);
    }

    /**
     * @param array{name?:string,context_type?:string,context_value?:string,tax_relation?:string,filter_items?:array<int,array{id?:string,type?:string,label?:string,settings?:array<string,mixed>}>,is_active?:bool} $set
     */
    public function savePrimarySet(array $set): void
    {
        global $wpdb;

        $normalized = $this->normalizeSet($set);
        $existing = $this->getPrimarySet();
        $now = current_time('mysql');

        $payload = [
            'name' => $normalized['name'],
            'context_type' => $normalized['context_type'],
            'context_value' => $normalized['context_value'],
            'enable_price' => $this->hasPriceFilter($normalized['filter_items']) ? 1 : 0,
            'price_mode' => $this->firstPriceMode($normalized['filter_items']),
            'tax_relation' => $normalized['tax_relation'],
            'filters_json' => wp_json_encode($normalized['filter_items']),
            'is_active' => $normalized['is_active'] ? 1 : 0,
            'updated_at' => $now,
        ];

        if ($existing === null) {
            $payload['created_at'] = $now;
            $wpdb->insert($this->tableName(), $payload);
            return;
        }

        $wpdb->update(
            $this->tableName(),
            $payload,
            ['id' => (int) $existing['id']]
        );
    }

    public function ensureDefaultSetExists(): void
    {
        if ($this->getPrimarySet() !== null) {
            return;
        }

        $this->savePrimarySet([
            'name' => (string) __('Default Filter Set', 'keywp-filter'),
            'context_type' => 'all',
            'context_value' => '',
            'tax_relation' => 'AND',
            'filter_items' => [
                [
                    'id' => 'price_1',
                    'type' => 'price',
                    'label' => (string) __('Price Range', 'keywp-filter'),
                    'settings' => ['mode' => 'inputs'],
                ],
                [
                    'id' => 'tax_1',
                    'type' => 'taxonomy',
                    'label' => (string) __('Categories', 'keywp-filter'),
                    'settings' => [
                        'taxonomy' => 'product_cat',
                        'ui' => 'dropdown',
                        'search' => true,
                        'exclude_terms' => [],
                    ],
                ],
            ],
            'is_active' => true,
        ]);
    }

    /**
     * @param array{type:string,value:string} $context
     * @return array{should_apply:bool,tax_relation:string,filter_items:array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>}
     */
    public function getActiveConfigForContext(array $context): array
    {
        foreach ($this->getAllSets() as $set) {
            if (! $set['is_active']) {
                continue;
            }
            if (! $this->matchesContext($set, $context)) {
                continue;
            }

            return [
                'should_apply' => true,
                'tax_relation' => $set['tax_relation'],
                'filter_items' => $set['filter_items'],
            ];
        }

        return [
            'should_apply' => false,
            'tax_relation' => 'AND',
            'filter_items' => [],
        ];
    }

    public function tableName(): string
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:int,name:string,context_type:string,context_value:string,tax_relation:string,filter_items:array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>,is_active:bool}
     */
    private function mapRow(array $row): array
    {
        $rawFilters = json_decode((string) ($row['filters_json'] ?? '[]'), true);
        $filterItems = [];
        if (is_array($rawFilters)) {
            foreach ($rawFilters as $rawFilter) {
                if (! is_array($rawFilter)) {
                    continue;
                }
                $type = isset($rawFilter['type']) ? sanitize_key((string) $rawFilter['type']) : '';
                if ($type === '') {
                    // Backward compatibility: old saved structure was taxonomy-only entries.
                    if (isset($rawFilter['taxonomy'])) {
                        $type = 'taxonomy';
                    } else {
                        continue;
                    }
                }

                if (! in_array($type, ['price', 'taxonomy', 'on_sale', 'in_stock', 'featured', 'sort', 'search', 'rating'], true)) {
                    continue;
                }

                $id = isset($rawFilter['id']) ? sanitize_key((string) $rawFilter['id']) : '';
                if ($id === '') {
                    $id = $type . '_' . (count($filterItems) + 1);
                }

                $label = isset($rawFilter['label']) ? sanitize_text_field((string) $rawFilter['label']) : $this->defaultLabelForType($type);
                $settings = isset($rawFilter['settings']) && is_array($rawFilter['settings']) ? $rawFilter['settings'] : $rawFilter;
                $normalizedSettings = $this->normalizeFilterSettings($type, $settings);

                $filterItems[] = [
                    'id' => $id,
                    'type' => $type,
                    'label' => $label,
                    'settings' => $normalizedSettings,
                ];
            }
        }

        $taxRelation = strtoupper((string) ($row['tax_relation'] ?? 'AND'));
        $taxRelation = in_array($taxRelation, ['AND', 'OR'], true) ? $taxRelation : 'AND';

        return [
            'id' => (int) ($row['id'] ?? 0),
            'name' => isset($row['name']) ? (string) $row['name'] : (string) __('Default Filter Set', 'keywp-filter'),
            'context_type' => isset($row['context_type']) ? (string) $row['context_type'] : 'all',
            'context_value' => isset($row['context_value']) ? (string) $row['context_value'] : '',
            'tax_relation' => $taxRelation,
            'filter_items' => $filterItems,
            'is_active' => (int) ($row['is_active'] ?? 1) === 1,
        ];
    }

    /**
     * @param array{id:int,name:string,context_type:string,context_value:string,tax_relation:string,filter_items:array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>,is_active:bool} $set
     * @param array{type:string,value:string} $context
     */
    private function matchesContext(array $set, array $context): bool
    {
        if ($set['context_type'] === 'all') {
            return true;
        }
        if ($set['context_type'] !== $context['type']) {
            return false;
        }
        if ($set['context_value'] === '' || $set['context_value'] === 'all') {
            return true;
        }

        return $set['context_value'] === $context['value'];
    }

    /**
     * @param array{name?:string,context_type?:string,context_value?:string,tax_relation?:string,filter_items?:array<int,array{id?:string,type?:string,label?:string,settings?:array<string,mixed>}>,is_active?:bool} $set
     * @return array{name:string,context_type:string,context_value:string,tax_relation:string,filter_items:array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>,is_active:bool}
     */
    private function normalizeSet(array $set): array
    {
        $taxRelation = isset($set['tax_relation']) ? strtoupper((string) $set['tax_relation']) : 'AND';
        $taxRelation = in_array($taxRelation, ['AND', 'OR'], true) ? $taxRelation : 'AND';

        $filterItems = [];
        if (isset($set['filter_items']) && is_array($set['filter_items'])) {
            foreach ($set['filter_items'] as $rawFilter) {
                if (! is_array($rawFilter)) {
                    continue;
                }
                $type = isset($rawFilter['type']) ? sanitize_key((string) $rawFilter['type']) : '';
                if (! in_array($type, ['price', 'taxonomy', 'on_sale', 'in_stock', 'featured', 'sort', 'search', 'rating'], true)) {
                    continue;
                }
                $id = isset($rawFilter['id']) ? sanitize_key((string) $rawFilter['id']) : '';
                if ($id === '') {
                    $id = $type . '_' . (count($filterItems) + 1);
                }
                $label = isset($rawFilter['label']) ? sanitize_text_field((string) $rawFilter['label']) : $this->defaultLabelForType($type);
                $settings = isset($rawFilter['settings']) && is_array($rawFilter['settings']) ? $rawFilter['settings'] : [];
                $filterItems[] = [
                    'id' => $id,
                    'type' => $type,
                    'label' => $label,
                    'settings' => $this->normalizeFilterSettings($type, $settings),
                ];
            }
        }

        return [
            'name' => isset($set['name']) ? sanitize_text_field((string) $set['name']) : (string) __('Default Filter Set', 'keywp-filter'),
            'context_type' => isset($set['context_type']) ? sanitize_key((string) $set['context_type']) : 'all',
            'context_value' => isset($set['context_value']) ? sanitize_title((string) $set['context_value']) : '',
            'tax_relation' => $taxRelation,
            'filter_items' => $filterItems,
            'is_active' => ! array_key_exists('is_active', $set) || ! empty($set['is_active']),
        ];
    }

    /**
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    private function normalizeFilterSettings(string $type, array $settings): array
    {
        if ($type === 'price') {
            $mode = isset($settings['mode']) ? sanitize_key((string) $settings['mode']) : 'inputs';
            if (! in_array($mode, ['inputs', 'slider'], true)) {
                $mode = 'inputs';
            }
            return ['mode' => $mode];
        }
        if ($type === 'on_sale' || $type === 'in_stock' || $type === 'featured') {
            return [
                'show_count' => ! array_key_exists('show_count', $settings) || ! empty($settings['show_count']),
            ];
        }
        if ($type === 'sort') {
            return [];
        }
        if ($type === 'rating') {
            return [
                'show_count' => ! array_key_exists('show_count', $settings) || ! empty($settings['show_count']),
            ];
        }
        if ($type === 'search') {
            $mode = isset($settings['mode']) ? sanitize_key((string) $settings['mode']) : 'both';
            if (! in_array($mode, ['text', 'sku', 'both'], true)) {
                $mode = 'both';
            }

            return ['mode' => $mode];
        }

        $taxonomy = isset($settings['taxonomy']) ? sanitize_key((string) $settings['taxonomy']) : 'product_cat';
        if ($taxonomy === '') {
            $taxonomy = 'product_cat';
        }
        $ui = isset($settings['ui']) ? sanitize_key((string) $settings['ui']) : 'dropdown';
        if (! in_array($ui, ['dropdown', 'multi_dropdown', 'list', 'radio', 'swatches'], true)) {
            $ui = 'dropdown';
        }
        $termSort = isset($settings['term_sort']) ? sanitize_key((string) $settings['term_sort']) : 'default';
        if (! in_array($termSort, ['default', 'name_asc', 'name_desc', 'count_desc', 'count_asc'], true)) {
            $termSort = 'default';
        }
        $excludeTerms = [];
        if (isset($settings['exclude_terms']) && is_array($settings['exclude_terms'])) {
            foreach ($settings['exclude_terms'] as $slug) {
                $safe = sanitize_title((string) $slug);
                if ($safe !== '') {
                    $excludeTerms[] = $safe;
                }
            }
        }

        return [
            'taxonomy' => $taxonomy,
            'ui' => $ui,
            'search' => ! empty($settings['search']),
            'collapsible' => ! array_key_exists('collapsible', $settings) || ! empty($settings['collapsible']),
            'collapsed_default' => ! empty($settings['collapsed_default']),
            'term_sort' => $termSort,
            'hierarchy' => ! empty($settings['hierarchy']),
            'more_less' => ! empty($settings['more_less']),
            'more_less_limit' => isset($settings['more_less_limit']) ? max(1, min(50, absint($settings['more_less_limit']))) : 8,
            'show_count' => ! array_key_exists('show_count', $settings) || ! empty($settings['show_count']),
            'swatch_size' => isset($settings['swatch_size']) ? max(14, min(40, absint($settings['swatch_size']))) : 18,
            'swatch_radius' => isset($settings['swatch_radius']) ? max(0, min(999, absint($settings['swatch_radius']))) : 999,
            'swatch_shape' => isset($settings['swatch_shape']) && in_array((string) $settings['swatch_shape'], ['circle', 'rounded', 'square'], true) ? (string) $settings['swatch_shape'] : 'circle',
            'swatch_style' => isset($settings['swatch_style']) && in_array((string) $settings['swatch_style'], ['solid', 'outline'], true) ? (string) $settings['swatch_style'] : 'solid',
            'swatch_color' => isset($settings['swatch_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $settings['swatch_color']) ? (string) $settings['swatch_color'] : '#dbe4f3',
            'swatch_selected_color' => isset($settings['swatch_selected_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $settings['swatch_selected_color']) ? (string) $settings['swatch_selected_color'] : '#7c3aed',
            'swatch_show_text' => ! array_key_exists('swatch_show_text', $settings) || ! empty($settings['swatch_show_text']),
            'exclude_terms' => array_values(array_unique($excludeTerms)),
        ];
    }

    private function defaultLabelForType(string $type): string
    {
        if ($type === 'price') {
            return (string) __('Price Range', 'keywp-filter');
        }
        if ($type === 'on_sale') {
            return (string) __('Only On Sale', 'keywp-filter');
        }
        if ($type === 'in_stock') {
            return (string) __('Only In Stock', 'keywp-filter');
        }
        if ($type === 'featured') {
            return (string) __('Featured', 'keywp-filter');
        }
        if ($type === 'sort') {
            return (string) __('Sort By', 'keywp-filter');
        }
        if ($type === 'rating') {
            return (string) __('Rating', 'keywp-filter');
        }
        if ($type === 'search') {
            return (string) __('Search', 'keywp-filter');
        }

        return 'Taxonomy';
    }

    /**
     * @param array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}> $items
     */
    private function hasPriceFilter(array $items): bool
    {
        foreach ($items as $item) {
            if (($item['type'] ?? '') === 'price') {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}> $items
     */
    private function firstPriceMode(array $items): string
    {
        foreach ($items as $item) {
            if (($item['type'] ?? '') !== 'price') {
                continue;
            }
            $mode = isset($item['settings']['mode']) ? (string) $item['settings']['mode'] : 'inputs';
            return in_array($mode, ['inputs', 'slider'], true) ? $mode : 'inputs';
        }

        return 'inputs';
    }
}
