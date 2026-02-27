<?php

declare(strict_types=1);

namespace KeyWP\Filter\Core;

use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class QueryService implements Registrable
{
    private ActiveFilterSetResolver $resolver;

    public function __construct(?ActiveFilterSetResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new ActiveFilterSetResolver();
    }

    public function register(): void
    {
        add_action('pre_get_posts', [$this, 'applyFilters']);
    }

    public function applyFilters(\WP_Query $query): void
    {
        if (is_admin() || ! $query->is_main_query()) {
            return;
        }

        if (! (is_shop() || is_product_category() || is_product_tag() || is_search())) {
            return;
        }

        $config = $this->resolver->getActiveSetConfig();
        if (! $config['should_apply']) {
            return;
        }

        $args = $this->buildQueryArgsFromRequest($this->requestFromGlobals(), $config);
        $query->set('update_post_meta_cache', true);
        $query->set('update_post_term_cache', true);
        if (! empty($args['meta_query'])) {
            $currentMeta = $query->get('meta_query');
            $query->set('meta_query', $this->mergeLogicalClauses(is_array($currentMeta) ? $currentMeta : [], $args['meta_query']));
        }
        if (! empty($args['tax_query'])) {
            $currentTax = $query->get('tax_query');
            $query->set('tax_query', $this->mergeLogicalClauses(is_array($currentTax) ? $currentTax : [], $args['tax_query']));
        }
        if (isset($args['post__in']) && is_array($args['post__in'])) {
            $currentPostIn = $query->get('post__in');
            if (is_array($currentPostIn) && $currentPostIn !== []) {
                $query->set('post__in', array_values(array_intersect(array_map('intval', $currentPostIn), $args['post__in'])));
            } else {
                $query->set('post__in', $args['post__in']);
            }
        }
        if (! empty($args['orderby'])) {
            $query->set('orderby', $args['orderby']);
        }
        if (! empty($args['order'])) {
            $query->set('order', $args['order']);
        }
        if (! empty($args['meta_key'])) {
            $query->set('meta_key', $args['meta_key']);
        }
    }

    /**
     * @return array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>}
     */
    public function requestFromGlobals(): array
    {
        return $this->requestFromArray($_GET);
    }

    /**
     * @return array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>}
     */
    public function requestFromPost(): array
    {
        return $this->requestFromArray($_POST);
    }

    /**
     * @param array<string,mixed> $source
     * @return array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>}
     */
    private function requestFromArray(array $source): array
    {
        $price = [];
        if (isset($source['kpf_price']) && is_array($source['kpf_price'])) {
            foreach (wp_unslash($source['kpf_price']) as $itemId => $range) {
                $safeId = sanitize_key((string) $itemId);
                if ($safeId === '' || ! is_array($range)) {
                    continue;
                }
                $min = $this->parseNullableNumber($range['min'] ?? null);
                $max = $this->parseNullableNumber($range['max'] ?? null);
                if ($min === null && $max === null) {
                    continue;
                }
                $price[$safeId] = [
                    'min' => $min,
                    'max' => $max,
                ];
            }
        }

        $tax = [];
        if (isset($source['kpf_tax']) && is_array($source['kpf_tax'])) {
            foreach (wp_unslash($source['kpf_tax']) as $itemId => $values) {
                $safeId = sanitize_key((string) $itemId);
                if ($safeId === '') {
                    continue;
                }
                $items = is_array($values) ? $values : [$values];
                $slugs = [];
                foreach ($items as $value) {
                    $slug = sanitize_title((string) $value);
                    if ($slug !== '') {
                        $slugs[] = $slug;
                    }
                }
                if ($slugs !== []) {
                    $tax[$safeId] = array_values(array_unique($slugs));
                }
            }
        }

        $flag = [];
        if (isset($source['kpf_flag']) && is_array($source['kpf_flag'])) {
            foreach (wp_unslash($source['kpf_flag']) as $itemId => $value) {
                $safeId = sanitize_key((string) $itemId);
                if ($safeId === '') {
                    continue;
                }
                $flag[$safeId] = ! empty($value);
            }
        }

        $sort = [];
        if (isset($source['kpf_sort']) && is_array($source['kpf_sort'])) {
            foreach (wp_unslash($source['kpf_sort']) as $itemId => $value) {
                $safeId = sanitize_key((string) $itemId);
                if ($safeId === '') {
                    continue;
                }
                $sortValue = sanitize_key((string) $value);
                if ($sortValue === '') {
                    continue;
                }
                $sort[$safeId] = $sortValue;
            }
        }

        $search = [];
        if (isset($source['kpf_search']) && is_array($source['kpf_search'])) {
            foreach (wp_unslash($source['kpf_search']) as $itemId => $value) {
                $safeId = sanitize_key((string) $itemId);
                if ($safeId === '') {
                    continue;
                }
                $term = sanitize_text_field((string) $value);
                if (trim($term) === '') {
                    continue;
                }
                $search[$safeId] = trim($term);
            }
        }

        $rating = [];
        if (isset($source['kpf_rating']) && is_array($source['kpf_rating'])) {
            foreach (wp_unslash($source['kpf_rating']) as $itemId => $value) {
                $safeId = sanitize_key((string) $itemId);
                if ($safeId === '') {
                    continue;
                }
                $number = absint($value);
                if ($number < 1 || $number > 5) {
                    continue;
                }
                $rating[$safeId] = $number;
            }
        }

        return [
            'price' => $price,
            'tax' => $tax,
            'flag' => $flag,
            'sort' => $sort,
            'search' => $search,
            'rating' => $rating,
        ];
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     * @param array{tax_relation?:string,filter_items?:array<int,array{id:string,type:string,label:string,settings:array<string,mixed>}>} $config
     * @return array{meta_query:array<int,mixed>,tax_query:array<int,mixed>,post__in:array<int,int>|null,orderby:string|null,order:string|null,meta_key:string|null}
     */
    public function buildQueryArgsFromRequest(array $request, array $config = []): array
    {
        $request += [
            'price' => [],
            'tax' => [],
            'flag' => [],
            'sort' => [],
            'search' => [],
            'rating' => [],
        ];

        $metaQuery = [];
        $taxQuery = [];
        $postIn = null;
        $onlyOnSale = false;
        $onlyInStock = false;
        $sortChoice = '';
        $searchTextTerms = [];
        $searchSkuTerms = [];

        $relation = isset($config['tax_relation']) ? strtoupper((string) $config['tax_relation']) : 'AND';
        $relation = in_array($relation, ['AND', 'OR'], true) ? $relation : 'AND';
        $items = isset($config['filter_items']) && is_array($config['filter_items']) ? $config['filter_items'] : [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $itemId = isset($item['id']) ? sanitize_key((string) $item['id']) : '';
            $type = isset($item['type']) ? sanitize_key((string) $item['type']) : '';
            $settings = isset($item['settings']) && is_array($item['settings']) ? $item['settings'] : [];
            if ($itemId === '' || ! in_array($type, ['price', 'taxonomy', 'on_sale', 'in_stock', 'featured', 'sort', 'search', 'rating'], true)) {
                continue;
            }

            if ($type === 'price') {
                $range = $request['price'][$itemId] ?? ['min' => null, 'max' => null];
                $min = $range['min'] ?? null;
                $max = $range['max'] ?? null;
                if ($min !== null && (float) $min >= 0) {
                    $metaQuery[] = [
                        'key' => '_price',
                        'value' => (float) $min,
                        'compare' => '>=',
                        'type' => 'NUMERIC',
                    ];
                }
                if ($max !== null && (float) $max > 0) {
                    $metaQuery[] = [
                        'key' => '_price',
                        'value' => (float) $max,
                        'compare' => '<=',
                        'type' => 'NUMERIC',
                    ];
                }
                continue;
            }
            if ($type === 'on_sale') {
                if (! empty($request['flag'][$itemId])) {
                    $onlyOnSale = true;
                }
                continue;
            }
            if ($type === 'in_stock') {
                if (! empty($request['flag'][$itemId])) {
                    $onlyInStock = true;
                }
                continue;
            }
            if ($type === 'featured') {
                if (! empty($request['flag'][$itemId])) {
                    if (function_exists('wc_get_featured_product_ids')) {
                        $featuredIds = array_values(array_unique(array_map('intval', wc_get_featured_product_ids())));
                        $postIn = $this->intersectPostIn($postIn, $featuredIds !== [] ? $featuredIds : [0]);
                    } else {
                        $taxQuery[] = [
                            'taxonomy' => 'product_visibility',
                            'field' => 'name',
                            'terms' => ['featured'],
                            'operator' => 'IN',
                        ];
                    }
                }
                continue;
            }
            if ($type === 'sort') {
                $choice = $request['sort'][$itemId] ?? '';
                if ($choice !== '') {
                    $sortChoice = sanitize_key((string) $choice);
                }
                continue;
            }
            if ($type === 'rating') {
                $ratingValue = isset($request['rating'][$itemId]) ? absint($request['rating'][$itemId]) : 0;
                if ($ratingValue < 1 || $ratingValue > 5) {
                    continue;
                }
                $metaQuery[] = [
                    'key' => '_wc_average_rating',
                    'value' => $ratingValue,
                    'compare' => '>=',
                    'type' => 'DECIMAL',
                ];
                continue;
            }
            if ($type === 'search') {
                $term = isset($request['search'][$itemId]) ? sanitize_text_field((string) $request['search'][$itemId]) : '';
                $term = trim($term);
                if ($term === '') {
                    continue;
                }
                $minChars = isset($settings['min_chars']) ? max(1, min(10, absint((int) $settings['min_chars']))) : 3;
                if ($this->stringLength($term) < $minChars) {
                    continue;
                }
                $mode = isset($settings['mode']) ? sanitize_key((string) $settings['mode']) : 'both';
                if (! in_array($mode, ['text', 'sku', 'both'], true)) {
                    $mode = 'both';
                }
                if ($mode === 'text' || $mode === 'both') {
                    $searchTextTerms[] = $term;
                }
                if ($mode === 'sku' || $mode === 'both') {
                    $searchSkuTerms[] = $term;
                }
                continue;
            }

            $taxonomy = isset($settings['taxonomy']) ? sanitize_key((string) $settings['taxonomy']) : '';
            if ($taxonomy === '') {
                continue;
            }
            $selected = $request['tax'][$itemId] ?? [];
            if ($selected === []) {
                continue;
            }

            $taxQuery[] = [
                'taxonomy' => $taxonomy,
                'field' => 'slug',
                'terms' => array_values(array_unique(array_map('sanitize_title', $selected))),
                'operator' => 'IN',
            ];
        }

        if ($taxQuery !== []) {
            array_unshift($taxQuery, ['relation' => $relation]);
        }
        if ($onlyInStock) {
            $metaQuery[] = [
                'key' => '_stock_status',
                'value' => 'instock',
                'compare' => '=',
            ];
        }
        if ($onlyOnSale && function_exists('wc_get_product_ids_on_sale')) {
            $ids = array_values(array_unique(array_map('intval', wc_get_product_ids_on_sale())));
            $postIn = $this->intersectPostIn($postIn, $ids !== [] ? $ids : [0]);
        }
        if ($searchTextTerms !== [] || $searchSkuTerms !== []) {
            $searchIds = [];
            if ($searchTextTerms !== []) {
                $searchIds = array_merge($searchIds, $this->searchTextProductIds($searchTextTerms));
            }
            if ($searchSkuTerms !== []) {
                $searchIds = array_merge($searchIds, $this->searchSkuProductIds($searchSkuTerms));
            }
            $searchIds = array_values(array_unique(array_map('intval', $searchIds)));
            $postIn = $this->intersectPostIn($postIn, $searchIds !== [] ? $searchIds : [0]);
        }
        $sortArgs = $this->sortArgs($sortChoice);

        return [
            'meta_query' => $metaQuery,
            'tax_query' => $taxQuery,
            'post__in' => $postIn,
            'orderby' => $sortArgs['orderby'],
            'order' => $sortArgs['order'],
            'meta_key' => $sortArgs['meta_key'],
        ];
    }

    /**
     * @param array<int,int>|null $current
     * @param array<int,int> $next
     * @return array<int,int>
     */
    private function intersectPostIn(?array $current, array $next): array
    {
        $next = array_values(array_unique(array_map('intval', $next)));
        if ($current === null) {
            return $next;
        }

        return array_values(array_intersect(array_map('intval', $current), $next));
    }

    /**
     * @param array<int,string> $terms
     * @return array<int,int>
     */
    private function searchTextProductIds(array $terms): array
    {
        global $wpdb;

        $resultIds = null;
        foreach (array_values(array_unique(array_map('sanitize_text_field', $terms))) as $term) {
            $like = '%' . $wpdb->esc_like($term) . '%';
            $rows = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT ID
                     FROM {$wpdb->posts}
                     WHERE post_type = 'product'
                       AND post_status = 'publish'
                       AND (post_title LIKE %s OR post_excerpt LIKE %s OR post_content LIKE %s)",
                    $like,
                    $like,
                    $like
                )
            );
            $ids = array_values(array_unique(array_map('intval', is_array($rows) ? $rows : [])));
            if ($resultIds === null) {
                $resultIds = $ids;
            } else {
                $resultIds = array_values(array_intersect($resultIds, $ids));
            }
            if ($resultIds === []) {
                return [];
            }
        }

        return $resultIds ?? [];
    }

    /**
     * @param array<int,string> $terms
     * @return array<int,int>
     */
    private function searchSkuProductIds(array $terms): array
    {
        global $wpdb;

        $resultIds = null;
        foreach (array_values(array_unique(array_map('sanitize_text_field', $terms))) as $term) {
            $like = '%' . $wpdb->esc_like($term) . '%';
            $rows = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT CASE WHEN p.post_type = 'product_variation' THEN p.post_parent ELSE p.ID END AS product_id
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE pm.meta_key = '_sku'
                   AND pm.meta_value LIKE %s
                   AND p.post_status = 'publish'
                   AND p.post_type IN ('product', 'product_variation')",
                $like
            ));
            $ids = array_values(array_unique(array_map('intval', is_array($rows) ? $rows : [])));
            if ($resultIds === null) {
                $resultIds = $ids;
            } else {
                $resultIds = array_values(array_intersect($resultIds, $ids));
            }
            if ($resultIds === []) {
                return [];
            }
        }

        return $resultIds ?? [];
    }

    /**
     * @param mixed $value
     */
    private function parseNullableNumber($value): ?float
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || ! is_numeric($text)) {
            return null;
        }

        return (float) $text;
    }

    private function stringLength(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return (int) mb_strlen($value, 'UTF-8');
        }

        return strlen($value);
    }

    /**
     * @return array{orderby:string|null,order:string|null,meta_key:string|null}
     */
    private function sortArgs(string $choice): array
    {
        switch ($choice) {
            case 'latest':
                return ['orderby' => 'date', 'order' => 'DESC', 'meta_key' => null];
            case 'price_asc':
                return ['orderby' => 'meta_value_num', 'order' => 'ASC', 'meta_key' => '_price'];
            case 'price_desc':
                return ['orderby' => 'meta_value_num', 'order' => 'DESC', 'meta_key' => '_price'];
            case 'rating':
                return ['orderby' => 'meta_value_num', 'order' => 'DESC', 'meta_key' => '_wc_average_rating'];
            case 'popularity':
                return ['orderby' => 'meta_value_num', 'order' => 'DESC', 'meta_key' => 'total_sales'];
            case 'title_asc':
                return ['orderby' => 'title', 'order' => 'ASC', 'meta_key' => null];
            case 'title_desc':
                return ['orderby' => 'title', 'order' => 'DESC', 'meta_key' => null];
            default:
                return ['orderby' => null, 'order' => null, 'meta_key' => null];
        }
    }

    /**
     * @param array<int,mixed> $first
     * @param array<int,mixed> $second
     * @return array<int,mixed>
     */
    private function mergeLogicalClauses(array $first, array $second): array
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
}
