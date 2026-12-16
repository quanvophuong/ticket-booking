(function (window, $) {
    'use strict';

    var Api = window.BackofficeApi;
    var DT = window.BackofficeDataTable;
    var escape = Api.escapeHtml;

    var $modal = $('#payment-modal');
    var $form = $('#payment-form');

    function statusBadge(status) {
        var map = {
            completed: 'badge-success',
            pending: 'badge-warning',
            failed: 'badge-danger',
            refunded: 'badge-info'
        };
        var cls = map[status] || 'badge-light';
        return '<span class="badge ' + cls + '">' + escape(status) + '</span>';
    }

    var dateRangePicker = window.BackofficeDateRangePicker.init('#filter-payment-date-range');

    var table = DT.create('#payments-table', {
        endpoint: 'payments',
        filterForm: '#payments-filter-form',
        searchInput: '#filter-payment-search',
        filters: function () {
            var range = dateRangePicker ? dateRangePicker.getRange() : { from: '', to: '' };
            return {
                status: $('#filter-payment-status').val(),
                payment_method: $('#filter-payment-method').val(),
                created_from: range.from,
                created_to: range.to
            };
        },
        columns: [
            { data: 'id' },
            {
                data: 'order_id',
                render: function (val, type, row) {
                    var customer = row.order && row.order.user_name
                        ? '<div class="small text-muted">' + escape(row.order.user_name) + '</div>'
                        : '';
                    return '<a href="/backoffice/orders/' + escape(val) + '" class="font-weight-bold">Order #' + escape(val) + '</a>' + customer;
                }
            },
            {
                data: 'payment_method',
                render: function (val) {
                    return '<span class="text-uppercase small font-weight-bold">' + escape(val) + '</span>';
                }
            },
            {
                data: 'transaction_ref',
                orderable: false,
                render: function (val) {
                    return val ? '<code>' + escape(val) + '</code>' : '—';
                }
            },
            {
                data: 'amount',
                render: function (val) {
                    return '<span class="font-weight-bold">' + Number(val || 0).toLocaleString('vi-VN') + '</span>';
                }
            },
            {
                data: 'status',
                render: function (val) {
                    return statusBadge(val);
                }
            },
            {
                data: 'paid_at',
                render: function (val) {
                    return val ? escape(window.moment(val).format('YYYY-MM-DD HH:mm')) : '—';
                }
            },
            {
                data: 'created_at',
                render: function (val) {
                    return val ? escape(window.moment(val).format('YYYY-MM-DD HH:mm')) : '—';
                }
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: function (data, type, row) {
                    return DT.renderActions([
                        {
                            permission: 'payments.update',
                            icon: 'la la-edit',
                            title: 'Update Payment',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-edit-payment',
                            attrs: 'data-id="' + row.id + '"'
                        },
                        {
                            permission: 'payments.delete',
                            icon: 'la la-trash text-danger',
                            title: 'Delete Payment',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-delete-payment',
                            attrs: 'data-id="' + row.id + '"'
                        }
                    ]);
                }
            }
        ]
    });

    $('#btn-reset-payments').on('click', function () {
        $('#filter-payment-search').val('');
        $('#filter-payment-status').val('');
        $('#filter-payment-method').val('');
        if (dateRangePicker) {
            dateRangePicker.clear();
        }
        table.ajax.reload();
    });

    $('#btn-create-payment').on('click', function () {
        Api.clearFormErrors($form[0]);
        $form[0].reset();
        $('#payment-id').val('');
        $('#payment-order-id').prop('disabled', false).prop('required', true);
        $('#payment-order-id-group').show();
        $modal.find('.modal-title').text('Record Payment');
        $modal.modal('show');
    });

    $('#payments-table').on('click', '.js-edit-payment', async function () {
        var id = $(this).data('id');
        if (!id) {
            return;
        }
        Api.clearFormErrors($form[0]);
        try {
            var res = await Api.get('payments/' + id);
            var p = res && res.data ? res.data : {};
            $('#payment-id').val(p.id || '');
            $('#payment-order-id').val(p.order_id || '').prop('disabled', true).prop('required', false);
            $('#payment-order-id-group').show();

            var methodVal = p.payment_method || 'bank_transfer';
            var $methodSelect = $('#payment-method');
            if ($methodSelect.find('option[value="' + methodVal + '"]').length === 0) {
                $methodSelect.append($('<option>', { value: methodVal, text: methodVal.toUpperCase() }));
            }
            $methodSelect.val(methodVal);

            $('#payment-status').val(p.status || 'pending');
            $('#payment-amount').val(p.amount || 0);
            $('#payment-tx-ref').val(p.transaction_ref || '');
            $modal.find('.modal-title').text('Update Payment #' + (p.id || ''));
            $modal.modal('show');
        } catch (err) {
            // Handled by BackofficeApi
        }
    });

    $form.on('submit', async function (e) {
        e.preventDefault();
        var id = $('#payment-id').val();
        var payload = {
            payment_method: $('#payment-method').val(),
            status: $('#payment-status').val(),
            amount: parseFloat($('#payment-amount').val()),
            transaction_ref: $('#payment-tx-ref').val() || null
        };

        var $btn = $('#btn-save-payment').prop('disabled', true);
        try {
            if (id) {
                await Api.put('payments/' + id, payload, { form: this });
                Api.notifySuccess('Payment updated successfully.');
            } else {
                payload.order_id = parseInt($('#payment-order-id').val(), 10);
                await Api.post('payments', payload, { form: this });
                Api.notifySuccess('Payment recorded successfully.');
            }
            $modal.modal('hide');
            table.ajax.reload(null, false);
        } catch (err) {
            // Handled by BackofficeApi
        } finally {
            $btn.prop('disabled', false);
        }
    });

    $('#payments-table').on('click', '.js-delete-payment', async function () {
        var id = $(this).data('id');
        if (!id) {
            return;
        }
        var confirmed = await Api.confirmAction({
            title: 'Delete Payment #' + id + '?',
            text: 'This payment record will be permanently removed.',
            confirmButtonText: 'Yes, delete'
        });

        if (!confirmed) {
            return;
        }

        try {
            await Api.delete('payments/' + id);
            Api.notifySuccess('Payment deleted successfully.');
            table.ajax.reload(null, false);
        } catch (err) {
            // Handled by BackofficeApi
        }
    });
})(window, jQuery);
