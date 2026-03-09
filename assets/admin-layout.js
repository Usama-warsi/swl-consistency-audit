jQuery(document).ready(function ($) {
    // Initialize sortable
    $("#swl-active-blocks-list").sortable({
        placeholder: "swl-sortable-placeholder",
        connectWith: ".swl-sortable-list",
        receive: function (event, ui) {
            // When an item is dragged from available to active, ui.helper or ui.item is the new item in the list.
            // However, ui.item might still point to the original if helper: 'clone' is used.
            // We want to modify the item that ended up in the list.

            const $item = $(this).find('.swl-layout-item').not(':has(.swl-item-actions)').first();

            if ($item.length > 0) {
                setupActiveBlock($item);
            }
        }
    }).disableSelection();

    function setupActiveBlock($item) {
        const label = $item.data('label');
        const type = $item.data('type');
        const icon = type === 'dynamic' ? 'dashicons-performance' : 'dashicons-layout';

        // Set HTML structure - CSS in admin.css handles the layout
        $item.html(`
            <span><span class="dashicons ${icon}" style="margin-right: 8px;"></span>${label}</span>
            <div class="swl-item-actions">
                <button type="button" class="swl-edit-conditions-btn" title="Edit Conditions" style="background:none; border:none; color:#555; cursor:pointer;"><span class="dashicons dashicons-admin-generic"></span></button>
                <button type="button" class="swl-remove-block-btn" title="Remove Block" style="background:none; border:none; color:#a00; cursor:pointer;"><span class="dashicons dashicons-no-alt"></span></button>
            </div>
        `);

        // Remove the available-list specific styles and classes
        $item.removeAttr('style');
        $item.removeClass('ui-draggable ui-draggable-handle swl-ui-draggable');
    }

    // Handle Bulk Select All
    $('#swl-select-all-blocks').on('change', function () {
        $('.swl-block-select').prop('checked', $(this).prop('checked'));
    });

    // Handle Bulk Add to Layout
    $('#swl-bulk-add-blocks').on('click', function () {
        const $checked = $('.swl-block-select:checked');
        if ($checked.length === 0) {
            alert('Please select at least one block to add.');
            return;
        }

        $checked.each(function () {
            const $original = $(this).closest('.swl-layout-item');
            const $clone = $original.clone();

            // Setup the clone for the active list
            setupActiveBlock($clone);

            // Append to active list
            $('#swl-active-blocks-list').append($clone);

            // Uncheck the original
            $(this).prop('checked', false);
        });

        // Uncheck "Select All"
        $('#swl-select-all-blocks').prop('checked', false);
    });

    // Make available blocks draggable/sortable but they stay in the available list (clone)
    $(".swl-layout-available .swl-layout-item").draggable({
        connectToSortable: "#swl-active-blocks-list",
        helper: "clone",
        revert: "invalid"
    });

    let currentEditingItem = null;
    let cachedFields = null;

    // Handle removal of blocks
    $(document).on('click', '.swl-remove-block-btn', function (e) {
        e.stopPropagation();
        $(this).closest('.swl-layout-item').remove();
    });

    // Handle editing conditions
    $(document).on('click', '.swl-edit-conditions-btn', function (e) {
        e.stopPropagation();
        currentEditingItem = $(this).closest('.swl-layout-item');
        openConditionBuilder();
    });

    function openConditionBuilder() {
        const $overlay = $('#swl-condition-builder-overlay');
        const $list = $('#swl-conditions-list');
        let conditions = currentEditingItem.data('conditions') || { relation: 'all', rules: [] };

        // Handle migration from old array format
        if (Array.isArray(conditions)) {
            conditions = { relation: 'all', rules: conditions };
        }

        $('#swl-condition-relation').val(conditions.relation || 'all');
        $list.empty();
        $overlay.fadeIn();

        if (cachedFields) {
            renderStoredConditions(conditions.rules || []);
        } else {
            fetchFormFields().done(function () {
                renderStoredConditions(conditions.rules || []);
            });
        }
    }

    function fetchFormFields() {
        if (!swl_ajax.trigger_form) {
            alert('Please select a Trigger Form in General Settings and save before adding conditions.');
            $('#swl-condition-builder-overlay').hide();
            return $.Deferred().reject();
        }

        return $.ajax({
            url: swl_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'swl_get_form_fields',
                nonce: swl_ajax.nonce,
                form_id: swl_ajax.trigger_form
            }
        }).done(function (response) {
            if (response.success) {
                cachedFields = response.data;
            } else {
                alert('Error fetching fields: ' + response.data);
            }
        });
    }

    function renderStoredConditions(conditions) {
        const $list = $('#swl-conditions-list');
        if (conditions.length > 0) {
            conditions.forEach(c => addConditionRule(c));
        } else {
            addConditionRule();
        }
    }

    function addConditionRule(data = null) {
        const template = $('#swl-condition-rule-template').html();
        const $rule = $(template);
        const $fieldSelect = $rule.find('.swl-rule-field');

        if (cachedFields) {
            cachedFields.forEach(f => {
                const label = f.title ? f.title : 'No Label';
                $fieldSelect.append(`<option value="${f.slug}" data-type="${f.type}">${label} (${f.slug})</option>`);
            });
        }

        if (data) {
            $fieldSelect.val(data.field);
            updateValueInput($rule, data.field, data.value);
            $rule.find('.swl-rule-operator').val(data.operator);
        }

        $('#swl-conditions-list').append($rule);
    }

    $(document).on('change', '.swl-rule-field', function () {
        const $rule = $(this).closest('.swl-condition-rule');
        const fieldSlug = $(this).val();
        updateValueInput($rule, fieldSlug);
    });

    function updateValueInput($rule, fieldSlug, existingValue = '') {
        const $container = $rule.find('.swl-rule-value-container');
        const fieldData = cachedFields ? cachedFields.find(f => f.slug === fieldSlug) : null;

        $container.empty();

        if (fieldData && fieldData.options && fieldData.options.length > 0) {
            const isArray = Array.isArray(existingValue);
            const $select = $('<select class="swl-rule-value" multiple style="width:100%; height:80px;"></select>');

            fieldData.options.forEach(opt => {
                const selected = isArray ? existingValue.includes(opt.value) : (opt.value === existingValue);
                $select.append(`<option value="${opt.value}" ${selected ? 'selected' : ''}>${opt.label}</option>`);
            });
            $container.append('<div style="font-size:10px; color:#666; margin-bottom:2px;">Hold Ctrl (Cmd) to select multiple</div>');
            $container.append($select);
        } else {
            const $input = $('<input type="text" class="swl-rule-value regular-text" style="width:100%;">');
            $input.val(existingValue);
            $container.append($input);
        }
    }

    $('#swl-add-condition-rule').on('click', function () {
        addConditionRule();
    });

    $(document).on('click', '.swl-remove-rule', function () {
        $(this).closest('.swl-condition-rule').remove();
    });

    $('#swl-cancel-conditions').on('click', function () {
        $('#swl-condition-builder-overlay').fadeOut();
    });

    $('#swl-apply-conditions').on('click', function () {
        const rules = [];
        $('.swl-condition-rule').each(function () {
            const field = $(this).find('.swl-rule-field').val();
            if (field) {
                rules.push({
                    field: field,
                    operator: $(this).find('.swl-rule-operator').val(),
                    value: $(this).find('.swl-rule-value').val()
                });
            }
        });

        const conditions = {
            relation: $('#swl-condition-relation').val(),
            rules: rules
        };

        currentEditingItem.data('conditions', conditions);
        currentEditingItem.attr('data-conditions', JSON.stringify(conditions)); // Sync to DOM for visual check

        // Show a little indicator that conditions exist
        if (rules.length > 0) {
            currentEditingItem.find('.swl-edit-conditions-btn').css('color', '#007cba');
        } else {
            currentEditingItem.find('.swl-edit-conditions-btn').css('color', '#555');
        }

        $('#swl-condition-builder-overlay').fadeOut();
    });

    // Save layout
    $('#swl-save-layout').on('click', function () {
        const $btn = $(this);
        const $status = $('#swl-layout-status');
        const layout = [];

        $('#swl-active-blocks-list .swl-layout-item').each(function () {
            let conditions = $(this).data('conditions') || { relation: 'all', rules: [] };
            if (Array.isArray(conditions)) {
                conditions = { relation: 'all', rules: conditions };
            }

            layout.push({
                id: $(this).data('id'),
                label: $(this).data('label'),
                type: $(this).data('type'),
                conditions: conditions
            });
        });

        if (typeof swl_ajax === 'undefined') {
            alert('Error: swl_ajax not defined. Layout cannot be saved.');
            return;
        }

        $btn.prop('disabled', true).text('Saving...');
        $status.text('Updating layout...').css('color', '#666').show();

        $.ajax({
            url: swl_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'swl_save_report_layout',
                nonce: swl_ajax.nonce,
                layout: JSON.stringify(layout)
            },
            success: function (response) {
                if (response.success) {
                    $status.text('✅ Layout saved successfully!').css('color', 'green');
                } else {
                    $status.text('❌ Error: ' + (response.data || 'Unknown error')).css('color', 'red');
                }
            },
            error: function (xhr, status, error) {
                console.error('AJAX Error:', status, error, xhr.responseText);
                $status.text('❌ Server error occurred.').css('color', 'red');
            },
            complete: function () {
                $btn.prop('disabled', false).text('Save Report Layout');
                setTimeout(function () {
                    $status.fadeOut(function () {
                        $(this).text('').show();
                    });
                }, 3000);
            }
        });
    });

    // Regenerate Report Content
    $(document).on('click', '#swl-regenerate-report', function () {
        if (!confirm('Are you sure you want to regenerate this report? Any manual edits will be lost.')) return;

        const $btn = $(this);
        const post_id = $btn.data('post-id');
        const $status = $('#swl-status-msg');

        $btn.prop('disabled', true).text('Regenerating...');
        $status.text('Re-assembling report...').css('color', '#666').show();

        $.ajax({
            url: swl_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'swl_regenerate_report',
                nonce: swl_ajax.nonce,
                post_id: post_id
            },
            success: function (response) {
                if (response.success) {
                    $status.text('✅ ' + response.data.message).css('color', 'green');

                    // Reload the page to show the new content
                    location.reload();
                } else {
                    $status.text('❌ Error: ' + (response.data || 'Unknown error')).css('color', 'red');
                    alert('Error: ' + (response.data || 'Unknown error'));
                }
            },
            error: function () {
                $status.text('❌ Server error occurred.').css('color', 'red');
            },
            complete: function () {
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> Regenerate Report Content');
            }
        });
    });
});
