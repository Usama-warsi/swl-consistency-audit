jQuery(document).ready(function ($) {
    const APP = function () {
        const attachEvents = function () {
            var downloadBtn = document.getElementById('saveToFile');
            if (downloadBtn) {
                downloadBtn.addEventListener('click', () => {
                    const content = document.getElementById('content-editor').value;
                    downloadAsTxt(content, 'html-editor.html');
                });
            }
        };

        const downloadAsTxt = function (content, filename) {
            const blob = new Blob([content], { type: 'text/html' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            a.click();
            window.URL.revokeObjectURL(url);
        };

        const initEditor = function () {
            if (typeof tinymce === 'undefined') {
                console.error('TinyMCE not loaded.');
                return;
            }

            console.log('Initializing Custom TinyMCE 7...');

            tinymce.init({
                selector: '#html-editor',
                height: 600,
                plugins: 'anchor autolink charmap codesample emoticons image link lists media searchreplace table visualblocks wordcount',
                toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | link image media table | align lineheight | numlist bullist indent outdent | emoticons charmap | removeformat',
                // Aggressive preservation settings
                verify_html: false,
                valid_elements: '*[*]',
                extended_valid_elements: '*[*]',
                valid_children: '+body[style],+body[script],+div[style],+span[style],+table[style],+td[style],+tr[style]',
                forced_root_block: '',
                entity_encoding: 'raw',
                setup: function (editor) {
                    editor.on('Change KeyUp', function () {
                        var content = editor.getContent();
                        var hiddenInput = document.getElementById('content-editor');
                        if (hiddenInput) {
                            hiddenInput.value = content;
                        }
                    });
                }
            });
        };

        return {
            init: function () {
                initEditor();
                attachEvents();
            }
        };
    }();

    APP.init();
});
