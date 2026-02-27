<?php

declare(strict_types=1);

namespace KeyWP\Filter;

use KeyWP\Filter\Admin\AdminManager;
use KeyWP\Filter\Core\QueryService;
use KeyWP\Filter\Frontend\FrontendManager;
use KeyWP\Filter\Infrastructure\CacheService;
use KeyWP\Filter\Infrastructure\HealthService;
use KeyWP\Filter\Infrastructure\Logger;
use KeyWP\Filter\Infrastructure\MigrationManager;
use KeyWP\Filter\Integrations\Block\FilterBlock;
use KeyWP\Filter\Integrations\Elementor\ElementorWidgetManager;
use KeyWP\Filter\Integrations\Shortcode\FilterShortcode;
use KeyWP\Filter\Integrations\Widget\FilterWidget;

final class Plugin
{
    private static ?self $instance = null;

    private bool $booted = false;

    private function __construct()
    {
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        $logger = new Logger();
        $cache = new CacheService();
        $migrations = new MigrationManager();
        $health = new HealthService();

        $logger->register();
        $cache->register();
        $migrations->register();
        $health->register();

        (new QueryService())->register();
        (new FrontendManager($cache, $logger))->register();
        (new FilterShortcode())->register();
        (new FilterBlock())->register();
        (new ElementorWidgetManager())->register();
        (new FilterWidget())->register();

        if (is_admin()) {
            (new AdminManager())->register();
        }
    }
}
