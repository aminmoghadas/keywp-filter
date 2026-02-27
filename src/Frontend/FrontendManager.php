<?php

declare(strict_types=1);

namespace KeyWP\Filter\Frontend;

use KeyWP\Filter\Core\ActiveFilterSetResolver;
use KeyWP\Filter\Core\QueryService;
use KeyWP\Filter\Infrastructure\Contracts\Registrable;
use KeyWP\Filter\Infrastructure\CacheService;
use KeyWP\Filter\Infrastructure\Logger;
use KeyWP\Filter\Integrations\Shortcode\FilterShortcode;

final class FrontendManager implements Registrable
{
    private QueryService $queryService;
    private ActiveFilterSetResolver $resolver;
    private CacheService $cache;
    private Logger $logger;
    private string $renderBaseUrl = '';

    public function __construct(?CacheService $cache = null, ?Logger $logger = null)
    {
        $this->queryService = new QueryService();
        $this->resolver = new ActiveFilterSetResolver();
        $this->cache = $cache ?? new CacheService();
        $this->logger = $logger ?? new Logger();
    }

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('wp_ajax_keywp_filter_products', [$this, 'ajaxFilterProducts']);
        add_action('wp_ajax_nopriv_keywp_filter_products', [$this, 'ajaxFilterProducts']);
        add_action('rest_api_init', [$this, 'registerRestRoutes']);
        add_filter('woocommerce_pagination_args', [$this, 'syncPaginationArgs']);
    }

    public function enqueueAssets(): void
    {
        wp_register_style('keywp-ion-range-slider', KEYWP_FILTER_URL . 'assets/vendor/ion-rangeslider/ion.rangeSlider.min.css', [], '2.3.1');
        wp_register_script('keywp-ion-range-slider', KEYWP_FILTER_URL . 'assets/vendor/ion-rangeslider/ion.rangeSlider.min.js', ['jquery'], '2.3.1', true);
        wp_register_style('keywp-filter', KEYWP_FILTER_URL . 'assets/css/filter.css', ['keywp-ion-range-slider'], KEYWP_FILTER_VERSION);
        wp_register_script('keywp-filter', KEYWP_FILTER_URL . 'assets/js/filter.js', ['jquery', 'keywp-ion-range-slider'], KEYWP_FILTER_VERSION, true);

        $hasSelect2 = false;
        if (wp_script_is('selectWoo', 'registered')) {
            wp_enqueue_script('selectWoo');
            $hasSelect2 = true;
        } elseif (wp_script_is('select2', 'registered')) {
            wp_enqueue_script('select2');
            $hasSelect2 = true;
        }
        if (wp_style_is('select2', 'registered')) {
            wp_enqueue_style('select2');
        }

        $settings = (array) get_option('keywp_filter_settings', []);
        wp_localize_script('keywp-filter', 'KeywpFilter', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'restUrl' => esc_url_raw(rest_url('keywp-filter/v1/filter')),
            'nonce' => wp_create_nonce('keywp_filter_nonce'),
            'inheritTheme' => ! empty($settings['inherit_theme']),
            'hasSelect2' => $hasSelect2,
            'filterOnClick' => ! empty($settings['filter_on_click']),
            'ajaxEnabled' => ! array_key_exists('ajax_enabled', $settings) || ! empty($settings['ajax_enabled']),
            'i18n' => [
                'resultsPrefix' => (string) __('Results:', 'keywp-filter'),
            ],
        ]);

        wp_enqueue_style('keywp-ion-range-slider');
        wp_enqueue_style('keywp-filter');
        wp_enqueue_script('keywp-filter');

        $radius = isset($settings['radius']) ? (int) $settings['radius'] : 12;
        $spacing = isset($settings['spacing']) ? (int) $settings['spacing'] : 16;
        $rowSpacing = isset($settings['row_spacing']) ? (int) $settings['row_spacing'] : 14;
        $borderWidth = isset($settings['border_width']) ? (int) $settings['border_width'] : 1;
        $accent = $this->normalizeCssColor($settings['accent_color'] ?? null, '#7c3aed');
        $borderColor = $this->normalizeCssColor($settings['border_color'] ?? null, '#cfd7e2');
        $buttonTextColor = $this->normalizeCssColor($settings['button_text_color'] ?? null, '#ffffff');
        $formBackgroundColor = $this->normalizeCssColor($settings['form_background_color'] ?? null, '#ffffff');
        $formTextColor = $this->normalizeCssColor($settings['form_text_color'] ?? null, '#1f2a37');
        $inputBackgroundColor = $this->normalizeCssColor($settings['input_background_color'] ?? null, '#ffffff');
        $inputTextColor = $this->normalizeCssColor($settings['input_text_color'] ?? null, '#1f2937');
        $resetBgColor = $this->normalizeCssColor($settings['reset_button_bg_color'] ?? null, '#f8fafc');
        $resetTextColor = $this->normalizeCssColor($settings['reset_button_text_color'] ?? null, '#334155');
        $resetBorderColor = $this->normalizeCssColor($settings['reset_button_border_color'] ?? null, '#c7d2e4');
        $fontSize = isset($settings['font_size']) ? (int) $settings['font_size'] : 14;
        $inlineCss = sprintf(
            '.kpf-form{--kpf-radius:%dpx;--kpf-spacing:%dpx;--kpf-row-spacing:%dpx;--kpf-border-width:%dpx;--kpf-accent:%s;--kpf-border:%s;--kpf-btn-text:%s;--kpf-form-bg:%s;--kpf-form-text:%s;--kpf-input-bg:%s;--kpf-input-text:%s;--kpf-reset-bg:%s;--kpf-reset-text:%s;--kpf-reset-border:%s;font-size:%dpx}',
            $radius,
            $spacing,
            $rowSpacing,
            max(1, min(4, $borderWidth)),
            $accent,
            $borderColor,
            $buttonTextColor,
            $formBackgroundColor,
            $formTextColor,
            $inputBackgroundColor,
            $inputTextColor,
            $resetBgColor,
            $resetTextColor,
            $resetBorderColor,
            $fontSize
        );
        wp_add_inline_style('keywp-filter', $inlineCss);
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

    public function registerRestRoutes(): void
    {
        register_rest_route('keywp-filter/v1', '/filter', [
            'methods' => 'GET',
            'callback' => [$this, 'restFilterProducts'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function restFilterProducts(\WP_REST_Request $request): \WP_REST_Response
    {
        if (! $this->withinRateLimit()) {
            $this->logger->warning('REST rate limit exceeded');
            return new \WP_REST_Response(['message' => __('Too many requests.', 'keywp-filter')], 429);
        }

        $normalizedRequest = [
            'price' => $this->normalizePriceFromRestRequest($request->get_param('kpf_price')),
            'tax' => $this->normalizeTaxFromRestRequest($request->get_param('kpf_tax')),
            'flag' => $this->normalizeFlagFromRestRequest($request->get_param('kpf_flag')),
            'sort' => $this->normalizeSortFromRestRequest($request->get_param('kpf_sort')),
            'search' => $this->normalizeSearchFromRestRequest($request->get_param('kpf_search')),
            'rating' => $this->normalizeRatingFromRestRequest($request->get_param('kpf_rating')),
        ];
        $config = $this->resolver->getActiveSetConfig();
        $args = $this->queryService->buildQueryArgsFromRequest($normalizedRequest, $config);

        return new \WP_REST_Response($this->renderProductsResponse($args, $normalizedRequest, $config), 200);
    }

    public function ajaxFilterProducts(): void
    {
        check_ajax_referer('keywp_filter_nonce', 'nonce');
        if (! $this->withinRateLimit()) {
            $this->logger->warning('AJAX rate limit exceeded');
            wp_send_json_error(['message' => __('Too many requests.', 'keywp-filter')], 429);
        }

        $request = $this->queryService->requestFromPost();
        $config = $this->resolver->getActiveSetConfig();
        $args = $this->queryService->buildQueryArgsFromRequest($request, $config);
        $paged = isset($_POST['paged']) ? max(1, absint(wp_unslash($_POST['paged']))) : 0;
        $perPage = isset($_POST['per_page']) ? max(1, absint(wp_unslash($_POST['per_page']))) : 0;
        $baseUrl = isset($_POST['current_url']) ? esc_url_raw((string) wp_unslash($_POST['current_url'])) : wp_get_referer();
        $targetUrl = isset($_POST['target_url']) ? esc_url_raw((string) wp_unslash($_POST['target_url'])) : '';
        if ($paged < 1) {
            $paged = $this->extractPagedFromUrl($targetUrl);
        }
        if ($paged < 1) {
            $paged = $this->extractPagedFromUrl(is_string($baseUrl) ? $baseUrl : '');
        }
        if ($paged < 1) {
            $paged = 1;
        }

        wp_send_json_success($this->renderProductsResponse($args, $request, $config, $paged, is_string($baseUrl) ? $baseUrl : '', $perPage));
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     * @param array{should_apply?:bool,tax_relation?:string,filter_items?:array<int,array<string,mixed>>} $config
     */
    private function renderProductsResponse(array $filterArgs, array $request, array $config, int $paged = 1, string $baseUrl = '', int $perPage = 0): array
    {
        $postsPerPage = $perPage > 0 ? $perPage : $this->resolvePostsPerPage();
        $cacheKey = md5(wp_json_encode(['response_v6', $filterArgs, $request, $paged, $baseUrl, $postsPerPage]));
        $cached = $this->cache->get($cacheKey);
        if (is_array($cached) && isset($cached['html'], $cached['count'], $cached['filter_html'], $cached['active_filters_html'], $cached['pagination_html'])) {
            return $cached;
        }

        $metaQuery = $this->mergeMetaQueries($this->defaultWooMetaQuery(), $filterArgs['meta_query'] ?? []);
        $taxQuery = $this->mergeTaxQueries($this->defaultWooTaxQuery(), $filterArgs['tax_query'] ?? []);
        $queryArgs = [
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => $postsPerPage,
            'paged' => max(1, $paged),
            'meta_query' => $metaQuery,
            'tax_query' => $taxQuery,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => true,
        ];
        $catalogOrder = $this->resolveCatalogOrderingArgs($baseUrl);
        if (isset($catalogOrder['orderby']) && $catalogOrder['orderby'] !== '') {
            $queryArgs['orderby'] = $catalogOrder['orderby'];
        }
        if (isset($catalogOrder['order']) && $catalogOrder['order'] !== '') {
            $queryArgs['order'] = $catalogOrder['order'];
        }
        if (isset($catalogOrder['meta_key']) && $catalogOrder['meta_key'] !== '') {
            $queryArgs['meta_key'] = $catalogOrder['meta_key'];
        }
        $contextArgs = $this->archiveContextQueryArgs();
        if (isset($contextArgs['tax_query']) && is_array($contextArgs['tax_query']) && $contextArgs['tax_query'] !== []) {
            if (isset($queryArgs['tax_query']) && is_array($queryArgs['tax_query']) && $queryArgs['tax_query'] !== []) {
                $queryArgs['tax_query'] = $this->mergeTaxQueries($queryArgs['tax_query'], $contextArgs['tax_query']);
            } else {
                $queryArgs['tax_query'] = $contextArgs['tax_query'];
            }
        }
        if (isset($contextArgs['s']) && is_string($contextArgs['s']) && $contextArgs['s'] !== '') {
            $queryArgs['s'] = $contextArgs['s'];
        }
        if (isset($filterArgs['post__in']) && is_array($filterArgs['post__in'])) {
            $queryArgs['post__in'] = $filterArgs['post__in'];
        }
        if (isset($filterArgs['orderby']) && is_string($filterArgs['orderby']) && $filterArgs['orderby'] !== '') {
            $queryArgs['orderby'] = $filterArgs['orderby'];
        }
        if (isset($filterArgs['order']) && is_string($filterArgs['order']) && $filterArgs['order'] !== '') {
            $queryArgs['order'] = $filterArgs['order'];
        }
        if (isset($filterArgs['meta_key']) && is_string($filterArgs['meta_key']) && $filterArgs['meta_key'] !== '') {
            $queryArgs['meta_key'] = $filterArgs['meta_key'];
        }

        $frontBaseUrl = $this->normalizeFrontendBaseUrl($baseUrl);
        $this->renderBaseUrl = $frontBaseUrl !== '' ? $frontBaseUrl : ((string) wc_get_page_permalink('shop') ?: home_url('/'));
        add_filter('woocommerce_product_add_to_cart_url', [$this, 'normalizeAddToCartUrl'], 10, 2);
        $query = new \WP_Query($queryArgs);

        ob_start();
        if ($query->have_posts()) {
            woocommerce_product_loop_start();
            while ($query->have_posts()) {
                $query->the_post();
                wc_get_template_part('content', 'product');
            }
            woocommerce_product_loop_end();
        } else {
            echo '<p>' . esc_html__('No products found.', 'keywp-filter') . '</p>';
        }
        wp_reset_postdata();
        remove_filter('woocommerce_product_add_to_cart_url', [$this, 'normalizeAddToCartUrl'], 10);
        $this->renderBaseUrl = '';

        $count = (int) $query->found_posts;
        $shortcode = new FilterShortcode($this->queryService);
        $response = [
            'html' => (string) ob_get_clean(),
            'count' => $count,
            'filter_html' => $shortcode->renderFromRequest($request, $config, $count, $frontBaseUrl, $postsPerPage),
            'active_filters_html' => $shortcode->renderActiveFiltersFromRequest($request, $config, $frontBaseUrl),
            'pagination_html' => $this->renderPaginationHtml($query, $request, $baseUrl, $paged),
            'current_page' => max(1, $paged),
        ];
        $this->cache->set($cacheKey, $response, 300);

        return $response;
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
     * @param array<int,mixed> $first
     * @param array<int,mixed> $second
     * @return array<int,mixed>
     */
    private function mergeMetaQueries(array $first, array $second): array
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
     * @return array<int,mixed>
     */
    private function defaultWooMetaQuery(): array
    {
        if (! function_exists('WC') || ! isset(WC()->query) || ! is_object(WC()->query) || ! method_exists(WC()->query, 'get_meta_query')) {
            return [];
        }
        $meta = WC()->query->get_meta_query();

        return is_array($meta) ? $meta : [];
    }

    /**
     * @return array<int,mixed>
     */
    private function defaultWooTaxQuery(): array
    {
        if (! function_exists('WC') || ! isset(WC()->query) || ! is_object(WC()->query) || ! method_exists(WC()->query, 'get_tax_query')) {
            return [];
        }
        $tax = WC()->query->get_tax_query();

        return is_array($tax) ? $tax : [];
    }

    private function withinRateLimit(): bool
    {
        $remoteAddr = isset($_SERVER['REMOTE_ADDR']) ? wp_unslash((string) $_SERVER['REMOTE_ADDR']) : '0.0.0.0';
        $ip = sanitize_text_field($remoteAddr);
        if ($ip === '') {
            $ip = '0.0.0.0';
        }
        $key = 'kpf_rl_' . md5($ip);
        $count = (int) get_transient($key);
        if ($count >= 60) {
            return false;
        }

        set_transient($key, $count + 1, MINUTE_IN_SECONDS);

        return true;
    }

    public function syncPaginationArgs(array $args): array
    {
        $addArgs = isset($args['add_args']) && is_array($args['add_args']) ? $args['add_args'] : [];
        if (isset($_GET['kpf_price']) && is_array($_GET['kpf_price'])) {
            $addArgs['kpf_price'] = $this->normalizePriceFromGlobals();
        }
        if (isset($_GET['kpf_tax']) && is_array($_GET['kpf_tax'])) {
            $addArgs['kpf_tax'] = $this->normalizeTaxFromGlobals();
        }
        if (isset($_GET['kpf_flag']) && is_array($_GET['kpf_flag'])) {
            $addArgs['kpf_flag'] = $this->normalizeFlagFromGlobals();
        }
        if (isset($_GET['kpf_sort']) && is_array($_GET['kpf_sort'])) {
            $addArgs['kpf_sort'] = $this->normalizeSortFromGlobals();
        }
        if (isset($_GET['kpf_search']) && is_array($_GET['kpf_search'])) {
            $addArgs['kpf_search'] = $this->normalizeSearchFromGlobals();
        }
        if (isset($_GET['kpf_rating']) && is_array($_GET['kpf_rating'])) {
            $addArgs['kpf_rating'] = $this->normalizeRatingFromGlobals();
        }
        $args['add_args'] = $addArgs;

        return $args;
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     */
    private function renderPaginationHtml(\WP_Query $query, array $request, string $baseUrl = '', int $paged = 1): string
    {
        $total = (int) $query->max_num_pages;
        if ($total <= 1) {
            return '';
        }

        $current = max(1, $paged);
        $big = 999999999;
        $cleanBase = $this->cleanPaginationBaseUrl($baseUrl, $big);
        if ($cleanBase === '') {
            $cleanBase = $this->cleanPaginationBaseUrl((string) wp_get_referer(), $big);
        }
        if ($cleanBase === '') {
            $cleanBase = $this->cleanPaginationBaseUrl((string) get_pagenum_link($big), $big);
        }
        $persistentArgs = $this->extractQueryArgs($cleanBase);
        $basePath = $this->stripQueryFromUrl($cleanBase);
        $prettyPermalinks = (string) get_option('permalink_structure', '') !== '';
        $paginationBase = $prettyPermalinks
            ? trailingslashit($basePath) . '%_%'
            : add_query_arg('paged', '%#%', $basePath);
        $paginationFormat = $prettyPermalinks ? user_trailingslashit('page/%#%/', 'paged') : '';
        $links = paginate_links([
            'base' => $paginationBase,
            'format' => $paginationFormat,
            'current' => $current,
            'total' => $total,
            'type' => 'array',
            'prev_text' => '&larr;',
            'next_text' => '&rarr;',
            'add_args' => array_merge($persistentArgs, $this->paginationAddArgsFromRequest($request)),
        ]);

        if (! is_array($links) || $links === []) {
            return '';
        }

        $html = '<nav class="woocommerce-pagination" aria-label="' . esc_attr__('Product Pagination', 'keywp-filter') . '"><ul class="page-numbers">';
        foreach ($links as $link) {
            $html .= '<li>' . wp_kses_post($link) . '</li>';
        }
        $html .= '</ul></nav>';

        return $html;
    }

    /**
     * @param array{price:array<string,array{min:float|null,max:float|null}>,tax:array<string,array<int,string>>,flag:array<string,bool>,sort:array<string,string>,search:array<string,string>,rating:array<string,int>} $request
     * @return array<string,mixed>
     */
    private function paginationAddArgsFromRequest(array $request): array
    {
        $args = [];
        if (! empty($request['price'])) {
            $args['kpf_price'] = $request['price'];
        }
        if (! empty($request['tax'])) {
            $args['kpf_tax'] = $request['tax'];
        }
        if (! empty($request['flag'])) {
            $args['kpf_flag'] = $request['flag'];
        }
        if (! empty($request['sort'])) {
            $args['kpf_sort'] = $request['sort'];
        }
        if (! empty($request['search'])) {
            $args['kpf_search'] = $request['search'];
        }
        if (! empty($request['rating'])) {
            $args['kpf_rating'] = $request['rating'];
        }

        return $args;
    }

    private function cleanPaginationBaseUrl(string $url, int $big): string
    {
        $base = $this->normalizeFrontendBaseUrl($url);
        if ($base === '') {
            return '';
        }
        $result = add_query_arg('paged', (string) $big, $base);
        if (! is_string($result)) {
            return '';
        }

        return $result;
    }

    private function normalizeFrontendBaseUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $parts = wp_parse_url($url);
        if (! is_array($parts) || ! isset($parts['host'], $parts['scheme'])) {
            return '';
        }

        $path = isset($parts['path']) ? (string) $parts['path'] : '/';
        $path = (string) preg_replace('#/page/\d+/?$#', '/', $path);
        if ($path === '') {
            $path = '/';
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        $base = $origin . $path;

        $args = [];
        if (isset($parts['query']) && is_string($parts['query']) && $parts['query'] !== '') {
            parse_str($parts['query'], $args);
        }

        foreach (array_keys($args) as $key) {
            if (! is_string($key)) {
                continue;
            }
            if ($key === 'paged' || $key === 'page' || str_starts_with($key, 'kpf_')) {
                unset($args[$key]);
            }
        }

        if ($args !== []) {
            $base = add_query_arg($args, $base);
        }

        return $base;
    }

    private function extractPagedFromUrl(string $url): int
    {
        $url = trim($url);
        if ($url === '') {
            return 0;
        }

        $parts = wp_parse_url($url);
        if (! is_array($parts)) {
            return 0;
        }

        if (isset($parts['query']) && is_string($parts['query']) && $parts['query'] !== '') {
            $args = [];
            parse_str($parts['query'], $args);
            $paged = isset($args['paged']) ? absint($args['paged']) : 0;
            if ($paged < 1 && isset($args['page'])) {
                $paged = absint($args['page']);
            }
            if ($paged > 0) {
                return $paged;
            }
        }

        $path = isset($parts['path']) ? (string) $parts['path'] : '';
        if ($path !== '' && preg_match('#/page/(\d+)/?$#', $path, $matches) === 1) {
            return max(1, absint($matches[1]));
        }

        return 0;
    }

    private function resolvePostsPerPage(): int
    {
        $columns = (int) get_option('woocommerce_catalog_columns', 0);
        $rows = (int) get_option('woocommerce_catalog_rows', 0);
        $default = (int) get_option('posts_per_page', 12);
        $basePerPage = ($columns > 0 && $rows > 0) ? ($columns * $rows) : $default;

        // In AJAX requests, use WooCommerce catalog settings directly to avoid theme
        // callbacks that depend on front main-query conditionals.
        if (wp_doing_ajax()) {
            return max(1, $basePerPage);
        }

        $perPage = (int) apply_filters('loop_shop_per_page', $basePerPage);
        if ($perPage < 1) {
            $perPage = max(1, $basePerPage);
        }

        return $perPage;
    }

    /**
     * @return array{orderby?:string|array<string,string>,order?:string,meta_key?:string}
     */
    private function resolveCatalogOrderingArgs(string $baseUrl): array
    {
        $orderby = '';
        if (isset($_POST['orderby'])) {
            $orderby = sanitize_text_field((string) wp_unslash($_POST['orderby']));
        }
        if ($orderby === '') {
            $orderby = $this->extractOrderbyFromUrl($baseUrl);
        }
        if ($orderby === '') {
            $orderby = (string) get_option('woocommerce_default_catalog_orderby', 'menu_order');
        }

        $resolved = $this->catalogOrderingFallback($orderby);
        if (function_exists('wc_get_catalog_ordering_args')) {
            $args = wc_get_catalog_ordering_args($orderby, '');
            if (is_array($args) && $args !== []) {
                if (isset($args['orderby']) && $args['orderby'] !== '') {
                    $resolved['orderby'] = $args['orderby'];
                }
                if (isset($args['order']) && $args['order'] !== '') {
                    $resolved['order'] = (string) $args['order'];
                }
                if (isset($args['meta_key']) && $args['meta_key'] !== '') {
                    $resolved['meta_key'] = (string) $args['meta_key'];
                }
            }
        }

        return $resolved;
    }

    /**
     * @return array{orderby:string|array<string,string>,order:string,meta_key?:string}
     */
    private function catalogOrderingFallback(string $orderby): array
    {
        $choice = sanitize_key($orderby);
        switch ($choice) {
            case 'popularity':
                return [
                    'orderby' => 'meta_value_num',
                    'order' => 'DESC',
                    'meta_key' => 'total_sales',
                ];
            case 'rating':
                return [
                    'orderby' => 'meta_value_num',
                    'order' => 'DESC',
                    'meta_key' => '_wc_average_rating',
                ];
            case 'date':
            case 'latest':
                return [
                    'orderby' => 'date',
                    'order' => 'DESC',
                ];
            case 'price':
            case 'price_asc':
                return [
                    'orderby' => 'meta_value_num',
                    'order' => 'ASC',
                    'meta_key' => '_price',
                ];
            case 'price-desc':
            case 'price_desc':
                return [
                    'orderby' => 'meta_value_num',
                    'order' => 'DESC',
                    'meta_key' => '_price',
                ];
            case 'menu_order':
            default:
                return [
                    'orderby' => 'menu_order title',
                    'order' => 'ASC',
                ];
        }
    }

    /**
     * @param mixed $product
     */
    public function normalizeAddToCartUrl(string $url, $product): string
    {
        $parts = wp_parse_url($url);
        if (! is_array($parts)) {
            return $url;
        }

        $path = isset($parts['path']) ? (string) $parts['path'] : '';
        if ($path === '' || ! str_contains($path, '/wp-admin/admin-ajax.php')) {
            return $url;
        }

        $queryArgs = [];
        if (isset($parts['query']) && is_string($parts['query']) && $parts['query'] !== '') {
            parse_str($parts['query'], $queryArgs);
        }
        if (! isset($queryArgs['add-to-cart'])) {
            return $url;
        }

        $target = $this->renderBaseUrl !== '' ? $this->renderBaseUrl : ((string) wc_get_page_permalink('shop') ?: home_url('/'));

        return (string) add_query_arg('add-to-cart', absint($queryArgs['add-to-cart']), $target);
    }

    private function extractOrderbyFromUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ! isset($parts['query']) || ! is_string($parts['query']) || $parts['query'] === '') {
            return '';
        }
        $args = [];
        parse_str($parts['query'], $args);
        if (! isset($args['orderby'])) {
            return '';
        }

        return sanitize_text_field((string) $args['orderby']);
    }

    /**
     * @return array<string,mixed>
     */
    private function extractQueryArgs(string $url): array
    {
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ! isset($parts['query']) || ! is_string($parts['query']) || $parts['query'] === '') {
            return [];
        }
        $args = [];
        parse_str($parts['query'], $args);
        if (! is_array($args)) {
            return [];
        }
        unset($args['paged'], $args['page']);

        return $args;
    }

    private function stripQueryFromUrl(string $url): string
    {
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ! isset($parts['host'], $parts['scheme'])) {
            return $url;
        }

        $path = isset($parts['path']) ? (string) $parts['path'] : '/';
        if ($path === '') {
            $path = '/';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '') . $path;
    }

    /**
     * @return array<string,array{min:float|null,max:float|null}>
     */
    private function normalizePriceFromGlobals(): array
    {
        $price = [];
        foreach (wp_unslash($_GET['kpf_price']) as $itemId => $range) {
            $id = sanitize_key((string) $itemId);
            if ($id === '' || ! is_array($range)) {
                continue;
            }
            $min = $this->parseNullableNumber($range['min'] ?? null);
            $max = $this->parseNullableNumber($range['max'] ?? null);
            if ($min === null && $max === null) {
                continue;
            }
            $price[$id] = [
                'min' => $min,
                'max' => $max,
            ];
        }

        return $price;
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function normalizeTaxFromGlobals(): array
    {
        $tax = [];
        foreach (wp_unslash($_GET['kpf_tax']) as $taxonomy => $values) {
            $taxonomyKey = sanitize_key((string) $taxonomy);
            if ($taxonomyKey === '') {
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
                $tax[$taxonomyKey] = array_values(array_unique($slugs));
            }
        }

        return $tax;
    }

    /**
     * @return array<string,string>
     */
    private function normalizeFlagFromGlobals(): array
    {
        $flag = [];
        foreach (wp_unslash($_GET['kpf_flag']) as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '' || empty($value)) {
                continue;
            }
            $flag[$id] = '1';
        }

        return $flag;
    }

    /**
     * @return array<string,string>
     */
    private function normalizeSortFromGlobals(): array
    {
        $sort = [];
        foreach (wp_unslash($_GET['kpf_sort']) as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $choice = sanitize_key((string) $value);
            if ($choice === '') {
                continue;
            }
            $sort[$id] = $choice;
        }

        return $sort;
    }

    /**
     * @return array<string,string>
     */
    private function normalizeSearchFromGlobals(): array
    {
        $search = [];
        foreach (wp_unslash($_GET['kpf_search']) as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $term = sanitize_text_field((string) $value);
            $term = trim($term);
            if ($term === '') {
                continue;
            }
            $search[$id] = $term;
        }

        return $search;
    }

    /**
     * @return array<string,string>
     */
    private function normalizeRatingFromGlobals(): array
    {
        $rating = [];
        foreach (wp_unslash($_GET['kpf_rating']) as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $stars = absint($value);
            if ($stars < 1 || $stars > 5) {
                continue;
            }
            $rating[$id] = (string) $stars;
        }

        return $rating;
    }

    /**
     * @param mixed $value
     * @return array<string,array{min:float|null,max:float|null}>
     */
    private function normalizePriceFromRestRequest($value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $price = [];
        foreach ($value as $itemId => $range) {
            $id = sanitize_key((string) $itemId);
            if ($id === '' || ! is_array($range)) {
                continue;
            }
            $min = $this->parseNullableNumber($range['min'] ?? null);
            $max = $this->parseNullableNumber($range['max'] ?? null);
            if ($min === null && $max === null) {
                continue;
            }
            $price[$id] = [
                'min' => $min,
                'max' => $max,
            ];
        }

        return $price;
    }

    /**
     * @param mixed $value
     * @return array<string,array<int,string>>
     */
    private function normalizeTaxFromRestRequest($value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $tax = [];
        foreach ($value as $taxonomy => $values) {
            $taxonomyKey = sanitize_key((string) $taxonomy);
            if ($taxonomyKey === '') {
                continue;
            }
            $items = is_array($values) ? $values : [$values];
            $slugs = [];
            foreach ($items as $item) {
                $slug = sanitize_title((string) $item);
                if ($slug !== '') {
                    $slugs[] = $slug;
                }
            }
            if ($slugs !== []) {
                $tax[$taxonomyKey] = array_values(array_unique($slugs));
            }
        }

        return $tax;
    }

    /**
     * @param mixed $value
     * @return array<string,bool>
     */
    private function normalizeFlagFromRestRequest($value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $flag = [];
        foreach ($value as $itemId => $state) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $flag[$id] = ! empty($state);
        }

        return $flag;
    }

    /**
     * @param mixed $value
     * @return array<string,string>
     */
    private function normalizeSortFromRestRequest($value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $sort = [];
        foreach ($value as $itemId => $choice) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $safeChoice = sanitize_key((string) $choice);
            if ($safeChoice === '') {
                continue;
            }
            $sort[$id] = $safeChoice;
        }

        return $sort;
    }

    /**
     * @param mixed $value
     * @return array<string,string>
     */
    private function normalizeSearchFromRestRequest($value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $search = [];
        foreach ($value as $itemId => $term) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $safeTerm = sanitize_text_field((string) $term);
            $safeTerm = trim($safeTerm);
            if ($safeTerm === '') {
                continue;
            }
            $search[$id] = $safeTerm;
        }

        return $search;
    }

    /**
     * @param mixed $value
     * @return array<string,int>
     */
    private function normalizeRatingFromRestRequest($value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $rating = [];
        foreach ($value as $itemId => $stars) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $safeStars = absint($stars);
            if ($safeStars < 1 || $safeStars > 5) {
                continue;
            }
            $rating[$id] = $safeStars;
        }

        return $rating;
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
}
