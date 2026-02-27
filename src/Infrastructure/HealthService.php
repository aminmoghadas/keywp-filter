<?php

declare(strict_types=1);

namespace KeyWP\Filter\Infrastructure;

use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class HealthService implements Registrable
{
    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route('keywp-filter/v1', '/health', [
            'methods' => 'GET',
            'callback' => [$this, 'health'],
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
        ]);
    }

    public function health(): \WP_REST_Response
    {
        return new \WP_REST_Response([
            'status' => 'ok',
            'plugin_version' => KEYWP_FILTER_VERSION,
            'php' => PHP_VERSION,
            'wp' => get_bloginfo('version'),
            'wc' => defined('WC_VERSION') ? WC_VERSION : null,
            'timestamp' => gmdate('c'),
        ], 200);
    }
}
