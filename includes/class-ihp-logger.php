<?php
if (!defined('ABSPATH')) {
    exit;
}

class IHPCall_Logger {

    public static function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'ihpcall_logs';
    }

    /**
     * Create Call Logs Database Table
     */
    public static function create_table() {
        global $wpdb;
        $table_name = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            order_id bigint(20) NULL,
            call_type varchar(50) DEFAULT 'order_confirmation',
            phone_number varchar(20) NOT NULL,
            caller_id varchar(20) NULL,
            voice_call_id bigint(20) NULL,
            campaign_id bigint(20) NULL,
            speech_text text NULL,
            voice_persona varchar(50) DEFAULT 'bn-BD-NabanitaNeural',
            status varchar(30) DEFAULT 'calling',
            duration int(11) DEFAULT 0,
            cost decimal(10,4) DEFAULT 0.0000,
            dtmf_key varchar(10) NULL,
            dtmf_status varchar(30) NULL,
            error_message text NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY order_id (order_id),
            KEY phone_number (phone_number),
            KEY status (status)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

    }

    /**
     * Log a call
     */
    public static function log($data) {
        global $wpdb;
        $table_name = self::get_table_name();

        $insert_data = [
            'order_id'       => !empty($data['order_id']) ? (int)$data['order_id'] : null,
            'call_type'      => sanitize_text_field($data['call_type'] ?? 'order_confirmation'),
            'phone_number'   => sanitize_text_field($data['phone_number'] ?? ''),
            'caller_id'      => sanitize_text_field($data['caller_id'] ?? ''),
            'voice_call_id'  => !empty($data['voice_call_id']) ? (int)$data['voice_call_id'] : null,
            'campaign_id'    => !empty($data['campaign_id']) ? (int)$data['campaign_id'] : null,
            'speech_text'    => sanitize_textarea_field($data['speech_text'] ?? ''),
            'voice_persona'  => sanitize_text_field($data['voice_persona'] ?? 'bn-BD-NabanitaNeural'),
            'status'         => sanitize_text_field($data['status'] ?? 'calling'),
            'duration'       => !empty($data['duration']) ? (int)$data['duration'] : 0,
            'cost'           => !empty($data['cost']) ? (float)$data['cost'] : 0.0000,
            'error_message'  => !empty($data['error_message']) ? sanitize_text_field($data['error_message']) : null,
            'created_at'     => current_time('mysql')
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into custom plugin logs table.
        $wpdb->insert($table_name, $insert_data);
        return $wpdb->insert_id;
    }

    /**
     * Build WHERE clause from filters
     */
    private static function build_where($filters) {
        global $wpdb;
        $where = ['1=1'];

        if (!empty($filters['search'])) {
            $s = '%' . $wpdb->esc_like(trim($filters['search'])) . '%';
            $where[] = $wpdb->prepare("(phone_number LIKE %s OR order_id LIKE %s OR caller_id LIKE %s)", $s, $s, $s);
        }

        if (!empty($filters['call_type'])) {
            $where[] = $wpdb->prepare("call_type = %s", sanitize_text_field($filters['call_type']));
        }

        if (!empty($filters['status'])) {
            $where[] = $wpdb->prepare("status = %s", sanitize_text_field($filters['status']));
        }

        return implode(' AND ', $where);
    }

    /**
     * Get recent logs with optional filters
     */
    public static function get_logs($limit = 30, $offset = 0, $filters = []) {
        global $wpdb;
        $table_name = self::get_table_name();
        $where = self::build_where($filters);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom logs table; $where clauses are prepared in build_where().
        return $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name from $wpdb->prefix and $where clauses prepared in build_where().
                "SELECT * FROM $table_name WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        );
    }

    /**
     * Get total log count with optional filters
     */
    public static function get_total_count($filters = []) {
        global $wpdb;
        $table_name = self::get_table_name();
        $where = self::build_where($filters);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom logs table; $where clauses are prepared in build_where().
        return (int)$wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE $where");
    }

    /**
     * Get summary metrics for top stats cards
     */
    public static function get_summary_stats() {
        global $wpdb;
        $table_name = self::get_table_name();

        $stats = [
            'total'         => 0,
            'order_confirm' => 0,
            'voice_otp'     => 0,
            'answered'      => 0,
            'calling'       => 0,
            'failed'        => 0
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom logs table summary aggregation.
        $results = $wpdb->get_results( "SELECT call_type, status, COUNT(*) as cnt FROM $table_name GROUP BY call_type, status", ARRAY_A );

        if ($results) {
            foreach ($results as $r) {
                $cnt = (int)$r['cnt'];
                $stats['total'] += $cnt;

                if ($r['call_type'] === 'order_confirmation') {
                    $stats['order_confirm'] += $cnt;
                } elseif ($r['call_type'] === 'admin_notification') {
                    $stats['admin_alert'] = ($stats['admin_alert'] ?? 0) + $cnt;
                } elseif ($r['call_type'] === 'voice_otp') {
                    $stats['voice_otp'] += $cnt;
                }

                if ($r['status'] === 'answered') {
                    $stats['answered'] += $cnt;
                } elseif ($r['status'] === 'calling' || $r['status'] === 'dialing') {
                    $stats['calling'] += $cnt;
                } elseif ($r['status'] === 'failed' || $r['status'] === 'no_answer') {
                    $stats['failed'] += $cnt;
                }
            }
        }

        return $stats;
    }

    /**
     * Update log status by voice_call_id
     */
    public static function update_status_by_voice_id($voice_call_id, $status, $duration = 0, $cost = 0, $error = null) {
        global $wpdb;
        $table = self::get_table_name();
        $data = [
            'status' => sanitize_text_field($status)
        ];
        if ($duration > 0) $data['duration'] = (int)$duration;
        if ($cost > 0) $data['cost'] = (float)$cost;
        if ($error !== null) $data['error_message'] = sanitize_text_field($error);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update custom logs table.
        return $wpdb->update($table, $data, ['voice_call_id' => (int)$voice_call_id]);
    }

    /**
     * Update DTMF keypress result for an order / call
     */
    public static function update_dtmf_result($order_id, $digit, $status, $voice_call_id = 0) {
        global $wpdb;
        $table = self::get_table_name();

        $update_data = [
            'dtmf_key' => sanitize_text_field($digit),
            'dtmf_status' => sanitize_text_field($status)
        ];

        if (!empty($voice_call_id)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update custom logs table.
            $wpdb->update($table, $update_data, ['voice_call_id' => (int)$voice_call_id]);
        } elseif (!empty($order_id)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update custom logs table.
            $wpdb->update($table, $update_data, ['order_id' => (int)$order_id]);
        }
    }

    /**
     * Sync pending / in-progress calls with live server status
     */
    public static function sync_pending_calls($max = 15) {
        global $wpdb;
        $table = self::get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read custom logs table for live status sync.
        $pending = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name from $wpdb->prefix.
                "SELECT id, voice_call_id, order_id, status FROM $table WHERE status IN ('calling', 'dialing', 'queued') AND voice_call_id IS NOT NULL ORDER BY id DESC LIMIT %d",
                $max
            ),
            ARRAY_A
        );

        if (empty($pending)) {
            return 0;
        }

        $updated = 0;
        foreach ($pending as $row) {
            $st = IHPCall_API::get_call_status($row['voice_call_id']);
            if (!empty($st['success']) && !empty($st['status'])) {
                $newStatus = $st['status'];
                $duration = (int)($st['duration'] ?? 0);
                $cost = (float)($st['cost'] ?? 0);
                $dtmfKey = !empty($st['dtmf_key']) ? (string)$st['dtmf_key'] : null;
                $dtmfStatus = !empty($st['dtmf_status']) ? (string)$st['dtmf_status'] : null;

                if ($newStatus !== $row['status'] || $dtmfKey !== null) {
                    $update_fields = [
                        'status' => $newStatus,
                        'duration' => $duration,
                        'cost' => $cost
                    ];
                    if ($dtmfKey !== null) {
                        $update_fields['dtmf_key'] = $dtmfKey;
                        $update_fields['dtmf_status'] = $dtmfStatus;
                    }
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update custom logs table.
                    $wpdb->update($table, $update_fields, ['id' => $row['id']]);

                    // Update WooCommerce Order if applicable
                    if (!empty($row['order_id'])) {
                        $order = wc_get_order($row['order_id']);
                        if ($order && $newStatus === 'answered') {
                            $was_already_answered = ($order->get_meta('_ihpcall_status') === 'answered');
                            $order->update_meta_data('_ihpcall_status', 'answered');
                            $order->update_meta_data('_ihpcall_duration', $duration);
                            $order->save();

                            if (!$was_already_answered) {
                                $order->add_order_note(sprintf(
                                    /* translators: %s: call duration in seconds */
                                    __('IHP Call: Customer answered the call. Duration: %s sec.', 'ihp-call-voice-otp-for-woocommerce'),
                                    esc_html($duration)
                                ));

                                // Auto update order status if configured
                                $status_on_answered = get_option('ihpcall_order_status_on_answered', '');
                                if (!empty($status_on_answered)) {
                                    $clean_target = str_replace('wc-', '', $status_on_answered);
                                    if ($order->get_status() !== $clean_target) {
                                        $target_name = function_exists('wc_get_order_status_name') 
                                            ? wc_get_order_status_name($clean_target) 
                                            : ucfirst($clean_target);
                                        $order->update_status(
                                            $clean_target,
                                            sprintf(
                                                /* translators: 1: order status name, 2: call duration in seconds */
                                                __('IHP Call: Order status automatically updated to "%1$s" because customer answered the voice call (Duration: %2$d sec).', 'ihp-call-voice-otp-for-woocommerce'),
                                                $target_name,
                                                $duration
                                            )
                                        );
                                    }
                                }
                            }
                        }
                    }
                    $updated++;
                }
            }
        }

        return $updated;
    }
}
