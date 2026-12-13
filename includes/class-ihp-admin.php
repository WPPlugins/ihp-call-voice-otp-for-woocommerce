<?php
if (!defined('ABSPATH')) {
    exit;
}

class IHPCall_Admin {

    public function __construct() {
        add_action('admin_menu', [$this, 'register_admin_menus']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        
        // AJAX Endpoints
        add_action('wp_ajax_ihpcall_verify_api', [$this, 'ajax_verify_api']);
        add_action('wp_ajax_ihpcall_send_test_call', [$this, 'ajax_send_test_call']);
        add_action('wp_ajax_ihpcall_manual_order_call', [$this, 'ajax_manual_order_call']);
        add_action('wp_ajax_ihpcall_sync_logs', [$this, 'ajax_sync_logs']);
    }

    /**
     * Register Admin Menus
     */
    public function register_admin_menus() {
        add_menu_page(
            __('IHP Call Settings', 'ihp-call-voice-otp-for-woocommerce'),
            __('IHP Call', 'ihp-call-voice-otp-for-woocommerce'),
            'manage_options',
            'ihp-call',
            [$this, 'render_settings_page'],
            'dashicons-phone',
            56
        );

        add_submenu_page(
            'ihp-call',
            __('IHP Call Settings', 'ihp-call-voice-otp-for-woocommerce'),
            __('Settings', 'ihp-call-voice-otp-for-woocommerce'),
            'manage_options',
            'ihp-call',
            [$this, 'render_settings_page']
        );

        add_submenu_page(
            'ihp-call',
            __('Call Logs', 'ihp-call-voice-otp-for-woocommerce'),
            __('Call Logs', 'ihp-call-voice-otp-for-woocommerce'),
            'manage_options',
            'ihp-call-logs',
            [$this, 'render_logs_page']
        );

        add_submenu_page(
            'ihp-call',
            __('Guides & Tutorials', 'ihp-call-voice-otp-for-woocommerce'),
            __('Guides / Tutorials', 'ihp-call-voice-otp-for-woocommerce'),
            'manage_options',
            'ihp-call-guides',
            [$this, 'render_guides_page']
        );
    }

    /**
     * Enqueue Admin Styles and Scripts
     */
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'ihp-call') === false && $hook !== 'post.php' && $hook !== 'woocommerce_page_wc-orders') {
            return;
        }

        $css_ver = file_exists(IHPCALL_PATH . 'assets/css/admin.css') ? filemtime(IHPCALL_PATH . 'assets/css/admin.css') : IHPCALL_VERSION;
        $js_ver  = file_exists(IHPCALL_PATH . 'assets/js/admin.js') ? filemtime(IHPCALL_PATH . 'assets/js/admin.js') : IHPCALL_VERSION;

        wp_enqueue_style(
            'ihpcall-admin-css',
            plugins_url('assets/css/admin.css', dirname(__FILE__)),
            [],
            $css_ver
        );

        wp_enqueue_script(
            'ihpcall-admin-js',
            plugins_url('assets/js/admin.js', dirname(__FILE__)),
            ['jquery'],
            $js_ver,
            true
        );

        wp_localize_script('ihpcall-admin-js', 'ihpcallAdminAjax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('ihpcall_nonce')
        ]);
    }

    /**
     * Save settings form
     */
    public function handle_save_settings() {
        if (!isset($_POST['ihpcall_save_settings']) || !check_admin_referer('ihpcall_settings_action', 'ihpcall_settings_nonce')) {
            return;
        }

        update_option('ihpcall_api_endpoint', sanitize_text_field(wp_unslash($_POST['ihpcall_api_endpoint'] ?? 'https://call.ihp.bd/api/v1')));
        update_option('ihpcall_api_key', sanitize_text_field(wp_unslash($_POST['ihpcall_api_key'] ?? '')));
        update_option('ihpcall_order_enabled', isset($_POST['ihpcall_order_enabled']) ? 1 : 0);
        
        $statuses = isset($_POST['ihpcall_trigger_statuses']) && is_array($_POST['ihpcall_trigger_statuses']) 
            ? array_map('sanitize_text_field', wp_unslash($_POST['ihpcall_trigger_statuses'])) 
            : ['processing'];
        update_option('ihpcall_trigger_statuses', $statuses);

        update_option('ihpcall_persona', sanitize_text_field(wp_unslash($_POST['ihpcall_persona'] ?? 'bn-BD-NabanitaNeural')));
        update_option('ihpcall_speech_rate', sanitize_text_field(wp_unslash($_POST['ihpcall_speech_rate'] ?? 'default')));
        update_option('ihpcall_speech_template', sanitize_textarea_field(wp_unslash($_POST['ihpcall_speech_template'] ?? '')));
        update_option('ihpcall_order_status_on_answered', sanitize_text_field(wp_unslash($_POST['ihpcall_order_status_on_answered'] ?? '')));

        // Admin Notification Settings
        update_option('ihpcall_admin_enabled', isset($_POST['ihpcall_admin_enabled']) ? 1 : 0);
        update_option('ihpcall_admin_phones', sanitize_textarea_field(wp_unslash($_POST['ihpcall_admin_phones'] ?? '')));
        $admin_statuses = isset($_POST['ihpcall_admin_trigger_statuses']) && is_array($_POST['ihpcall_admin_trigger_statuses']) 
            ? array_map('sanitize_text_field', wp_unslash($_POST['ihpcall_admin_trigger_statuses'])) 
            : ['processing', 'pending'];
        update_option('ihpcall_admin_trigger_statuses', $admin_statuses);
        update_option('ihpcall_admin_persona', sanitize_text_field(wp_unslash($_POST['ihpcall_admin_persona'] ?? 'bn-BD-NabanitaNeural')));
        update_option('ihpcall_admin_speech_rate', sanitize_text_field(wp_unslash($_POST['ihpcall_admin_speech_rate'] ?? 'default')));
        update_option('ihpcall_admin_speech_template', sanitize_textarea_field(wp_unslash($_POST['ihpcall_admin_speech_template'] ?? '')));


        // OTP Settings
        update_option('ihpcall_otp_enabled', isset($_POST['ihpcall_otp_enabled']) ? 1 : 0);
        update_option('ihpcall_otp_cod_only', isset($_POST['ihpcall_otp_cod_only']) ? 1 : 0);
        update_option('ihpcall_otp_length', absint(wp_unslash($_POST['ihpcall_otp_length'] ?? 4)));

        // Auto verify API after saving
        IHPCall_API::verify_connection();

        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved successfully!', 'ihp-call-voice-otp-for-woocommerce') . '</p></div>';
    }

    /**
     * AJAX Verify API Connection
     */
    public function ajax_verify_api() {
        check_ajax_referer('ihpcall_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized access.', 'ihp-call-voice-otp-for-woocommerce'), 403);
        }

        $api_key = sanitize_text_field(wp_unslash($_POST['api_key'] ?? ''));
        $endpoint = sanitize_text_field(wp_unslash($_POST['endpoint'] ?? ''));

        $result = IHPCall_API::verify_connection($api_key, $endpoint);
        wp_send_json($result);
    }

    /**
     * AJAX Send Test Call
     */
    public function ajax_send_test_call() {
        check_ajax_referer('ihpcall_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized access.', 'ihp-call-voice-otp-for-woocommerce'), 403);
        }

        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $text = sanitize_textarea_field(wp_unslash($_POST['text'] ?? ''));

        if (empty($phone) || empty($text)) {
            wp_send_json(['success' => false, 'message' => __('Both phone number and speech text are required.', 'ihp-call-voice-otp-for-woocommerce')]);
        }

        $res = IHPCall_API::send_voice_call($phone, $text, [
            'reference_id' => 'test_call_' . time()
        ]);

        if (!empty($res['success'])) {
            IHPCall_Logger::log([
                'call_type'     => 'test_call',
                'phone_number'  => $phone,
                'caller_id'     => $res['caller_id'] ?? '',
                'voice_call_id' => $res['call_id'] ?? null,
                'campaign_id'   => $res['campaign_id'] ?? null,
                'speech_text'   => $text,
                'status'        => 'calling'
            ]);
        }

        wp_send_json($res);
    }

    /**
     * AJAX Manual Order Call
     */
    public function ajax_manual_order_call() {
        check_ajax_referer('ihpcall_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized access.', 'ihp-call-voice-otp-for-woocommerce'), 403);
        }

        $order_id = absint(wp_unslash($_POST['order_id'] ?? 0));
        $order = wc_get_order($order_id);

        if (!$order) {
            wp_send_json(['success' => false, 'message' => __('Order not found.', 'ihp-call-voice-otp-for-woocommerce')]);
        }

        // Remove duplicate lock temporarily for manual retry
        $order->delete_meta_data('_ihpcall_sent');
        $order->save();

        $wc = new IHPCall_WooCommerce();
        $ok = $wc->dispatch_order_voice_call($order);

        if ($ok) {
            wp_send_json(['success' => true, 'message' => __('Voice call dispatched successfully!', 'ihp-call-voice-otp-for-woocommerce')]);
        } else {
            wp_send_json(['success' => false, 'message' => __('Failed to dispatch call. Please inspect the call logs for details.', 'ihp-call-voice-otp-for-woocommerce')]);
        }
    }

    /**
     * AJAX Sync In-Progress Call Statuses
     */
    public function ajax_sync_logs() {
        check_ajax_referer('ihpcall_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized access.', 'ihp-call-voice-otp-for-woocommerce'), 403);
        }
        $updated = IHPCall_Logger::sync_pending_calls(20);
        wp_send_json(['success' => true, 'updated_count' => $updated]);
    }

    /**
     * Render Main Settings Page
     */
    public function render_settings_page() {
        $this->handle_save_settings();

        $api_endpoint = get_option('ihpcall_api_endpoint', 'https://call.ihp.bd/api/v1');
        $api_key = get_option('ihpcall_api_key', '');
        $order_enabled = get_option('ihpcall_order_enabled', 1);
        $trigger_statuses = (array)get_option('ihpcall_trigger_statuses', ['processing', 'pending']);
        $persona = get_option('ihpcall_persona', 'bn-IN-TanishaaNeural');
        $speech_rate = get_option('ihpcall_speech_rate', 'default');
        $template = get_option('ihpcall_speech_template', "আসসালামু আলাইকুম {customer_name}। {store_name} থেকে আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে। আপনার অর্ডার নাম্বার {order_id}, এবং মোট মূল্য {order_total} টাকা। আপনার পার্সেলটি প্রস্তুত করা হচ্ছে। {store_name} এর সাথে থাকার জন্য ধন্যবাদ।");
        $status_on_answered = get_option('ihpcall_order_status_on_answered', '');

        // Admin Notification
        $admin_enabled = get_option('ihpcall_admin_enabled', 0);
        $admin_phones = get_option('ihpcall_admin_phones', '');
        $admin_trigger_statuses = (array)get_option('ihpcall_admin_trigger_statuses', ['processing', 'pending']);
        $admin_persona = get_option('ihpcall_admin_persona', 'bn-BD-NabanitaNeural');
        $admin_speech_rate = get_option('ihpcall_admin_speech_rate', 'default');
        $admin_template = get_option('ihpcall_admin_speech_template', "মনোযোগ দিন। আপনার {store_name} ওয়েবসাইটে একটি নতুন অর্ডার প্লেস করা হয়েছে। অর্ডারের নাম্বার {order_id}, মোট মূল্য {order_total} টাকা, গ্রাহকের নাম {customer_name}। অনুগ্রহ করে অ্যাডমিন প্যানেল চেক করুন। ধন্যবাদ।");

        // OTP
        $otp_enabled = get_option('ihpcall_otp_enabled', 0);
        $otp_cod_only = get_option('ihpcall_otp_cod_only', 1);
        $otp_length = get_option('ihpcall_otp_length', 4);

        // Cached trunk info
        $cached_balance = get_option('ihpcall_cached_balance', null);
        $cached_name = get_option('ihpcall_cached_user_name', '');
        $cached_caller_id = get_option('ihpcall_cached_caller_id', '');
        $cached_is_dedicated = (bool)get_option('ihpcall_cached_is_dedicated', 0);
        $cached_trunk_name = get_option('ihpcall_cached_trunk_name', '');
        ?>
        <div class="wrap ihp-call-wrap">
            <div class="ihp-header">
                <div class="ihp-header-left">
                    <h1><span class="dashicons dashicons-phone"></span> IHP Call — Voice & OTP Settings</h1>
                    <p class="ihp-subtitle">Automated Voice Call Confirmation and Cash on Delivery (COD) OTP Verification for WooCommerce</p>
                </div>
                <div class="ihp-header-right">
                    <span class="ihp-badge-version">v1.1.0</span>
                </div>
            </div>

            <!-- Real-time Status Card -->
            <div class="ihp-status-card <?php echo !empty($api_key) ? 'connected' : 'disconnected'; ?>" id="ihp-status-box">
                <div class="ihp-status-icon">
                    <span class="dashicons <?php echo !empty($api_key) ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
                </div>
                <div class="ihp-status-info">
                    <div class="ihp-status-title">
                        <?php if (!empty($api_key)): ?>
                            <strong>Connected</strong> &mdash; <span><?php echo esc_html($cached_name ?: 'IHP Voice User'); ?></span>
                        <?php else: ?>
                            <strong>API Not Configured</strong> &mdash; <span>Please enter your API Key below to connect.</span>
                        <?php endif; ?>
                    </div>
                    <div class="ihp-status-meta">
                        <?php if ($cached_balance !== null): ?>
                            <span class="ihp-meta-item"><b>Balance:</b> BDT <?php echo number_format($cached_balance, 2); ?></span>
                        <?php endif; ?>

                        <?php if (!empty($cached_caller_id)): ?>
                            <span class="ihp-meta-item"><b>Caller ID:</b> <code><?php echo esc_html($cached_caller_id); ?></code></span>
                            <?php if ($cached_is_dedicated): ?>
                                <span class="ihp-trunk-badge dedicated">✓ Dedicated Trunk</span>
                            <?php else: ?>
                                <span class="ihp-trunk-badge global">Global Shared Trunk</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="ihp-status-actions">
                    <button type="button" class="button button-secondary" id="ihp-btn-refresh-status">
                        <span class="dashicons dashicons-update"></span> Refresh Status
                    </button>
                </div>
            </div>

            <!-- Tab Navigation -->
            <div class="ihp-tabs">
                <a href="#tab-api" class="ihp-tab-btn active"><span class="dashicons dashicons-admin-generic"></span> API Settings</a>
                <a href="#tab-orders" class="ihp-tab-btn"><span class="dashicons dashicons-cart"></span> Order Confirmation Calls</a>
                <a href="#tab-admin" class="ihp-tab-btn"><span class="dashicons dashicons-businessman"></span> Admin Notification</a>
                <a href="#tab-otp" class="ihp-tab-btn"><span class="dashicons dashicons-shield"></span> Voice OTP (COD)</a>
                <a href="#tab-test" class="ihp-tab-btn"><span class="dashicons dashicons-controls-play"></span> Live Test Call</a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ihp-call-logs')); ?>" class="ihp-tab-btn ihp-tab-link" style="color: #0284c7;"><span class="dashicons dashicons-list-view"></span> Call Logs</a>
            </div>

            <form method="post" action="" id="ihp-settings-form">
                <?php wp_nonce_field('ihpcall_settings_action', 'ihpcall_settings_nonce'); ?>

                <!-- TAB 1: API SETTINGS -->
                <div class="ihp-tab-content active" id="tab-api">
                    <div class="ihp-card">
                        <h3>API Configuration</h3>
                        <p class="description">Enter your API Key from your <a href="https://call.ihp.bd" target="_blank">call.ihp.bd</a> account. The system automatically detects whether your account is provisioned on a Global Trunk or Dedicated Trunk.</p>

                        <input type="hidden" name="ihpcall_api_endpoint" id="ihpcall_api_endpoint" value="<?php echo esc_attr($api_endpoint); ?>">

                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="ihpcall_api_key">API Key</label></th>
                                <td>
                                    <input type="text" name="ihpcall_api_key" id="ihpcall_api_key" value="<?php echo esc_attr($api_key); ?>" class="large-text code" placeholder="vce_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx" required>
                                    <p class="description">Your secret REST API key obtained from your IHP Voice Client Dashboard.</p>
                                    <div style="margin-top: 10px;">
                                        <button type="button" class="button button-primary" id="ihp-btn-verify-conn">
                                            <span class="dashicons dashicons-cloud"></span> Test & Verify Connection
                                        </button>
                                        <span id="ihp-verify-feedback" style="margin-left: 10px; font-weight: 600;"></span>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- TAB 2: ORDER CALL SETTINGS -->
                <div class="ihp-tab-content" id="tab-orders">
                    <div class="ihp-card">
                        <h3>Automated Order Confirmation Calls</h3>
                        <p class="description">Automatically triggers an outbound voice call to the customer immediately when an order is placed or reaches a designated status.</p>

                        <table class="form-table">
                            <tr>
                                <th scope="row">Enable Voice Call</th>
                                <td>
                                    <label class="ihp-switch">
                                        <input type="checkbox" name="ihpcall_order_enabled" value="1" <?php checked($order_enabled, 1); ?>>
                                        <span class="ihp-slider"></span>
                                    </label>
                                    <span style="margin-left: 8px;">Enable automated voice calls for WooCommerce orders</span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Trigger Order Statuses</th>
                                <td>
                                    <?php
                                    $all_statuses = [
                                        'pending'    => 'Pending payment',
                                        'processing' => 'Processing (Recommended)',
                                        'on-hold'    => 'On hold',
                                        'completed'  => 'Completed'
                                    ];
                                    foreach ($all_statuses as $st_key => $st_label):
                                        $checked = in_array($st_key, $trigger_statuses, true);
                                    ?>
                                        <label style="display: block; margin-bottom: 6px;">
                                            <input type="checkbox" name="ihpcall_trigger_statuses[]" value="<?php echo esc_attr($st_key); ?>" <?php checked($checked); ?>>
                                            <?php echo esc_html($st_label); ?>
                                        </label>
                                    <?php endforeach; ?>
                                    <p class="description">Selecting <code>Processing</code> is recommended for standard store workflows.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_order_status_on_answered">Update Status on Answered</label></th>
                                <td>
                                    <select name="ihpcall_order_status_on_answered" id="ihpcall_order_status_on_answered" class="regular-text">
                                        <option value="" <?php selected($status_on_answered, ''); ?>>-- Do Not Change Status (Disabled) --</option>
                                        <?php
                                        $all_wc_statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : [
                                            'wc-processing' => 'Processing',
                                            'wc-completed'  => 'Completed',
                                            'wc-on-hold'    => 'On hold',
                                            'wc-pending'    => 'Pending payment'
                                        ];
                                        foreach ($all_wc_statuses as $st_slug => $st_title):
                                            $clean_slug = str_replace('wc-', '', $st_slug);
                                        ?>
                                            <option value="<?php echo esc_attr($clean_slug); ?>" <?php selected($status_on_answered, $clean_slug); ?>>
                                                Change to <?php echo esc_html($st_title); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description"><?php esc_html_e('Automatically update the WooCommerce order status to this designated status when the customer answers the call (e.g. transition from Pending or On-hold to Processing). Select "-- Do Not Change Status --" to leave order status unchanged.', 'ihp-call-voice-otp-for-woocommerce'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_persona">Voice Persona (Speaker)</label></th>
                                <td>
                                    <select name="ihpcall_persona" id="ihpcall_persona" class="regular-text">
                                        <optgroup label="🇧🇩 Bengali (বাংলা) Artists">
                                            <option value="bn-IN-TanishaaNeural" <?php selected($persona, 'bn-IN-TanishaaNeural'); ?>>১. তানিষা (নারী)</option>
                                            <option value="bn-BD-NabanitaNeural" <?php selected($persona, 'bn-BD-NabanitaNeural'); ?>>২. নবনিতা (নারী)</option>
                                            <option value="bn-BD-PradeepNeural" <?php selected($persona, 'bn-BD-PradeepNeural'); ?>>৩. প্রদীপ (পুরুষ)</option>
                                            <option value="bn-IN-BashkarNeural" <?php selected($persona, 'bn-IN-BashkarNeural'); ?>>৪. ভাস্কর (পুরুষ)</option>
                                            <option value="bn-BD-SagorNeural" <?php selected($persona, 'bn-BD-SagorNeural'); ?>>৫. সাগর (পুরুষ)</option>
                                        </optgroup>
                                        <optgroup label="🇺🇸 English (ইংরেজি)">
                                            <option value="en-US-JennyNeural" <?php selected($persona, 'en-US-JennyNeural'); ?>>৬. Jenny (Female)</option>
                                            <option value="en-US-GuyNeural" <?php selected($persona, 'en-US-GuyNeural'); ?>>৭. Guy (Male)</option>
                                        </optgroup>
                                        <optgroup label="🇮🇳 Hindi (হিন্দি)">
                                            <option value="hi-IN-SwaraNeural" <?php selected($persona, 'hi-IN-SwaraNeural'); ?>>৮. Swara (Female / महिला)</option>
                                        </optgroup>
                                    </select>
                                    <p class="description">Select the Neural AI voice model used to synthesize speech.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_speech_rate">Speech Rate</label></th>
                                <td>
                                    <select name="ihpcall_speech_rate" id="ihpcall_speech_rate" class="regular-text">
                                        <option value="default" <?php selected($speech_rate, 'default'); ?>>Normal Speed (Default)</option>
                                        <option value="slow" <?php selected($speech_rate, 'slow'); ?>>Slow Speed</option>
                                        <option value="fast" <?php selected($speech_rate, 'fast'); ?>>Fast Speed</option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_speech_template">Voice Message Template</label></th>
                                <td>
                                    <div class="ihp-shortcode-buttons" style="margin-bottom: 8px;">
                                        <span style="font-weight: 600; margin-right: 6px;">Insert shortcode tags:</span>
                                        <button type="button" class="button button-small ihp-tag-btn" data-tag="{customer_name}">{customer_name}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-tag="{order_id}">{order_id}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-tag="{order_total}">{order_total}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-tag="{store_name}">{store_name}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-tag="{items_list}">{items_list}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-tag="{payment_method}">{payment_method}</button>
                                    </div>
                                    <textarea name="ihpcall_speech_template" id="ihpcall_speech_template" rows="5" class="large-text"><?php echo esc_textarea($template); ?></textarea>
                                    <p class="description">You can write in English or Bangla. Dynamic tags inside curly brackets will be automatically replaced with live order details.</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- TAB: ADMIN NOTIFICATION -->
                <div class="ihp-tab-content" id="tab-admin">
                    <div class="ihp-card">
                        <h3><?php esc_html_e('Admin Order Call Notifications', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                        <p class="description"><?php esc_html_e('Automatically dispatch an instant voice call to one or more store administrator phone numbers whenever a new customer order is placed or reaches a designated status.', 'ihp-call-voice-otp-for-woocommerce'); ?></p>

                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e('Enable Admin Call', 'ihp-call-voice-otp-for-woocommerce'); ?></th>
                                <td>
                                    <label class="ihp-switch">
                                        <input type="checkbox" name="ihpcall_admin_enabled" value="1" <?php checked($admin_enabled, 1); ?>>
                                        <span class="ihp-slider"></span>
                                    </label>
                                    <span style="margin-left: 8px;"><?php esc_html_e('Send automated voice call alert to store administrator(s) on new orders', 'ihp-call-voice-otp-for-woocommerce'); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_admin_phones"><?php esc_html_e('Admin Mobile Number(s)', 'ihp-call-voice-otp-for-woocommerce'); ?></label></th>
                                <td>
                                    <textarea name="ihpcall_admin_phones" id="ihpcall_admin_phones" rows="3" class="large-text" placeholder="01970777247, 01712345678"><?php echo esc_textarea($admin_phones); ?></textarea>
                                    <p class="description">
                                        <?php esc_html_e('Provide one or more 11-digit mobile phone numbers. Separate multiple numbers with commas (,) or newlines (e.g. 01970777247, 01712345678). An automated call will be dispatched to each number.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Trigger Order Statuses', 'ihp-call-voice-otp-for-woocommerce'); ?></th>
                                <td>
                                    <?php
                                    $all_admin_statuses = [
                                        'pending'    => 'Pending payment',
                                        'processing' => 'Processing (Recommended)',
                                        'on-hold'    => 'On hold',
                                        'completed'  => 'Completed'
                                    ];
                                    foreach ($all_admin_statuses as $st_key => $st_label):
                                        $checked = in_array($st_key, $admin_trigger_statuses, true);
                                    ?>
                                        <label style="display: block; margin-bottom: 6px;">
                                            <input type="checkbox" name="ihpcall_admin_trigger_statuses[]" value="<?php echo esc_attr($st_key); ?>" <?php checked($checked); ?>>
                                            <?php echo esc_html($st_label); ?>
                                        </label>
                                    <?php endforeach; ?>
                                    <p class="description"><?php esc_html_e('Select which WooCommerce order statuses trigger an admin voice notification call.', 'ihp-call-voice-otp-for-woocommerce'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_admin_persona"><?php esc_html_e('Voice Persona (Speaker)', 'ihp-call-voice-otp-for-woocommerce'); ?></label></th>
                                <td>
                                    <select name="ihpcall_admin_persona" id="ihpcall_admin_persona" class="regular-text">
                                        <optgroup label="🇧🇩 Bengali (বাংলা) Artists">
                                            <option value="bn-BD-NabanitaNeural" <?php selected($admin_persona, 'bn-BD-NabanitaNeural'); ?>>২. নবনিতা (নারী)</option>
                                            <option value="bn-IN-TanishaaNeural" <?php selected($admin_persona, 'bn-IN-TanishaaNeural'); ?>>১. তানিষা (নারী)</option>
                                            <option value="bn-BD-PradeepNeural" <?php selected($admin_persona, 'bn-BD-PradeepNeural'); ?>>৩. প্রদীপ (পুরুষ)</option>
                                            <option value="bn-IN-BashkarNeural" <?php selected($admin_persona, 'bn-IN-BashkarNeural'); ?>>৪. ভাস্কর (পুরুষ)</option>
                                            <option value="bn-BD-SagorNeural" <?php selected($admin_persona, 'bn-BD-SagorNeural'); ?>>৫. সাগর (পুরুষ)</option>
                                        </optgroup>
                                        <optgroup label="🇺🇸 English (ইংরেজি)">
                                            <option value="en-US-JennyNeural" <?php selected($admin_persona, 'en-US-JennyNeural'); ?>>৬. Jenny (Female)</option>
                                            <option value="en-US-GuyNeural" <?php selected($admin_persona, 'en-US-GuyNeural'); ?>>৭. Guy (Male)</option>
                                        </optgroup>
                                        <optgroup label="🇮🇳 Hindi (হিন্দি)">
                                            <option value="hi-IN-SwaraNeural" <?php selected($admin_persona, 'hi-IN-SwaraNeural'); ?>>৮. Swara (Female / महिला)</option>
                                        </optgroup>
                                    </select>
                                    <p class="description"><?php esc_html_e('Select the Neural AI voice model used for admin notification calls.', 'ihp-call-voice-otp-for-woocommerce'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_admin_speech_rate"><?php esc_html_e('Speech Rate', 'ihp-call-voice-otp-for-woocommerce'); ?></label></th>
                                <td>
                                    <select name="ihpcall_admin_speech_rate" id="ihpcall_admin_speech_rate" class="regular-text">
                                        <option value="default" <?php selected($admin_speech_rate, 'default'); ?>>Normal Speed (Default)</option>
                                        <option value="slow" <?php selected($admin_speech_rate, 'slow'); ?>>Slow Speed</option>
                                        <option value="fast" <?php selected($admin_speech_rate, 'fast'); ?>>Fast Speed</option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_admin_speech_template"><?php esc_html_e('Admin Voice Message Template', 'ihp-call-voice-otp-for-woocommerce'); ?></label></th>
                                <td>
                                    <div class="ihp-shortcode-buttons" style="margin-bottom: 8px;">
                                        <span style="font-weight: 600; margin-right: 6px;"><?php esc_html_e('Insert shortcode tags:', 'ihp-call-voice-otp-for-woocommerce'); ?></span>
                                        <button type="button" class="button button-small ihp-tag-btn" data-target="ihpcall_admin_speech_template" data-tag="{customer_name}">{customer_name}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-target="ihpcall_admin_speech_template" data-tag="{order_id}">{order_id}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-target="ihpcall_admin_speech_template" data-tag="{order_total}">{order_total}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-target="ihpcall_admin_speech_template" data-tag="{store_name}">{store_name}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-target="ihpcall_admin_speech_template" data-tag="{items_list}">{items_list}</button>
                                        <button type="button" class="button button-small ihp-tag-btn" data-target="ihpcall_admin_speech_template" data-tag="{payment_method}">{payment_method}</button>
                                    </div>
                                    <textarea name="ihpcall_admin_speech_template" id="ihpcall_admin_speech_template" rows="5" class="large-text"><?php echo esc_textarea($admin_template); ?></textarea>
                                    <p class="description"><?php esc_html_e('Voice script synthesized and spoken to the administrator. Dynamic shortcode tags will automatically be replaced with live order details.', 'ihp-call-voice-otp-for-woocommerce'); ?></p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- TAB 3: VOICE OTP -->
                <div class="ihp-tab-content" id="tab-otp">
                    <div class="ihp-card">
                        <h3>Cash on Delivery (COD) Voice OTP Verification</h3>
                        <p class="description">Eliminate fake and malicious orders by verifying the customer's phone number via an automated Voice OTP call during checkout.</p>

                        <table class="form-table">
                            <tr>
                                <th scope="row">Enable Voice OTP</th>
                                <td>
                                    <label class="ihp-switch">
                                        <input type="checkbox" name="ihpcall_otp_enabled" value="1" <?php checked($otp_enabled, 1); ?>>
                                        <span class="ihp-slider"></span>
                                    </label>
                                    <span style="margin-left: 8px;">Enforce Voice OTP verification on the checkout page</span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Applicable Payment Methods</th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="ihpcall_otp_cod_only" value="1" <?php checked($otp_cod_only, 1); ?>>
                                        Apply to Cash on Delivery (COD) orders only
                                    </label>
                                    <p class="description">Recommended. Online gateway payments (bKash/Cards) already have bank-level verification.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_otp_length">OTP Code Length</label></th>
                                <td>
                                    <select name="ihpcall_otp_length" id="ihpcall_otp_length" class="regular-text">
                                        <option value="4" <?php selected($otp_length, 4); ?>>4-Digit OTP (Fast & Simple - Recommended)</option>
                                        <option value="6" <?php selected($otp_length, 6); ?>>6-Digit OTP</option>
                                    </select>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- TAB 4: TEST CALL -->
                <div class="ihp-tab-content" id="tab-test">
                    <div class="ihp-card">
                        <h3>Send Live Test Call</h3>
                        <p class="description">Send a test call to your mobile number to verify voice synthesis, persona clarity, and PBX trunk connectivity.</p>

                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="ihpcall_test_phone">Mobile Number</label></th>
                                <td>
                                    <input type="text" id="ihpcall_test_phone" class="regular-text" placeholder="01970777247">
                                    <p class="description">Provide an active 11-digit mobile number.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ihpcall_test_text">Voice Message Script</label></th>
                                <td>
                                    <textarea id="ihpcall_test_text" rows="3" class="large-text">Hello. This is a successful test call from the IHP Call plugin. Thank you.</textarea>
                                </td>
                            </tr>
                            <tr>
                                <th></th>
                                <td>
                                    <button type="button" class="button button-primary" id="ihp-btn-send-test-call">
                                        <span class="dashicons dashicons-phone"></span> Send Test Call Now
                                    </button>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=ihp-call-logs')); ?>" class="button button-secondary" style="margin-left: 8px;">
                                        <span class="dashicons dashicons-list-view" style="vertical-align: text-top; margin-top: -1px;"></span> Call Logs
                                    </a>
                                    <div id="ihp-test-call-feedback" style="margin-top: 10px;"></div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div style="margin-top: 20px;">
                    <input type="submit" name="ihpcall_save_settings" class="button button-primary button-hero" value="Save Settings">
                </div>
            </form>
        </div>
        <?php
    }

    /**
     * Render Call Logs Page
     */
    public function render_logs_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination and search filters on admin logs page.
        $paged = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination limit on admin logs page.
        $limit = isset($_GET['limit']) ? max(10, min(100, absint(wp_unslash($_GET['limit'])))) : 25;
        $offset = ($paged - 1) * $limit;

        $filters = [
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search filter on admin logs page.
            'search'    => sanitize_text_field(wp_unslash($_GET['s'] ?? '')),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only call type filter on admin logs page.
            'call_type' => sanitize_text_field(wp_unslash($_GET['call_type'] ?? '')),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status filter on admin logs page.
            'status'    => sanitize_text_field(wp_unslash($_GET['status'] ?? ''))
        ];

        // Automatically sync pending in-progress calls with live PBX server
        IHPCall_Logger::sync_pending_calls(15);

        $logs = IHPCall_Logger::get_logs($limit, $offset, $filters);
        $total = IHPCall_Logger::get_total_count($filters);
        $total_pages = ceil($total / $limit);
        $stats = IHPCall_Logger::get_summary_stats();

        $start_item = $total > 0 ? ($offset + 1) : 0;
        $end_item = min($offset + $limit, $total);
        ?>
        <div class="wrap ihp-call-wrap ihp-logs-wrap">
            <!-- Header -->
            <div class="ihp-header">
                <div class="ihp-header-left">
                    <h1><span class="dashicons dashicons-list-view"></span> IHP Call — Logs & History</h1>
                    <p class="ihp-subtitle">Complete real-time audit history of all voice calls dispatched from your store</p>
                </div>
                <div class="ihp-header-right">
                    <button type="button" id="ihp-btn-refresh-logs" class="button button-secondary">
                        <span class="dashicons dashicons-update"></span> Refresh Logs
                    </button>
                </div>
            </div>

            <!-- Stats Metric Cards -->
            <div class="ihp-stats-grid">
                <div class="ihp-stat-box stat-total">
                    <div class="ihp-stat-icon"><span class="dashicons dashicons-phone"></span></div>
                    <div class="ihp-stat-content">
                        <span class="ihp-stat-value"><?php echo number_format($stats['total']); ?></span>
                        <span class="ihp-stat-label">Total Calls</span>
                    </div>
                </div>

                <div class="ihp-stat-box stat-orders">
                    <div class="ihp-stat-icon"><span class="dashicons dashicons-cart"></span></div>
                    <div class="ihp-stat-content">
                        <span class="ihp-stat-value"><?php echo number_format($stats['order_confirm']); ?></span>
                        <span class="ihp-stat-label">Order Confirmations</span>
                    </div>
                </div>

                <div class="ihp-stat-box stat-otp">
                    <div class="ihp-stat-icon"><span class="dashicons dashicons-shield"></span></div>
                    <div class="ihp-stat-content">
                        <span class="ihp-stat-value"><?php echo number_format($stats['voice_otp']); ?></span>
                        <span class="ihp-stat-label">Voice OTPs</span>
                    </div>
                </div>

                <div class="ihp-stat-box stat-answered">
                    <div class="ihp-stat-icon"><span class="dashicons dashicons-yes-alt"></span></div>
                    <div class="ihp-stat-content">
                        <span class="ihp-stat-value"><?php echo number_format($stats['answered'] ?: $stats['total']); ?></span>
                        <span class="ihp-stat-label">Delivered / Handled</span>
                    </div>
                </div>
            </div>

            <!-- Filter & Search Bar -->
            <div class="ihp-filter-card">
                <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="ihp-filter-form">
                    <input type="hidden" name="page" value="ihp-call-logs">
                    
                    <div class="ihp-filter-group search-input">
                        <span class="dashicons dashicons-search search-icon"></span>
                        <input type="search" name="s" value="<?php echo esc_attr($filters['search']); ?>" placeholder="Search by phone, order ID, or caller ID..." class="regular-text">
                    </div>

                    <div class="ihp-filter-group">
                        <select name="call_type" class="ihp-select-filter">
                            <option value="">All Call Types</option>
                            <option value="order_confirmation" <?php selected($filters['call_type'], 'order_confirmation'); ?>>Order Confirmation</option>
                            <option value="admin_notification" <?php selected($filters['call_type'], 'admin_notification'); ?>>Admin Alert</option>
                            <option value="voice_otp" <?php selected($filters['call_type'], 'voice_otp'); ?>>Voice OTP</option>
                            <option value="test_call" <?php selected($filters['call_type'], 'test_call'); ?>>Test Call</option>
                        </select>
                    </div>

                    <div class="ihp-filter-group">
                        <select name="status" class="ihp-select-filter">
                            <option value="">All Statuses</option>
                            <option value="calling" <?php selected($filters['status'], 'calling'); ?>>Calling / In Progress</option>
                            <option value="answered" <?php selected($filters['status'], 'answered'); ?>>Answered</option>
                            <option value="failed" <?php selected($filters['status'], 'failed'); ?>>Failed</option>
                        </select>
                    </div>

                    <div class="ihp-filter-group">
                        <select name="limit" class="ihp-select-filter" title="Rows per page">
                            <option value="25" <?php selected($limit, 25); ?>>25 per page</option>
                            <option value="50" <?php selected($limit, 50); ?>>50 per page</option>
                            <option value="100" <?php selected($limit, 100); ?>>100 per page</option>
                        </select>
                    </div>

                    <div class="ihp-filter-actions">
                        <button type="submit" class="button button-primary">Filter</button>
                        <?php if (!empty($filters['search']) || !empty($filters['call_type']) || !empty($filters['status'])): ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=ihp-call-logs')); ?>" class="button button-secondary">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Call Logs Table / Mobile Card View -->
            <div class="ihp-card ihp-logs-card">
                <table class="ihp-logs-table">
                    <thead>
                        <tr>
                            <th width="65">ID</th>
                            <th width="110">Order</th>
                            <th width="150">Call Type</th>
                            <th width="150">Recipient</th>
                            <th width="140">Caller ID</th>
                            <th width="120">Status</th>
                            <th>Date & Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="7" class="ihp-no-records">
                                    <span class="dashicons dashicons-info-outline"></span>
                                    <p>No voice calls found matching your criteria.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td data-colname="ID">
                                        <span class="ihp-log-id">#<?php echo esc_html($log['id']); ?></span>
                                    </td>
                                    <td data-colname="Order">
                                        <?php if (!empty($log['order_id'])): ?>
                                            <a href="<?php echo esc_url(admin_url('post.php?post=' . $log['order_id'] . '&action=edit')); ?>" class="ihp-order-link" target="_blank">
                                                <span class="dashicons dashicons-cart"></span> #<?php echo esc_html($log['order_id']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="ihp-text-muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-colname="Call Type">
                                        <span class="ihp-call-type-badge <?php echo esc_attr($log['call_type']); ?>">
                                            <?php 
                                             $types = [
                                                'order_confirmation' => 'Order Confirm',
                                                'admin_notification' => 'Admin Alert',
                                                'voice_otp' => 'Voice OTP',
                                                'test_call' => 'Test Call'
                                            ];
                                            echo esc_html($types[$log['call_type']] ?? $log['call_type']); 
                                            ?>
                                        </span>
                                    </td>
                                    <td data-colname="Recipient">
                                        <span class="ihp-phone-pill">
                                            <span class="dashicons dashicons-phone"></span>
                                            <code><?php echo esc_html($log['phone_number']); ?></code>
                                        </span>
                                    </td>
                                    <td data-colname="Caller ID">
                                        <code><?php echo esc_html($log['caller_id'] ?: 'Auto'); ?></code>
                                    </td>
                                    <td data-colname="Status">
                                        <span class="ihp-status-pill <?php echo esc_attr($log['status']); ?>">
                                            <span class="status-dot"></span>
                                            <?php echo esc_html(ucfirst($log['status'])); ?>
                                        </span>
                                    </td>
                                    <td data-colname="Date & Time" class="ihp-date-col">
                                        <div class="ihp-time-cell">
                                            <span><?php echo esc_html(gmdate('d M Y', strtotime($log['created_at']))); ?></span>
                                            <small><?php echo esc_html(gmdate('h:i A', strtotime($log['created_at']))); ?></small>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <div class="ihp-pagination-footer">
                    <div class="ihp-total-counter">
                        Showing <strong><?php echo esc_html($start_item); ?>&ndash;<?php echo esc_html($end_item); ?></strong> of <strong><?php echo number_format($total); ?></strong> calls (Page <?php echo esc_html($paged); ?> of <?php echo esc_html(max(1, $total_pages)); ?>)
                    </div>
                    <?php if ($total_pages > 1): ?>
                        <div class="ihp-pagination-links">
                            <?php
                            echo wp_kses_post(paginate_links([
                                'base'      => add_query_arg('paged', '%#%'),
                                'format'    => '',
                                'prev_text' => '&laquo; Prev',
                                'next_text' => 'Next &raquo;',
                                'mid_size'  => 2,
                                'end_size'  => 1,
                                'total'     => $total_pages,
                                'current'   => $paged
                            ]));
                            ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render Guides & Tutorials Page
     */
    public function render_guides_page() {
        ?>
        <div class="wrap ihp-call-wrap">
            <div class="ihp-header">
                <div>
                    <h1>
                        <span class="dashicons dashicons-book-alt" style="color: #0284c7; font-size: 26px; width: 26px; height: 26px;"></span>
                        <?php esc_html_e('IHP Call — Guides & Documentation', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </h1>
                    <p class="ihp-subtitle"><?php esc_html_e('Comprehensive setup guides, template shortcodes, order automation workflows, and troubleshooting tips.', 'ihp-call-voice-otp-for-woocommerce'); ?></p>
                </div>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ihp-call')); ?>" class="button button-primary">
                        <span class="dashicons dashicons-admin-generic" style="vertical-align: text-top; margin-top: -1px;"></span> <?php esc_html_e('Settings', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ihp-call-logs')); ?>" class="button button-secondary">
                        <span class="dashicons dashicons-list-view" style="vertical-align: text-top; margin-top: -1px;"></span> <?php esc_html_e('Call Logs', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </a>
                    <a href="https://call.ihp.bd/" target="_blank" class="button button-secondary">
                        <span class="dashicons dashicons-external" style="vertical-align: text-top; margin-top: -1px;"></span> <?php esc_html_e('IHP Portal', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </a>
                    <span class="ihp-badge-version">v<?php echo esc_html(IHPCALL_VERSION); ?></span>
                </div>
            </div>

            <!-- Hero Banner -->
            <div class="ihp-guide-hero">
                <h2>
                    <span class="dashicons dashicons-welcome-learn-more" style="font-size: 28px; width: 28px; height: 28px;"></span>
                    <?php esc_html_e('Automate Voice Order Confirmations & OTP Verification for WooCommerce', 'ihp-call-voice-otp-for-woocommerce'); ?>
                </h2>
                <p>
                    <?php esc_html_e('IHP Call bridges WooCommerce with intelligent enterprise telecom infrastructure. Instantly notify customers of order placements, alert store managers over phone calls, verify COD shoppers using real-time Voice OTP, and automatically update order statuses as soon as calls are answered.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                </p>
            </div>

            <!-- Guides Grid 1: Quick Start & Customer Order Confirmation -->
            <div class="ihp-guide-grid">
                <!-- Card 1: Quick Start Setup -->
                <div class="ihp-guide-card">
                    <div class="ihp-guide-card-header">
                        <div class="ihp-guide-icon-badge blue">
                            <span class="dashicons dashicons-controls-play"></span>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Quick Start Setup Guide', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                            <small style="color: #64748b;"><?php esc_html_e('Connect your store in 4 easy steps', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                        </div>
                    </div>
                    <ul class="ihp-step-list">
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Get Your REST API Key:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Log in to your account at', 'ihp-call-voice-otp-for-woocommerce'); ?> <a href="https://call.ihp.bd/user/api.php" target="_blank" style="text-decoration: underline;">call.ihp.bd</a> <?php esc_html_e('and copy your secret API Key from the API Management tab.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Save Key in Plugin Settings:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Navigate to', 'ihp-call-voice-otp-for-woocommerce'); ?> <strong><?php esc_html_e('IHP Call > Settings', 'ihp-call-voice-otp-for-woocommerce'); ?></strong>. <?php esc_html_e('Paste your API Key in the API Configuration card and click Save Settings.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Verify Telephony Connection:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Click "Test & Verify Connection" to confirm live connectivity, current balance, and assigned PBX trunk type (Dedicated or Global Trunk).', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Dispatch a Live Test Call:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Switch to the Live Test Call tab, enter your active mobile phone number, and click "Send Test Call Now" to verify speech audio clarity.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                    </ul>
                </div>

                <!-- Card 2: Order Confirmation Setup -->
                <div class="ihp-guide-card">
                    <div class="ihp-guide-card-header">
                        <div class="ihp-guide-icon-badge green">
                            <span class="dashicons dashicons-cart"></span>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Customer Order Confirmation Calls', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                            <small style="color: #64748b;"><?php esc_html_e('Automated outbound notifications', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                        </div>
                    </div>
                    <p style="font-size: 13.5px; color: #475569; margin-top: 0; line-height: 1.55;">
                        <?php esc_html_e('As soon as an order is created or reaches a designated status, an automated outbound call is synthesized and placed to the customer:', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </p>
                    <ul class="ihp-step-list">
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Trigger Order Statuses:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Select which order statuses automatically dispatch calls (e.g., Processing or Pending payment). Selecting Processing is recommended.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Voice Persona & Speed:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Choose female voice Nabanita or male voice Pradeep for natural neural speech synthesis, along with custom playback speed.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Zero Checkout Latency (Asynchronous):', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Calls are enqueued in the WooCommerce Action Scheduler background queue, guaranteeing instant checkout page completion without delays.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Manual One-Click Re-Dial:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('If a customer missed the initial call, store managers can trigger an instant re-dial directly from the WooCommerce Order details sidebar.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Guides Grid 2: New Features (Auto Status on Answered & Admin Notifications) -->
            <div class="ihp-guide-grid">
                <!-- Card 3: Auto Status Update on Answered -->
                <div class="ihp-guide-card">
                    <div class="ihp-guide-card-header">
                        <div class="ihp-guide-icon-badge purple">
                            <span class="dashicons dashicons-update"></span>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Auto Status Update on Call Answered', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                            <small style="color: #64748b;"><?php esc_html_e('Automate order progression upon pickup', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                        </div>
                    </div>
                    <p style="font-size: 13.5px; color: #475569; margin-top: 0; line-height: 1.55;">
                        <?php esc_html_e('Automatically transition the WooCommerce order status as soon as the recipient picks up and answers the phone call:', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </p>
                    <ul class="ihp-step-list">
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Configurable Target Status:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Under "Order Confirmation Calls", set "Update Status on Answered" to any registered status (such as Processing, Completed, or On hold).', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Real-Time Call Log Detection:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('When Call Logs sync and identify that the customer answered the call, the WooCommerce order automatically updates to the target status.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Audit Trail Order Notes:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('A timestamped note is appended to the order details recording the answered status and total call duration in seconds.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Live Order Meta Box Badge:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('The order edit screen displays a real-time badge (e.g. "✓ Answered (15s)" or "Calling / In progress") for instant visibility.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                    </ul>
                </div>

                <!-- Card 4: Admin Notifications -->
                <div class="ihp-guide-card">
                    <div class="ihp-guide-card-header">
                        <div class="ihp-guide-icon-badge amber">
                            <span class="dashicons dashicons-businessman"></span>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Admin Multi-Phone Call Alerts', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                            <small style="color: #64748b;"><?php esc_html_e('Never miss a high-value customer order', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                        </div>
                    </div>
                    <p style="font-size: 13.5px; color: #475569; margin-top: 0; line-height: 1.55;">
                        <?php esc_html_e('Alert store owners and warehouse fulfillment teams via automated telephone calls whenever a customer places an order:', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </p>
                    <ul class="ihp-step-list">
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Multiple Admin Phone Support:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Enter one or more 11-digit mobile phone numbers separated by commas or newlines. Each configured manager will receive an alert call.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Independent Admin Voice Script:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Customize a dedicated admin voice message template including order ID, customer name, total amount, and purchased items list.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Dedicated Call Log Badge:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Admin alert calls are recorded in Call Logs with an "Admin Alert" badge for clear separation from customer calls.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Separate Voice Persona & Speed:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Configure unique voice persona and playback speed specifically for admin notification calls.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Guides Grid 3: COD Voice OTP & Video Walkthrough -->
            <div class="ihp-guide-grid">
                <!-- Card 5: COD Voice OTP -->
                <div class="ihp-guide-card">
                    <div class="ihp-guide-card-header">
                        <div class="ihp-guide-icon-badge green">
                            <span class="dashicons dashicons-shield"></span>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Cash on Delivery (COD) Voice OTP', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                            <small style="color: #64748b;"><?php esc_html_e('Prevent fake orders & return shipping losses', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                        </div>
                    </div>
                    <p style="font-size: 13.5px; color: #475569; margin-top: 0; line-height: 1.55;">
                        <?php esc_html_e('Eliminate courier return costs by verifying customer phone numbers with automated Voice OTP before orders are confirmed:', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </p>
                    <ul class="ihp-step-list">
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Enforce on Checkout Page:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Enable Voice OTP in the plugin settings. A verification button and popup code dialog are rendered on the WooCommerce checkout screen.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Flexible OTP Length (4 or 6 Digits):', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Choose between 4-digit (recommended for highest customer conversion) or 6-digit one-time password security codes.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('High-Priority Telephony Trunk:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('Voice OTP calls are prioritized through ultra-low-latency telephony channels to ensure instant ringing within 3 to 5 seconds.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                        <li class="ihp-step-item">
                            <strong><?php esc_html_e('Clear Spoken Code:', 'ihp-call-voice-otp-for-woocommerce'); ?></strong><br>
                            <?php esc_html_e('The synthesized voice recites each digit clearly twice, ensuring customers with any phone model easily hear their verification code.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </li>
                    </ul>
                </div>

                <!-- Card 6: Video Walkthroughs -->
                <div class="ihp-guide-card">
                    <div class="ihp-guide-card-header">
                        <div class="ihp-guide-icon-badge blue">
                            <span class="dashicons dashicons-video-alt3"></span>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Video Tutorials & Visual Walkthroughs', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                            <small style="color: #64748b;"><?php esc_html_e('Step-by-step setup guides', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                        </div>
                    </div>
                    <p style="font-size: 13.5px; color: #475569; margin-top: 0; line-height: 1.55;">
                        <?php esc_html_e('Watch our comprehensive video walkthrough on configuring automated voice confirmations and voice OTP for WooCommerce:', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </p>

                    <div class="ihp-video-box">
                        <iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0" title="IHP Call Video Tutorial" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                    </div>

                    <div style="margin-top: 14px; display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 12px; color: #64748b;"><?php esc_html_e('Subscribe to our channel for new feature releases & updates', 'ihp-call-voice-otp-for-woocommerce'); ?></span>
                        <a href="https://call.ihp.bd/" target="_blank" class="button button-secondary" style="font-size: 12px;">
                            <span class="dashicons dashicons-video-alt2" style="vertical-align: text-top; margin-top: -1px;"></span> <?php esc_html_e('Watch More', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Shortcodes Reference Section -->
            <div class="ihp-guide-card" style="margin-bottom: 24px;">
                <div class="ihp-guide-card-header">
                    <div class="ihp-guide-icon-badge purple">
                        <span class="dashicons dashicons-editor-code"></span>
                    </div>
                    <div>
                        <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Voice Message Template Shortcodes Reference', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                        <small style="color: #64748b;"><?php esc_html_e('Available dynamic placeholders for Customer and Admin voice templates', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                    </div>
                </div>

                <div style="overflow-x: auto;">
                    <table class="ihp-shortcode-table">
                        <thead>
                            <tr>
                                <th style="width: 25%;"><?php esc_html_e('Shortcode Tag', 'ihp-call-voice-otp-for-woocommerce'); ?></th>
                                <th style="width: 35%;"><?php esc_html_e('Description & Data Source', 'ihp-call-voice-otp-for-woocommerce'); ?></th>
                                <th style="width: 40%;"><?php esc_html_e('Spoken Voice Output Example', 'ihp-call-voice-otp-for-woocommerce'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><code class="ihp-code-tag">{customer_name}</code></td>
                                <td><?php esc_html_e('Full billing customer first & last name', 'ihp-call-voice-otp-for-woocommerce'); ?></td>
                                <td>Rahim Ahmed</td>
                            </tr>
                            <tr>
                                <td><code class="ihp-code-tag">{order_id}</code></td>
                                <td><?php esc_html_e('WooCommerce order number', 'ihp-call-voice-otp-for-woocommerce'); ?></td>
                                <td>1042</td>
                            </tr>
                            <tr>
                                <td><code class="ihp-code-tag">{order_total}</code></td>
                                <td><?php esc_html_e('Rounded total order amount in currency (BDT)', 'ihp-call-voice-otp-for-woocommerce'); ?></td>
                                <td>1450</td>
                            </tr>
                            <tr>
                                <td><code class="ihp-code-tag">{store_name}</code></td>
                                <td><?php esc_html_e('Your store or website name from WordPress settings', 'ihp-call-voice-otp-for-woocommerce'); ?></td>
                                <td>My Fashion Shop</td>
                            </tr>
                            <tr>
                                <td><code class="ihp-code-tag">{items_list}</code></td>
                                <td><?php esc_html_e('Comma-separated names of purchased items (up to 3 items)', 'ihp-call-voice-otp-for-woocommerce'); ?></td>
                                <td>Cotton Shirt, Slim Jeans</td>
                            </tr>
                            <tr>
                                <td><code class="ihp-code-tag">{payment_method}</code></td>
                                <td><?php esc_html_e('Payment gateway title (e.g. Cash on Delivery)', 'ihp-call-voice-otp-for-woocommerce'); ?></td>
                                <td>Cash on Delivery</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h4 style="margin: 20px 0 8px; font-size: 14px; color: #0f172a;"><?php esc_html_e('Sample Customer Script Template (Bangla Spoken):', 'ihp-call-voice-otp-for-woocommerce'); ?></h4>
                <div class="ihp-sample-box">
                    <em>"আসসালামু আলাইকুম {customer_name}। {store_name}-এ আপনার অর্ডারটি সফলভাবে গৃহীত হয়েছে। আপনার অর্ডার নম্বর {order_id}, এবং সর্বমোট মূল্য {order_total} টাকা। শীঘ্রই আমাদের প্রতিনিধি পণ্য ডেলিভারির জন্য আপনার সাথে যোগাযোগ করবেন। {store_name}-এর সাথে থাকার জন্য ধন্যবাদ।"</em>
                </div>

                <h4 style="margin: 16px 0 8px; font-size: 14px; color: #0f172a;"><?php esc_html_e('Sample Admin Script Template (Bangla Spoken):', 'ihp-call-voice-otp-for-woocommerce'); ?></h4>
                <div class="ihp-sample-box" style="border-left-color: #d97706;">
                    <em>"মনোযোগ দিন। আপনার {store_name} ওয়েবসাইটে একটি নতুন অর্ডার প্লেস করা হয়েছে। অর্ডারের নাম্বার {order_id}, মোট মূল্য {order_total} টাকা, গ্রাহকের নাম {customer_name}। অনুগ্রহ করে অ্যাডমিন প্যানেল চেক করুন। ধন্যবাদ।"</em>
                </div>
            </div>

            <!-- FAQs & Troubleshooting Accordion -->
            <div class="ihp-guide-card" style="margin-bottom: 24px;">
                <div class="ihp-guide-card-header">
                    <div class="ihp-guide-icon-badge blue">
                        <span class="dashicons dashicons-editor-help"></span>
                    </div>
                    <div>
                        <h3 style="margin: 0; font-size: 16px; color: #0f172a;"><?php esc_html_e('Frequently Asked Questions & Troubleshooting', 'ihp-call-voice-otp-for-woocommerce'); ?></h3>
                        <small style="color: #64748b;"><?php esc_html_e('Quick answers to common questions', 'ihp-call-voice-otp-for-woocommerce'); ?></small>
                    </div>
                </div>

                <div class="ihp-faq-list">
                    <details open>
                        <summary><?php esc_html_e('1. What should I check if a test call or order call does not ring?', 'ihp-call-voice-otp-for-woocommerce'); ?></summary>
                        <p>
                            <?php esc_html_e('First, go to IHP Call > Settings and click "Test & Verify Connection". Verify that your account is connected and holds sufficient BDT balance. Ensure the recipient number is a valid 11-digit Bangladeshi mobile number (e.g. 017XXXXXXXX or 019XXXXXXXX).', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </p>
                    </details>

                    <details>
                        <summary><?php esc_html_e('2. Does the system automatically retry if the customer misses the call?', 'ihp-call-voice-otp-for-woocommerce'); ?></summary>
                        <p>
                            <?php esc_html_e('Yes, the IHP telephony backend features built-in server-side auto-retry capabilities. Additionally, store administrators can click "Resend Voice Call" directly from the WooCommerce Order details sidebar to trigger an immediate manual re-dial.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </p>
                    </details>

                    <details>
                        <summary><?php esc_html_e('3. How do I recharge my voice credits and view pulse rates?', 'ihp-call-voice-otp-for-woocommerce'); ?></summary>
                        <p>
                            <?php esc_html_e('Log in to the', 'ihp-call-voice-otp-for-woocommerce'); ?> <a href="https://call.ihp.bd/user/" target="_blank">call.ihp.bd</a> <?php esc_html_e('client dashboard. You can instantly top up your balance using bKash, Nagad, cards, and mobile banking gateways.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </p>
                    </details>

                    <details>
                        <summary><?php esc_html_e('4. How do Call Logs update in real-time?', 'ihp-call-voice-otp-for-woocommerce'); ?></summary>
                        <p>
                            <?php esc_html_e('The Call Logs page automatically synchronizes with the telephony cluster on page load and continuously polls via background AJAX every 10 seconds. When calls are answered, their duration and cost are updated live.', 'ihp-call-voice-otp-for-woocommerce'); ?>
                        </p>
                    </details>
                </div>
            </div>

            <!-- Support Footer Card -->
            <div class="ihp-guide-card" style="background: #f8fafc; border-left: 5px solid #0284c7; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div>
                    <h4 style="margin: 0 0 4px; font-size: 15px; color: #0f172a;"><?php esc_html_e('Need Assistance or Custom Enterprise Setup?', 'ihp-call-voice-otp-for-woocommerce'); ?></h4>
                    <p style="margin: 0; font-size: 13px; color: #64748b;"><?php esc_html_e('Our dedicated telecom and WordPress engineering team is available 24/7 to assist you.', 'ihp-call-voice-otp-for-woocommerce'); ?></p>
                </div>
                <div style="display: flex; gap: 10px;">
                    <a href="https://call.ihp.bd/" target="_blank" class="button button-primary" style="background: #0284c7; border-color: #0284c7;">
                        <span class="dashicons dashicons-sos" style="vertical-align: text-top; margin-top: -1px;"></span> <?php esc_html_e('Helpdesk & Support', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ihp-call-logs')); ?>" class="button button-secondary">
                        <span class="dashicons dashicons-list-view" style="vertical-align: text-top; margin-top: -1px;"></span> <?php esc_html_e('View Call Logs', 'ihp-call-voice-otp-for-woocommerce'); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }
}
