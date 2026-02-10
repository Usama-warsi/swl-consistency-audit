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
});
