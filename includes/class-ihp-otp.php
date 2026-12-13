<?php
if (!defined('ABSPATH')) {
    exit;
}

class IHPCall_OTP {

    public function __construct() {
        if (!get_option('ihpcall_otp_enabled', 0)) {
            return;
        }

        // Add OTP verification field to checkout page
        add_action('woocommerce_review_order_before_submit', [$this, 'render_checkout_otp_ui'], 10);
        
        // Enqueue frontend scripts & styles
        add_action('wp_enqueue_scripts', [$this, 'enqueue_checkout_assets']);

        // AJAX handlers for sending and verifying OTP
        add_action('wp_ajax_ihpcall_send_checkout_otp', [$this, 'ajax_send_checkout_otp']);
        add_action('wp_ajax_nopriv_ihpcall_send_checkout_otp', [$this, 'ajax_send_checkout_otp']);

        add_action('wp_ajax_ihpcall_verify_checkout_otp', [$this, 'ajax_verify_checkout_otp']);
        add_action('wp_ajax_nopriv_ihpcall_verify_checkout_otp', [$this, 'ajax_verify_checkout_otp']);

        // Checkout Validation
        add_action('woocommerce_checkout_process', [$this, 'validate_checkout_otp']);
    }

    /**
     * Check if OTP applies to current checkout
     */
    public function is_otp_required() {
        if (!get_option('ihpcall_otp_enabled', 0)) {
            return false;
        }

        $cod_only = get_option('ihpcall_otp_cod_only', 1);
        if ($cod_only) {
            $chosen_payment = WC()->session->get('chosen_payment_method');
            if ($chosen_payment !== 'cod') {
                return false;
            }
        }

        return true;
    }

    /**
     * Enqueue Checkout Assets
     */
    public function enqueue_checkout_assets() {
        if (!is_checkout()) return;

        wp_enqueue_script(
            'ihpcall-checkout-otp',
            plugins_url('assets/js/checkout-otp.js', dirname(__FILE__)),
            ['jquery'],
            '1.0.0',
            true
        );

        wp_localize_script('ihpcall-checkout-otp', 'ihpcallOtpAjax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('ihpcall_otp_checkout_nonce')
        ]);
    }

    /**
     * Render Checkout OTP Interface
     */
    public function render_checkout_otp_ui() {
        $verified_phone = WC()->session ? WC()->session->get('ihpcall_verified_phone') : null;
        ?>
        <div id="ihpcall-checkout-otp-wrapper" class="ihp-otp-container" style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 15px; margin: 15px 0;">
            <div id="ihp-otp-status-area">
                <?php if (!empty($verified_phone)): ?>
                    <p style="color: #15803d; font-weight: 600; margin: 0;">
                        ✓ Phone number (<?php echo esc_html($verified_phone); ?>) has been verified successfully.
                    </p>
                    <input type="hidden" name="ihpcall_otp_verified" id="ihpcall_otp_verified" value="1">
                <?php else: ?>
                    <div style="font-size: 14px; font-weight: 600; color: #166534; margin-bottom: 8px;">
                        📞 Phone Number Verification Required
                    </div>
                    <p style="font-size: 13px; color: #374151; margin: 0 0 10px;">
                        To protect your order, please verify your mobile number. You will receive an automated voice call reading your OTP verification code.
                    </p>
                    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <button type="button" class="button" id="ihp-btn-request-otp" style="background: #16a34a; color: #fff; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">
                            Send Voice OTP Call
                        </button>
                        <span id="ihp-otp-send-feedback" style="font-size: 13px; font-weight: 500;"></span>
                    </div>

                    <div id="ihp-otp-input-row" style="display: none; margin-top: 12px;">
                        <input type="text" id="ihp_input_otp_code" placeholder="Enter OTP Code" style="width: 140px; padding: 6px; text-align: center; font-size: 16px; letter-spacing: 2px;">
                        <button type="button" class="button" id="ihp-btn-confirm-otp" style="background: #0f766e; color: #fff; padding: 6px 14px; border: none; border-radius: 4px; cursor: pointer; margin-left: 5px;">
                            Verify Code
                        </button>
                        <span id="ihp-otp-verify-feedback" style="font-size: 13px; margin-left: 8px;"></span>
                    </div>
                    <input type="hidden" name="ihpcall_otp_verified" id="ihpcall_otp_verified" value="0">
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX Send OTP
     */
    public function ajax_send_checkout_otp() {
        check_ajax_referer('ihpcall_otp_checkout_nonce', 'nonce');

        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $cleanPhone = IHPCall_API::normalize_phone($phone);

        if (!$cleanPhone) {
            wp_send_json(['success' => false, 'message' => __('Please enter a valid 11-digit mobile number.', 'ihp-call-voice-otp-for-woocommerce')]);
        }

        // Generate OTP
        $length = (int)get_option('ihpcall_otp_length', 4);
        $min = ($length === 6) ? 100000 : 1000;
        $max = ($length === 6) ? 999999 : 9999;
        $otp = (string)wp_rand($min, $max);

        // Store OTP and timestamp in session
        if (WC()->session) {
            WC()->session->set('ihpcall_pending_otp', $otp);
            WC()->session->set('ihpcall_pending_phone', $cleanPhone);
            WC()->session->set('ihpcall_otp_expires', time() + 300); // 5 minutes
        }

        $res = IHPCall_API::send_voice_otp($cleanPhone, $otp, [
            'reference_id' => 'otp_checkout_' . time()
        ]);

        if (!empty($res['success'])) {
            wp_send_json([
                'success' => true,
                'message' => __('Call initiated! Please answer the call to hear your code.', 'ihp-call-voice-otp-for-woocommerce')
            ]);
        } else {
            wp_send_json([
                'success' => false,
                'message' => $res['message'] ?? __('Failed to send Voice OTP call.', 'ihp-call-voice-otp-for-woocommerce')
            ]);
        }
    }

    /**
     * AJAX Verify OTP
     */
    public function ajax_verify_checkout_otp() {
        check_ajax_referer('ihpcall_otp_checkout_nonce', 'nonce');

        $input_code = trim(sanitize_text_field(wp_unslash($_POST['code'] ?? '')));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $cleanPhone = IHPCall_API::normalize_phone($phone);

        if (!WC()->session) {
            wp_send_json(['success' => false, 'message' => __('Session not found. Please refresh the page.', 'ihp-call-voice-otp-for-woocommerce')]);
        }

        $stored_otp = WC()->session->get('ihpcall_pending_otp');
        $stored_phone = WC()->session->get('ihpcall_pending_phone');
        $expires = (int)WC()->session->get('ihpcall_otp_expires');

        if (time() > $expires) {
            wp_send_json(['success' => false, 'message' => __('OTP expired. Please request a new call.', 'ihp-call-voice-otp-for-woocommerce')]);
        }

        if ($stored_otp && $input_code === (string)$stored_otp && $cleanPhone === $stored_phone) {
            WC()->session->set('ihpcall_verified_phone', $cleanPhone);
            WC()->session->__unset('ihpcall_pending_otp');

            wp_send_json([
                'success' => true,
                'message' => __('Phone number verified successfully!', 'ihp-call-voice-otp-for-woocommerce')
            ]);
        }

        wp_send_json(['success' => false, 'message' => __('Invalid OTP code. Please try again.', 'ihp-call-voice-otp-for-woocommerce')]);
    }

    /**
     * Checkout Validation
     */
    public function validate_checkout_otp() {
        if (!$this->is_otp_required()) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce before firing woocommerce_checkout_process.
        $billing_phone = sanitize_text_field(wp_unslash($_POST['billing_phone'] ?? ''));
        $cleanPhone = IHPCall_API::normalize_phone($billing_phone);

        $verified_phone = WC()->session ? WC()->session->get('ihpcall_verified_phone') : null;

        if (!$verified_phone || $verified_phone !== $cleanPhone) {
            wc_add_notice(
                __('Please verify your mobile number via Voice OTP before placing your order.', 'ihp-call-voice-otp-for-woocommerce'),
                'error'
            );
        }
    }
}
