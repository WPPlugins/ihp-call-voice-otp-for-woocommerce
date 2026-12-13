/**
 * IHP Call Admin JavaScript
 */
jQuery(document).ready(function ($) {

    // Tab Switching
    $('.ihp-tab-btn').on('click', function (e) {
        var target = $(this).attr('href');
        if (target && target.indexOf('#') === 0) {
            e.preventDefault();
            $('.ihp-tab-btn').removeClass('active');
            $(this).addClass('active');

            $('.ihp-tab-content').removeClass('active');
            $(target).addClass('active');
        }
    });

    // Insert Shortcode Tag into Template
    $('.ihp-tag-btn').on('click', function () {
        var tag = $(this).data('tag');
        var targetId = $(this).data('target') || 'ihpcall_speech_template';
        var textarea = $('#' + targetId);
        if (!textarea.length) textarea = $('#ihpcall_speech_template');
        var cursorPos = textarea.prop('selectionStart') || 0;
        var text = textarea.val() || '';
        var textBefore = text.substring(0, cursorPos);
        var textAfter = text.substring(cursorPos, text.length);

        textarea.val(textBefore + tag + textAfter);
        textarea.focus();
        textarea.prop('selectionStart', cursorPos + tag.length);
        textarea.prop('selectionEnd', cursorPos + tag.length);
    });

    // Test & Verify API Connection
    $('#ihp-btn-verify-conn, #ihp-btn-refresh-status').on('click', function () {
        var btn = $(this);
        var origText = btn.html();
        var feedback = $('#ihp-verify-feedback');
        var apiKey = $('#ihpcall_api_key').val();
        var endpoint = $('#ihpcall_api_endpoint').val();

        btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span> Verifying...');
        feedback.text('').css('color', '');

        $.post(ihpcallAdminAjax.ajax_url, {
            action: 'ihpcall_verify_api',
            nonce: ihpcallAdminAjax.nonce,
            api_key: apiKey,
            endpoint: endpoint
        }, function (res) {
            btn.prop('disabled', false).html(origText);

            if (res.success && res.data) {
                feedback.text('✓ ' + res.message).css('color', '#10b981');
                
                // Update status card dynamically
                var box = $('#ihp-status-box');
                box.removeClass('disconnected').addClass('connected');
                box.find('.ihp-status-icon span').removeClass('dashicons-warning').addClass('dashicons-yes-alt');
                box.find('.ihp-status-title').html('<strong>Connected</strong> &mdash; <span>' + res.data.name + '</span>');
                
                var trunkBadge = res.data.is_dedicated 
                    ? '<span class="ihp-trunk-badge dedicated">✓ Dedicated Trunk (' + res.data.caller_id + ')</span>' 
                    : '<span class="ihp-trunk-badge global">Global Trunk (' + res.data.caller_id + ')</span>';

                var metaHtml = '<span class="ihp-meta-item"><b>Balance:</b> ৳ ' + parseFloat(res.data.balance).toFixed(2) + ' BDT</span>' +
                               '<span class="ihp-meta-item"><b>Caller ID:</b> <code>' + res.data.caller_id + '</code></span> ' + trunkBadge;
                box.find('.ihp-status-meta').html(metaHtml);
            } else {
                feedback.text('✗ ' + (res.message || 'Error')).css('color', '#ef4444');
                $('#ihp-status-box').removeClass('connected').addClass('disconnected');
            }
        }).fail(function () {
            btn.prop('disabled', false).html(origText);
            feedback.text('✗ Server is unreachable.').css('color', '#ef4444');
        });
    });

    // Live Test Call
    $('#ihp-btn-send-test-call').on('click', function () {
        var btn = $(this);
        var origText = btn.html();
        var feedback = $('#ihp-test-call-feedback');
        var phone = $('#ihpcall_test_phone').val().trim();
        var text = $('#ihpcall_test_text').val().trim();

        if (!phone) {
            feedback.html('<span style="color:#ef4444;">Please provide a mobile number.</span>');
            return;
        }

        btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span> Sending call...');
        feedback.html('');

        $.post(ihpcallAdminAjax.ajax_url, {
            action: 'ihpcall_send_test_call',
            nonce: ihpcallAdminAjax.nonce,
            phone: phone,
            text: text
        }, function (res) {
            btn.prop('disabled', false).html(origText);
            if (res.success) {
                feedback.html('<div class="notice notice-success inline" style="padding: 8px 12px; margin: 0;"><p>✓ ' + (res.message || 'Call dispatched successfully!') + ' (Caller ID: <b>' + (res.caller_id || 'Auto') + '</b>)</p></div>');
            } else {
                feedback.html('<div class="notice notice-error inline" style="padding: 8px 12px; margin: 0;"><p>✗ ' + (res.message || 'Failed to dispatch call.') + '</p></div>');
            }
        }).fail(function () {
            btn.prop('disabled', false).html(origText);
            feedback.html('<div class="notice notice-error inline" style="padding: 8px 12px; margin: 0;"><p>✗ Server error.</p></div>');
        });
    });

    // Manual Retry Call on Order Details Screen
    $('#ihp-manual-call-btn').on('click', function () {
        var btn = $(this);
        var orderId = btn.data('order-id');

        if (!confirm('Are you sure you want to resend the voice call to this customer?')) {
            return;
        }

        btn.prop('disabled', true).text('Sending call...');

        $.post(ihpcallAdminAjax.ajax_url, {
            action: 'ihpcall_manual_order_call',
            nonce: ihpcallAdminAjax.nonce,
            order_id: orderId
        }, function (res) {
            btn.prop('disabled', false).text('Resend Voice Call');
            alert(res.message);
            if (res.success) {
                location.reload();
            }
        }).fail(function () {
            btn.prop('disabled', false).text('Resend Voice Call');
            alert('Server is unreachable.');
        });
    });

    // Refresh & Auto-Sync Call Logs
    $('#ihp-btn-refresh-logs').on('click', function () {
        var btn = $(this);
        var icon = btn.find('.dashicons');
        icon.addClass('spin');
        btn.prop('disabled', true);

        $.post(ihpcallAdminAjax.ajax_url, {
            action: 'ihpcall_sync_logs',
            nonce: ihpcallAdminAjax.nonce
        }, function () {
            location.reload();
        }).fail(function () {
            location.reload();
        });
    });

    // Auto-sync polling if there are any calls in progress
    if ($('.ihp-status-pill.calling, .ihp-status-pill.dialing').length > 0) {
        var syncInterval = setInterval(function () {
            $.post(ihpcallAdminAjax.ajax_url, {
                action: 'ihpcall_sync_logs',
                nonce: ihpcallAdminAjax.nonce
            }, function (res) {
                if (res.success && res.updated_count > 0) {
                    clearInterval(syncInterval);
                    location.reload();
                }
            });
        }, 6000);
    }

});
