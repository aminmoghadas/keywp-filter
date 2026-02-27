<?php

declare(strict_types=1);

namespace KeyWP\Filter\Integrations\Elementor;

use KeyWP\Filter\Integrations\Shortcode\FilterShortcode;

final class FilterElementorWidget extends \Elementor\Widget_Base
{
    public function get_name(): string
    {
        return 'keywp_filter';
    }

    public function get_title(): string
    {
        return (string) __('KeyWP Product Filter', 'keywp-filter');
    }

    public function get_icon(): string
    {
        return 'eicon-filter';
    }

    public function get_categories(): array
    {
        return ['general'];
    }

    protected function register_controls(): void
    {
        $this->start_controls_section('section_content', [
            'label' => __('Content', 'keywp-filter'),
        ]);

        $this->add_control('show_title', [
            'label' => __('Show Title', 'keywp-filter'),
            'type' => \Elementor\Controls_Manager::SWITCHER,
            'label_on' => __('Show', 'keywp-filter'),
            'label_off' => __('Hide', 'keywp-filter'),
            'default' => '',
        ]);

        $this->add_control('title_text', [
            'label' => __('Title Text', 'keywp-filter'),
            'type' => \Elementor\Controls_Manager::TEXT,
            'default' => __('Product Filters', 'keywp-filter'),
            'placeholder' => __('Product Filters', 'keywp-filter'),
            'condition' => [
                'show_title' => 'yes',
            ],
        ]);

        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $showTitle = isset($settings['show_title']) && $settings['show_title'] === 'yes';
        $title = isset($settings['title_text']) ? sanitize_text_field((string) $settings['title_text']) : (string) __('Product Filters', 'keywp-filter');

        if ($showTitle && $title !== '') {
            echo '<h3 class="keywp-filter-elementor-title">' . esc_html($title) . '</h3>';
        }

        echo (new FilterShortcode())->render();
    }
}
