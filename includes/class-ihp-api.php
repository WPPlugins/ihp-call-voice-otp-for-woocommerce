<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * IHP Voice Call API Client
 */
class IHPCall_API {

    /**
     * Get Base Endpoint URL
     */
    public static function get_endpoint() {
        $endpoint = get_option('ihpcall_api_endpoint', 'https://call.ihp.bd/api/v1');
        return untrailingslashit(trim($endpoint));
    }

    /**
     * Get API Key
     */
    public static function get_api_key() {
        return trim(get_option('ihpcall_api_key', ''));
    }

    /**
     * Normalize Bangladeshi Mobile Number to 11 digits (01XXXXXXXXX)
     */
    public static function normalize_phone($phone) {
        if (empty($phone)) return false;
        
        $clean = preg_replace('/[^0-9]/', '', (string)$phone);

        // Strip country code 880 or +880
        if (0 === strpos($clean, '8801')) {
            $clean = substr($clean, 2);
        }

        // Add leading 0 if 1XXXXXXXXX (10 digits)
        if (strlen($clean) === 10 && 0 === strpos($clean, '1')) {
            $clean = '0' . $clean;
        }

        // Must be exactly 11 digits starting with 01
        if (strlen($clean) === 11 && 0 === strpos($clean, '01')) {
            return $clean;
        }

        return false;
    }

    /**
     * Verify API Connection & Fetch Account Profile + Trunk Details
     */
    public static function verify_connection($api_key = null, $endpoint = null) {
        $key = $api_key ? trim($api_key) : self::get_api_key();
        $ep = $endpoint ? untrailingslashit(trim($endpoint)) : self::get_endpoint();

        if (empty($key)) {
            return [
                'success' => false,
                'message' => __('Please enter your API Key.', 'ihp-call-voice-otp-for-woocommerce')
            ];
        }

        $url = $ep . '/balance.php';

        $response = wp_remote_get($url, [
            'timeout' => 12,
            'sslverify' => apply_filters('ihpcall_sslverify', true),
            'headers' => [
                'X-API-KEY' => $key,
                'Accept' => 'application/json'
            ]
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => __('Connection error: ', 'ihp-call-voice-otp-for-woocommerce') . $response->get_error_message()
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && !empty($body['success'])) {
            // Update cached trunk & balance details in options
            update_option('ihpcall_cached_balance', (float)($body['balance'] ?? 0));
            update_option('ihpcall_cached_user_name', sanitize_text_field($body['name'] ?? ''));
            update_option('ihpcall_cached_caller_id', sanitize_text_field($body['caller_id'] ?? ''));
            update_option('ihpcall_cached_is_dedicated', !empty($body['is_dedicated']) ? 1 : 0);
            update_option('ihpcall_cached_trunk_name', sanitize_text_field($body['trunk_name'] ?? ''));
            update_option('ihpcall_cached_last_sync', current_time('mysql'));

            return [
                'success' => true,
                'message' => __('Connected successfully!', 'ihp-call-voice-otp-for-woocommerce'),
                'data' => $body
            ];
        }

        $errorMsg = !empty($body['error']) ? $body['error'] : ('Server error (HTTP ' . $code . ')');
        return [
            'success' => false,
            'message' => $errorMsg
        ];
    }

    /**
     * Send Voice Call (TTS Speech or Recorded Audio)
     */
    public static function send_voice_call($phone, $text, $args = []) {
        $key = self::get_api_key();
        $ep = self::get_endpoint();

        if (empty($key)) {
            return [
                'success' => false,
                'message' => __('API Key is not configured.', 'ihp-call-voice-otp-for-woocommerce')
            ];
        }

        $cleanPhone = self::normalize_phone($phone);
        if (!$cleanPhone) {
            return [
                'success' => false,
                'message' => __('Invalid phone number. Please enter an 11-digit mobile number.', 'ihp-call-voice-otp-for-woocommerce')
            ];
        }

        $payload = [
            'number' => $cleanPhone,
            'text' => $text,
            'voice_persona' => $args['voice_persona'] ?? get_option('ihpcall_persona', 'bn-BD-NabanitaNeural'),
            'speech_rate' => $args['speech_rate'] ?? get_option('ihpcall_speech_rate', 'default'),
            'reference_id' => $args['reference_id'] ?? null
        ];

        if (!empty($args['caller_id'])) {
            $payload['caller_id'] = $args['caller_id'];
        }

        $url = $ep . '/send_call.php';

        $response = wp_remote_post($url, [
            'timeout' => 30,
            'sslverify' => apply_filters('ihpcall_sslverify', true),
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-KEY' => $key,
                'Accept' => 'application/json'
            ],
            'body' => wp_json_encode($payload)
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => __('Connection error: ', 'ihp-call-voice-otp-for-woocommerce') . $response->get_error_message()
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (($code === 200 || $code === 201) && !empty($body['success'])) {
            return [
                'success' => true,
                'call_id' => $body['call_id'] ?? null,
                'campaign_id' => $body['campaign_id'] ?? null,
                'caller_id' => $body['caller_id'] ?? null,
                'is_dedicated' => !empty($body['is_dedicated_trunk']),
                'message' => $body['message'] ?? __('Voice call dispatched successfully.', 'ihp-call-voice-otp-for-woocommerce'),
                'raw' => $body
            ];
        }

        return [
            'success' => false,
            'message' => $body['error'] ?? ('Failed to dispatch call (HTTP ' . $code . ')')
        ];
    }

    /**
     * Send Voice OTP Call
     */
    public static function send_voice_otp($phone, $otp_code, $args = []) {
        $key = self::get_api_key();
        $ep = self::get_endpoint();

        if (empty($key)) {
            return ['success' => false, 'message' => __('API Key is not configured.', 'ihp-call-voice-otp-for-woocommerce')];
        }

        $cleanPhone = self::normalize_phone($phone);
        if (!$cleanPhone) {
            return ['success' => false, 'message' => __('Invalid phone number format.', 'ihp-call-voice-otp-for-woocommerce')];
        }

        $payload = [
            'number' => $cleanPhone,
            'otp' => (string)$otp_code,
            'voice_persona' => $args['voice_persona'] ?? get_option('ihpcall_otp_persona', 'bn-BD-NabanitaNeural'),
            'reference_id' => $args['reference_id'] ?? ('otp_' . time())
        ];

        $url = $ep . '/send_call.php';

        $response = wp_remote_post($url, [
            'timeout' => 30,
            'sslverify' => apply_filters('ihpcall_sslverify', true),
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-KEY' => $key,
                'Accept' => 'application/json'
            ],
            'body' => wp_json_encode($payload)
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (($code === 200 || $code === 201) && !empty($body['success'])) {
            return [
                'success' => true,
                'call_id' => $body['call_id'] ?? null,
                'caller_id' => $body['caller_id'] ?? null,
                'message' => __('Voice OTP call dispatched successfully.', 'ihp-call-voice-otp-for-woocommerce')
            ];
        }

        return [
            'success' => false,
            'message' => $body['error'] ?? ('Failed to dispatch Voice OTP call (HTTP ' . $code . ')')
        ];
    }

    /**
     * Get Live Call / Campaign Status from Server
     */
    public static function get_call_status($call_id) {
        $key = self::get_api_key();
        $ep = self::get_endpoint();

        if (empty($key) || empty($call_id)) {
            return ['success' => false, 'error' => 'API Key or Call ID missing'];
        }

        $url = $ep . '/call_status.php?call_id=' . (int)$call_id;

        $response = wp_remote_get($url, [
            'timeout' => 8,
            'sslverify' => apply_filters('ihpcall_sslverify', true),
            'headers' => [
                'X-API-KEY' => $key,
                'Accept' => 'application/json'
            ]
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        return ($code === 200 && is_array($body)) ? $body : ['success' => false, 'error' => 'Invalid response'];
    }
}
