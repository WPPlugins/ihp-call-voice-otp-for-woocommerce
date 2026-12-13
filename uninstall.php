<?php
/**
 * Fired when the plugin is uninstalled via WordPress Admin.
 *
 * @package IHP_Call
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Clear any scheduled Action Scheduler hooks for IHP Call
if (function_exists('as_unschedule_all_actions')) {
    as_unschedule_all_actions('ihpcall_async_order_voice_call');
    as_unschedule_all_actions('ihpcall_async_check_call_status');
}

// Delete cached balance transient / options if desired
delete_option('ihpcall_cached_balance');
delete_option('ihpcall_cached_last_sync');
