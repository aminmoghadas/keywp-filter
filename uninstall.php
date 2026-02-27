<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$cleanup = (int) get_option('keywp_filter_cleanup_on_uninstall', 0) === 1;
if (! $cleanup) {
    return;
}

delete_option('keywp_filter_settings');
delete_option('keywp_filter_cache_version');
delete_option('keywp_filter_schema_version');
delete_option('keywp_filter_onboarding_dismissed');

global $wpdb;
$table = $wpdb->prefix . 'keywp_filter_sets';
$wpdb->query("DROP TABLE IF EXISTS {$table}");
