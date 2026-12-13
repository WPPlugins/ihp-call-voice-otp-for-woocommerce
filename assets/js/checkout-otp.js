/**
 * IHP Call Checkout OTP JavaScript
 */
jQuery(document).ready(function ($) {

    // Request OTP Voice Call
    $(document).on('click', '#ihp-btn-request-otp', function () {
        var btn = $(this);
        var origText = btn.text();
        var feedback = $('#ihp-otp-send-feedback');
        var phone = $('#billing_phone').val();

        if (!phone) {
            feedback.text('Please enter your billing phone number.').css('color', '#dc2626');
            $('#billing_phone').focus();
            return;
        }

        btn.prop('disabled', true).text('Sending call...');
        feedback.text('').css('color', '');

        $.post(ihpcallOtpAjax.ajax_url, {
            action: 'ihpcall_send_checkout_otp',
            nonce: ihpcallOtpAjax.nonce,
            phone: phone
        }, function (res) {
            btn.prop('disabled', false).text(origText);

            if (res.success) {
                feedback.text(res.message).css('color', '#16a34a');
                $('#ihp-otp-input-row').slideDown();
                $('#ihp_input_otp_code').focus();
            } else {
                feedback.text(res.message || 'Failed to dispatch call.').css('color', '#dc2626');
            }
        }).fail(function () {
            btn.prop('disabled', false).text(origText);
            feedback.text('Server error.').css('color', '#dc2626');
        });
    });

    // Verify OTP Code
    $(document).on('click', '#ihp-btn-confirm-otp', function () {
        var btn = $(this);
        var origText = btn.text();
        var feedback = $('#ihp-otp-verify-feedback');
        var code = $('#ihp_input_otp_code').val().trim();
        var phone = $('#billing_phone').val();

        if (!code) {
            feedback.text('Please enter the OTP code.').css('color', '#dc2626');
            return;
        }

        btn.prop('disabled', true).text('Verifying...');
        feedback.text('').css('color', '');

        $.post(ihpcallOtpAjax.ajax_url, {
            action: 'ihpcall_verify_checkout_otp',
            nonce: ihpcallOtpAjax.nonce,
            code: code,
            phone: phone
        }, function (res) {
            btn.prop('disabled', false).text(origText);

            if (res.success) {
                $('#ihp-otp-status-area').html(
                    '<p style="color: #15803d; font-weight: 600; margin: 0;">✓ Phone number verified successfully.</p>' +
                    '<input type="hidden" name="ihpcall_otp_verified" id="ihpcall_otp_verified" value="1">'
                );
            } else {
                feedback.text(res.message || 'Invalid code.').css('color', '#dc2626');
            }
        }).fail(function () {
            btn.prop('disabled', false).text(origText);
            feedback.text('Server error.').css('color', '#dc2626');
        });
    });

});
