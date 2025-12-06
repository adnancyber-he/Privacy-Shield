<?php
/**
 * Privacy Shield Uninstall Script
 * 
 * This file is executed when the plugin is uninstalled via WordPress admin.
 * It removes all plugin data including database tables and options.
 */

// Exit if not called from WordPress
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Remove database tables
$tables = array(
    $wpdb->prefix . 'privacy_shield_logs',
    $wpdb->prefix . 'privacy_shield_lockouts',
    $wpdb->prefix . 'privacy_shield_scores',
    $wpdb->prefix . 'privacy_shield_alerts'
);

foreach ($tables as $table) {
    $wpdb->query("DROP TABLE IF EXISTS $table");
}

// Remove plugin options
delete_option('privacy_shield_settings');
delete_option('privacy_shield_version');

// Remove transients
delete_transient('privacy_shield_activated');

// Clear any scheduled hooks
wp_clear_scheduled_hook('privacy_shield_cleanup');

// Optional: Remove user meta data if any
// $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'privacy_shield_%'");
