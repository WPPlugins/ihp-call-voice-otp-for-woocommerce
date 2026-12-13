<?php
if (!defined('ABSPATH')) {
    exit;
}

class IHPCall_WooCommerce {

    public function __construct() {
        // Asynchronous Action Scheduler Hook
        add_action('ihpcall_async_order_voice_call', [$this, 'async_dispatch_order_voice_call'], 10, 1);
        add_action('ihpcall_async_check_call_status', [$this, 'async_check_order_call_status'], 10, 1);

        // Hook into order status changes
        add_action('woocommerce_order_status_changed', [$this, 'handle_order_status_change'], 20, 4);
        
        // Also hook into checkout order processed for immediate order placement
        add_action('woocommerce_checkout_order_processed', [$this, 'handle_checkout_order'], 20, 3);

        // Ensure background queue runner fires on Thank You page (especially on localhost / development)
        add_action('woocommerce_thankyou', [$this, 'handle_thankyou_page'], 10, 1);

        // Add custom meta box to Order Edit Screen
        add_action('add_meta_boxes', [$this, 'add_order_call_meta_box']);
    }

    /**
     * Check if voice call is enabled for orders
     */
    public function is_enabled() {
        return (bool)get_option('ihpcall_order_enabled', 1);
    }

    /**
     * Check if voice call is enabled for admin notifications
     */
    public function is_admin_enabled() {
        return (bool)get_option('ihpcall_admin_enabled', 0);
    }

    /**
     * Get allowed trigger order statuses
     */
    public function get_trigger_statuses() {
        $statuses = get_option('ihpcall_trigger_statuses', ['processing', 'pending']);
        return is_array($statuses) ? $statuses : ['processing', 'pending'];
    }

    /**
     * Handle checkout order completion (Instant / Non-blocking)
     */
    public function handle_checkout_order($order_id, $posted_data, $order) {
        if ((!$this->is_enabled() && !$this->is_admin_enabled()) || !$order) {
            return;
        }

        $current_status = $order->get_status();
        $trigger_statuses = $this->get_trigger_statuses();
        $admin_trigger_statuses = (array)get_option('ihpcall_admin_trigger_statuses', ['processing', 'pending']);

        if (
            ($this->is_enabled() && in_array($current_status, $trigger_statuses, true)) ||
            ($this->is_admin_enabled() && in_array($current_status, $admin_trigger_statuses, true))
        ) {
            $this->queue_order_voice_call($order_id);
        }
    }

    /**
     * Handle Order Status Changes (Instant / Non-blocking)
     */
    public function handle_order_status_change($order_id, $old_status, $new_status, $order) {
        if ((!$this->is_enabled() && !$this->is_admin_enabled()) || !$order) {
            return;
        }

        $trigger_statuses = $this->get_trigger_statuses();
        $admin_trigger_statuses = (array)get_option('ihpcall_admin_trigger_statuses', ['processing', 'pending']);

        if (
            ($this->is_enabled() && in_array($new_status, $trigger_statuses, true)) ||
            ($this->is_admin_enabled() && in_array($new_status, $admin_trigger_statuses, true))
        ) {
            $this->queue_order_voice_call($order_id);
        }
    }

    /**
     * Queue voice call asynchronously via Action Scheduler
     * Ensures ZERO latency / delay on the checkout Place Order button!
     */
    public function queue_order_voice_call($order_id) {
        if ((!$this->is_enabled() && !$this->is_admin_enabled()) || empty($order_id)) {
            return;
        }

        $order = ($order_id instanceof \WC_Order) ? $order_id : wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $actual_id = $order->get_id();

        // Prevent duplicate queuing
        if ($order->get_meta('_ihpcall_queued') === 'yes') {
            return;
        }

        // Mark as queued immediately to prevent multiple triggers in the same lifecycle
        $order->update_meta_data('_ihpcall_queued', 'yes');
        $order->save();

        // Enqueue in Action Scheduler (Standard WooCommerce Background Runner)
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('ihpcall_async_order_voice_call', ['order_id' => $actual_id], 'ihp-call-voice-otp-for-woocommerce');
        } elseif (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(time(), 'ihpcall_async_order_voice_call', ['order_id' => $actual_id], 'ihp-call-voice-otp-for-woocommerce');
        } else {
            wp_schedule_single_event(time(), 'ihpcall_async_order_voice_call', [$actual_id]);
        }
    }

    /**
     * Async Worker Handler: Dispatches the calls in the background
     */
    public function async_dispatch_order_voice_call($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // 1. Customer Confirmation Call
        if ($this->is_enabled()) {
            $current_status = $order->get_status();
            $trigger_statuses = $this->get_trigger_statuses();
            if (in_array($current_status, $trigger_statuses, true)) {
                $this->dispatch_order_voice_call($order);
            }
        }

        // 2. Admin Order Notification Call(s)
        if ($this->is_admin_enabled()) {
            $this->dispatch_admin_order_voice_calls($order);
        }
    }

    /**
     * Ensure queued calls are triggered on Thank You page (Localhost / development safety net)
     */
    public function handle_thankyou_page($order_id) {
        if (empty($order_id)) {
            return;
        }

        $order = wc_get_order($order_id);
        if ($order && $order->get_meta('_ihpcall_sent') !== 'yes') {
            // Trigger Action Scheduler queue runner immediately if waiting
            if (class_exists('ActionScheduler') && method_exists('ActionScheduler', 'runner')) {
                try {
                    ActionScheduler::runner()->run();
                } catch (\Throwable $e) {}
            }
        }
    }

    /**
     * Build Dynamic Speech Template
     */
    public function build_speech_text($order, $custom_template = '') {
        $template = !empty($custom_template) ? $custom_template : get_option('ihpcall_speech_template', '');
        if (empty($template)) {
            $template = "আসসালামু আলাইকুম {customer_name}। {store_name} থেকে আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে। আপনার অর্ডার নাম্বার {order_id}, এবং মোট মূল্য {order_total} টাকা। আপনার পার্সেলটি প্রস্তুত করা হচ্ছে। {store_name} এর সাথে থাকার জন্য ধন্যবাদ।";
        }

        $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        if (empty($customer_name)) {
            $customer_name = 'Valued Customer';
        }

        $order_id = $order->get_order_number();
        $order_total = (int)round($order->get_total());
        $store_name = get_bloginfo('name');
        $payment_method = $order->get_payment_method_title();

        // Items list
        $items_count = $order->get_item_count();
        $item_names = [];
        foreach ($order->get_items() as $item) {
            $item_names[] = $item->get_name();
        }
        $items_list = implode(', ', array_slice($item_names, 0, 3));
        if ($items_count > 3) {
            $items_list .= ' and more items';
        }

        $replacements = [
            '{customer_name}'  => $customer_name,
            '{order_id}'       => $order_id,
            '{order_total}'    => $order_total,
            '{store_name}'     => $store_name,
            '{items_list}'     => $items_list,
            '{payment_method}' => $payment_method
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * Dispatch Voice Call for Order
     */
    public function dispatch_order_voice_call($order) {
        $order_id = $order->get_id();

        // Prevent duplicate calls for this order
        if ($order->get_meta('_ihpcall_sent') === 'yes') {
            return false;
        }

        $phone = $order->get_billing_phone();
        $cleanPhone = IHPCall_API::normalize_phone($phone);

        if (!$cleanPhone) {
            $order->add_order_note('IHP Call: Unable to dispatch call due to invalid 11-digit phone number (' . esc_html($phone) . ').');
            return false;
        }

        $speech_text = $this->build_speech_text($order);
        $voice_persona = get_option('ihpcall_persona', 'bn-BD-NabanitaNeural');
        $speech_rate = get_option('ihpcall_speech_rate', 'default');

        $call_args = [
            'voice_persona' => $voice_persona,
            'speech_rate' => $speech_rate,
            'reference_id' => 'order_' . $order_id
        ];

        $result = IHPCall_API::send_voice_call($cleanPhone, $speech_text, $call_args);

        if (!empty($result['success'])) {
            $order->update_meta_data('_ihpcall_sent', 'yes');
            $order->update_meta_data('_ihpcall_id', $result['call_id'] ?? '');
            $order->update_meta_data('_ihp_campaign_id', $result['campaign_id'] ?? '');
            $order->update_meta_data('_ihp_caller_id', $result['caller_id'] ?? '');
            $order->update_meta_data('_ihpcall_time', current_time('mysql'));
            $order->save();

            $note = sprintf(
                'IHP Call: Automated voice call dispatched successfully.<br>Recipient: <b>%s</b><br>Caller ID: <b>%s</b> (%s)<br>Call ID: #%s',
                esc_html($cleanPhone),
                esc_html($result['caller_id'] ?? 'N/A'),
                !empty($result['is_dedicated']) ? 'Dedicated Trunk' : 'Global Trunk',
                esc_html($result['call_id'] ?? 'N/A')
            );
            $order->add_order_note($note);

            // Log to database
            IHPCall_Logger::log([
                'order_id'      => $order_id,
                'call_type'     => 'order_confirmation',
                'phone_number'  => $cleanPhone,
                'caller_id'     => $result['caller_id'] ?? '',
                'voice_call_id' => $result['call_id'] ?? null,
                'campaign_id'   => $result['campaign_id'] ?? null,
                'speech_text'   => $speech_text,
                'voice_persona' => $voice_persona,
                'status'        => 'calling'
            ]);

            // Schedule background check in 35 seconds to update order status when answered
            if (function_exists('as_schedule_single_action')) {
                as_schedule_single_action(time() + 35, 'ihpcall_async_check_call_status', ['order_id' => $order_id], 'ihp-call-voice-otp-for-woocommerce');
            } elseif (function_exists('wp_schedule_single_event')) {
                wp_schedule_single_event(time() + 35, 'ihpcall_async_check_call_status', [$order_id]);
            }

            return true;
        } else {
            $order->add_order_note('IHP Call error: ' . esc_html($result['message'] ?? 'Call dispatch failed'));
            
            IHPCall_Logger::log([
                'order_id'      => $order_id,
                'call_type'     => 'order_confirmation',
                'phone_number'  => $cleanPhone,
                'speech_text'   => $speech_text,
                'voice_persona' => $voice_persona,
                'status'        => 'failed',
                'error_message' => $result['message'] ?? 'Failed'
            ]);

            return false;
        }
    }

    /**
     * Dispatch Voice Call notifications to Store Admin(s)
     */
    public function dispatch_admin_order_voice_calls($order) {
        if (!$order || $order->get_meta('_ihp_admin_call_sent') === 'yes') {
            return false;
        }

        $current_status = $order->get_status();
        $admin_trigger_statuses = (array)get_option('ihpcall_admin_trigger_statuses', ['processing', 'pending']);
        if (!in_array($current_status, $admin_trigger_statuses, true)) {
            return false;
        }

        $raw_phones = get_option('ihpcall_admin_phones', '');
        if (empty(trim($raw_phones))) {
            return false;
        }

        // Parse multiple numbers separated by comma, newline, semicolon, or slash
        $split = preg_split('/[\r\n,;\/]+/', $raw_phones);
        $admin_phones = [];
        foreach ($split as $num) {
            $num = trim($num);
            if (!empty($num)) {
                $clean = IHPCall_API::normalize_phone($num);
                if ($clean && !in_array($clean, $admin_phones, true)) {
                    $admin_phones[] = $clean;
                }
            }
        }

        if (empty($admin_phones)) {
            return false;
        }

        $admin_template = get_option(
            'ihpcall_admin_speech_template',
            "মনোযোগ দিন। আপনার {store_name} ওয়েবসাইটে একটি নতুন অর্ডার প্লেস করা হয়েছে। অর্ডারের নাম্বার {order_id}, মোট মূল্য {order_total} টাকা, গ্রাহকের নাম {customer_name}। অনুগ্রহ করে অ্যাডমিন প্যানেল চেক করুন। ধন্যবাদ।"
        );
        $speech_text = $this->build_speech_text($order, $admin_template);
        $persona = get_option('ihpcall_admin_persona', 'bn-BD-NabanitaNeural');
        $speech_rate = get_option('ihpcall_admin_speech_rate', 'default');
        $order_id = $order->get_id();

        $dispatched_count = 0;
        foreach ($admin_phones as $admin_phone) {
            $result = IHPCall_API::send_voice_call($admin_phone, $speech_text, [
                'voice_persona' => $persona,
                'speech_rate' => $speech_rate,
                'reference_id' => 'admin_order_' . $order_id
            ]);

            if (!empty($result['success'])) {
                IHPCall_Logger::log([
                    'order_id'      => $order_id,
                    'call_type'     => 'admin_notification',
                    'phone_number'  => $admin_phone,
                    'caller_id'     => $result['caller_id'] ?? '',
                    'voice_call_id' => $result['call_id'] ?? null,
                    'campaign_id'   => $result['campaign_id'] ?? null,
                    'speech_text'   => $speech_text,
                    'voice_persona' => $persona,
                    'status'        => 'calling'
                ]);
                $dispatched_count++;
            } else {
                IHPCall_Logger::log([
                    'order_id'      => $order_id,
                    'call_type'     => 'admin_notification',
                    'phone_number'  => $admin_phone,
                    'speech_text'   => $speech_text,
                    'voice_persona' => $persona,
                    'status'        => 'failed',
                    'error_message' => $result['message'] ?? 'Admin call failed'
                ]);
            }
        }

        if ($dispatched_count > 0) {
            $order->update_meta_data('_ihp_admin_call_sent', 'yes');
            $order->update_meta_data('_ihp_admin_call_time', current_time('mysql'));
            $order->save();

            $order->add_order_note(sprintf(
                /* translators: 1: number of admin phone numbers, 2: comma-separated list of admin phone numbers */
                __('IHP Call: Admin order notification voice call dispatched to %1$d number(s): %2$s', 'ihp-call-voice-otp-for-woocommerce'),
                $dispatched_count,
                implode(', ', $admin_phones)
            ));
            return true;
        }

        return false;
    }

    /**
     * Check call status asynchronously and update order status if answered
     */
    public function async_check_order_call_status($order_id = 0) {
        if (class_exists('IHPCall_Logger')) {
            IHPCall_Logger::sync_pending_calls(15);
        }
    }

    /**
     * Add Meta Box in Order Admin Screen
     */
    public function add_order_call_meta_box() {
        $screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController') 
            && wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()
            ? wc_get_page_screen_id('shop-order')
            : 'shop_order';

        add_meta_box(
            'ihp_order_call_meta',
            __('IHP Voice Call Status', 'ihp-call-voice-otp-for-woocommerce'),
            [$this, 'render_order_meta_box'],
            $screen,
            'side',
            'high'
        );
    }

    /**
     * Render Meta Box
     */
    public function render_order_meta_box($post_or_order) {
        $order = ($post_or_order instanceof \WC_Order) ? $post_or_order : wc_get_order($post_or_order->ID);
        if (!$order) return;

        $sent = $order->get_meta('_ihpcall_sent');
        $call_id = $order->get_meta('_ihpcall_id');
        $caller_id = $order->get_meta('_ihp_caller_id');
        $time = $order->get_meta('_ihpcall_time');
        $call_status = $order->get_meta('_ihpcall_status');
        $call_duration = (int)$order->get_meta('_ihpcall_duration');

        // If call sent but not yet marked answered, trigger quick sync to reflect latest status
        if ($sent === 'yes' && $call_status !== 'answered' && !empty($call_id) && class_exists('IHPCall_Logger')) {
            IHPCall_Logger::sync_pending_calls(5);
            $order = wc_get_order($order->get_id());
            $call_status = $order->get_meta('_ihpcall_status');
            $call_duration = (int)$order->get_meta('_ihpcall_duration');
        }

        echo '<div style="font-size: 13px; line-height: 1.6;">';
        if ($sent === 'yes') {
            echo '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">';
            echo '<strong style="color: #0f172a;">Call Status:</strong>';
            if ($call_status === 'answered') {
                echo '<span style="background: #dcfce7; color: #15803d; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 700;">✓ Answered (' . esc_html($call_duration) . 's)</span>';
            } else {
                echo '<span style="background: #fef3c7; color: #b45309; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 700;">Calling / In progress</span>';
            }
            echo '</div>';

            echo '<div><b>Call ID:</b> #' . esc_html($call_id) . '</div>';
            echo '<div><b>Caller ID:</b> ' . esc_html($caller_id) . '</div>';
            echo '<div><b>Time:</b> ' . esc_html($time) . '</div>';

            $admin_sent = $order->get_meta('_ihp_admin_call_sent');
            $admin_time = $order->get_meta('_ihp_admin_call_time');
            if ($admin_sent === 'yes') {
                echo '<div style="margin-top: 6px; padding-top: 6px; border-top: 1px dashed #e2e8f0;">';
                echo '<strong style="color: #0f172a;">Admin Alert:</strong> ';
                echo '<span style="background: #fdf2f8; color: #be185d; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 700;">✓ Dispatched</span>';
                echo '<div style="font-size: 12px; color: #64748b; margin-top: 2px;">' . esc_html($admin_time) . '</div>';
                echo '</div>';
            }
        } else {
            echo '<p style="color: #6b7280; margin: 0 0 8px;">No voice call dispatched yet.</p>';
        }

        echo '<hr style="margin: 12px 0; border: none; border-top: 1px solid #e5e7eb;">';
        echo '<button type="button" class="button button-secondary" id="ihp-manual-call-btn" data-order-id="' . esc_attr($order->get_id()) . '">Resend Voice Call</button>';
        echo '</div>';
    }
}
