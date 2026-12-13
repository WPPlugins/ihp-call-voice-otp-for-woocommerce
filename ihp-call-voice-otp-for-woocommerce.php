<?php
/**
 * Plugin Name: IHP Call — Voice & OTP for WooCommerce
 * Plugin URI: https://call.ihp.bd
 * Description: Automated Voice Call Order Confirmation, Admin Multi-Phone Alerts, and Cash on Delivery (COD) Voice OTP Verification for WooCommerce.
 * Version: 1.1.1
 * Requires Plugins: woocommerce
 * Author: BDITZone / IHP
 * Author URI: https://bditzone.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ihp-call-voice-otp-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * WC requires at least: 4.0
 * WC tested up to: 9.4
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define Constants
define('IHPCALL_VERSION', '1.1.1');
define('IHPCALL_PATH', plugin_dir_path(__FILE__));
define('IHPCALL_URL', plugin_dir_url(__FILE__));
define('IHPCALL_BASENAME', plugin_basename(__FILE__));

// Require Core Files
require_once IHPCALL_PATH . 'includes/class-ihp-api.php';
require_once IHPCALL_PATH . 'includes/class-ihp-logger.php';
require_once IHPCALL_PATH . 'includes/class-ihp-woocommerce.php';
require_once IHPCALL_PATH . 'includes/class-ihp-admin.php';
require_once IHPCALL_PATH . 'includes/class-ihp-otp.php';

/**
 * Declare WooCommerce HPOS & Feature Compatibility
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

/**
 * Plugin Activation
 */
register_activation_hook(__FILE__, function () {
    IHPCall_Logger::create_table();

    // Default Options if not set
    if (!get_option('ihpcall_api_endpoint')) {
        update_option('ihpcall_api_endpoint', 'https://call.ihp.bd/api/v1');
    }
    if (!get_option('ihpcall_order_enabled')) {
        update_option('ihpcall_order_enabled', 1);
    }
    if (!get_option('ihpcall_trigger_statuses')) {
        update_option('ihpcall_trigger_statuses', ['processing', 'pending']);
    }
    if (!get_option('ihpcall_persona')) {
        update_option('ihpcall_persona', 'bn-BD-NabanitaNeural');
    }
    if (!get_option('ihpcall_speech_rate')) {
        update_option('ihpcall_speech_rate', 'default');
    }
    if (!get_option('ihpcall_speech_template')) {
        update_option('ihpcall_speech_template', "Hello {customer_name}. Your order has been successfully received at {store_name}. Your order ID is {order_id}, and the total amount is {order_total} BDT. We are preparing your shipment. Thank you for choosing {store_name}.");
    }
    if (get_option('ihpcall_admin_enabled') === false) {
        update_option('ihpcall_admin_enabled', 0);
    }
    if (!get_option('ihpcall_admin_speech_template')) {
        update_option('ihpcall_admin_speech_template', "মনোযোগ দিন। আপনার {store_name} ওয়েবসাইটে একটি নতুন অর্ডার প্লেস করা হয়েছে। অর্ডারের নাম্বার {order_id}, মোট মূল্য {order_total} টাকা, গ্রাহকের নাম {customer_name}। অনুগ্রহ করে অ্যাডমিন প্যানেল চেক করুন। ধন্যবাদ।");
    }
    if (!get_option('ihpcall_admin_trigger_statuses')) {
        update_option('ihpcall_admin_trigger_statuses', ['processing', 'pending']);
    }
});

/**
 * Initialize Plugin Components
 */
function ihpcall_init() {

    new IHPCall_Admin();

    // Initialize WooCommerce hooks if WC is active
    if (class_exists('WooCommerce')) {
        new IHPCall_WooCommerce();
        new IHPCall_OTP();
    } else {
        add_action('admin_notices', function () {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p><b>IHP Call:</b> WooCommerce is not installed or active. Please install and activate WooCommerce to use automated voice call features.</p>
            </div>
            <?php
        });
    }
}
add_action('plugins_loaded', 'ihpcall_init');

/**
 * Settings Link on Plugin Action Page
 */
add_filter('plugin_action_links_' . IHPCALL_BASENAME, function ($links) {
    $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=ihp-call')) . '">' . __('Settings', 'ihp-call-voice-otp-for-woocommerce') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
});
