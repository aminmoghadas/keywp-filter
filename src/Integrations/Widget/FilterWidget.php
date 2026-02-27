<?php

declare(strict_types=1);

namespace KeyWP\Filter\Integrations\Widget;

use KeyWP\Filter\Integrations\Shortcode\FilterShortcode;
use KeyWP\Filter\Infrastructure\Contracts\Registrable;

final class FilterWidget extends \WP_Widget implements Registrable
{
    public function __construct()
    {
        parent::__construct('keywp_filter_widget', __('KeyWP Filter Widget', 'keywp-filter'));
    }

    public function register(): void
    {
        add_action('widgets_init', function (): void {
            register_widget(self::class);
        });
    }

    public function widget($args, $instance): void
    {
        echo $args['before_widget'];
        if (! empty($instance['title'])) {
            echo $args['before_title'] . esc_html($instance['title']) . $args['after_title'];
        }
        echo (new FilterShortcode())->render();
        echo $args['after_widget'];
    }

    public function form($instance): void
    {
        $title = isset($instance['title']) ? (string) $instance['title'] : '';
        echo '<p><label>' . esc_html__('Title', 'keywp-filter') . '</label>';
        echo '<input class="widefat" name="' . esc_attr($this->get_field_name('title')) . '" value="' . esc_attr($title) . '" /></p>';
    }

    public function update($new_instance, $old_instance): array
    {
        return [
            'title' => isset($new_instance['title']) ? sanitize_text_field((string) $new_instance['title']) : '',
        ];
    }
}
