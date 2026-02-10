jQuery(document).ready(function ($) {
    console.log('SWL Admin JS Loaded');

    $('#swl-send-to-kit').on('click', function (e) {
        e.preventDefault();
        console.log('Send to Kit clicked');

        var btn = $(this);
        var postId = btn.data('post-id');
        var statusMsg = $('#swl-status-msg');

        if (typeof swl_ajax === 'undefined') {
            alert('Error: swl_ajax not defined. Script localization may have failed.');
            return;
        }

        btn.prop('disabled', true).text('Sending...');
        statusMsg.text('Connecting to Kit...').css('color', '#666');

        $.post(swl_ajax.ajax_url, {
            action: 'swl_send_to_kit',
            post_id: postId,
            nonce: swl_ajax.nonce
        }, function (response) {
            console.log('AJAX Response:', response);
            if (response.success) {
                statusMsg.text(response.data).css('color', 'green');
                btn.text('Sent!');
                // Reload after 1.5 seconds to show persistent status in meta box
                setTimeout(function () {
                    location.reload();
                }, 1500);
            } else {
                statusMsg.text('Error: ' + response.data).css('color', 'red');
                btn.prop('disabled', false).text('Approve & Send to Kit');
            }
        }).fail(function (xhr, status, error) {
            console.error('AJAX Fail:', status, error);
            statusMsg.text('Connection Error: ' + error).css('color', 'red');
            btn.prop('disabled', false).text('Approve & Send to Kit');
        });
    });

    $('#swl-preview-email').on('click', function (e) {
        e.preventDefault();
        var btn = $(this);
        var postId = btn.data('post-id');

        if (typeof swl_ajax === 'undefined') {
            alert('Error: swl_ajax not defined.');
            return;
        }

        btn.prop('disabled', true).html('<span class="dashicons dashicons-update swl-spin"></span> Loading Preview...');

        $.post(swl_ajax.ajax_url, {
            action: 'swl_preview_email',
            post_id: postId,
            nonce: swl_ajax.nonce
        }, function (response) {
            btn.prop('disabled', false).html('<span class="dashicons dashicons-visibility"></span> Preview Email');

            // Open preview in a new window
            var previewWindow = window.open('', '_blank', 'width=800,height=900,scrollbars=yes');
            if (previewWindow) {
                previewWindow.document.open();
                previewWindow.document.write(response);
                previewWindow.document.close();
            } else {
                alert('Please allow popups to view the email preview.');
            }
        }).fail(function () {
            btn.prop('disabled', false).html('<span class="dashicons dashicons-visibility"></span> Preview Email');
            alert('Failed to load preview.');
        });
    });

    $('#swl-send-test-email').on('click', function (e) {
        e.preventDefault();
        var btn = $(this);
        var postId = btn.data('post-id');
        var email = $('#swl-test-email-address').val();
        var statusMsg = $('#swl-test-status-msg');

        if (!email || !email.includes('@')) {
            alert('Please enter a valid email address.');
            return;
        }

        if (typeof swl_ajax === 'undefined') {
            alert('Error: swl_ajax not defined.');
            return;
        }

        btn.prop('disabled', true).html('<span class="dashicons dashicons-update swl-spin"></span> Sending...');
        statusMsg.text('Sending test email...').css('color', '#666');

        $.post(swl_ajax.ajax_url, {
            action: 'swl_send_test_email',
            post_id: postId,
            email: email,
            nonce: swl_ajax.nonce
        }, function (response) {
            btn.prop('disabled', false).html('<span class="dashicons dashicons-email-alt"></span> Send Test Email');
            if (response.success) {
                statusMsg.text(response.data).css('color', 'green');
            } else {
                statusMsg.text('Error: ' + response.data).css('color', 'red');
            }
        }).fail(function () {
            btn.prop('disabled', false).html('<span class="dashicons dashicons-email-alt"></span> Send Test Email');
            statusMsg.text('Connection Error.').css('color', 'red');
        });
    });
});
