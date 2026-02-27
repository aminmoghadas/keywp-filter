<?php

declare(strict_types=1);

namespace KeyWP\Filter\Integrations\Elementor;

use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class ElementorWidgetManager implements Registrable
{
    public function register(): void
    {
        add_action('elementor/widgets/register', [$this, 'registerWidget']);
    }

    /**
     * @param \Elementor\Widgets_Manager $widgetsManager
     */
    public function registerWidget($widgetsManager): void
    {
        if (! class_exists('\Elementor\Widget_Base')) {
            return;
        }

        require_once KEYWP_FILTER_PATH . 'src/Integrations/Elementor/FilterElementorWidget.php';
        $widgetsManager->register(new FilterElementorWidget());
    }
}
