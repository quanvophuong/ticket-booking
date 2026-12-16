(function (window, $) {
    'use strict';

    var Api = window.BackofficeApi;
    var DT = window.BackofficeDataTable;
    var escape = Api.escapeHtml;

    function statusBadge(status) {
        var map = {
            paid: 'badge-success',
            pending: 'badge-warning',
            cancelled: 'badge-danger',
            expired: 'badge-secondary'
        };
        var cls = map[status] || 'badge-light';
        return '<span class="badge ' + cls + '">' + escape(status) + '</span>';
    }

    function formatMoney(amount) {
        return Number(amount || 0).toLocaleString('vi-VN');
    }

    // 1. Order Detail Page Logic (/backoffice/orders/{id})
    var $detailContainer = $('#order-detail-container');
    if ($detailContainer.length) {
        var orderId = $detailContainer.data('order-id');
        Api.get('orders/' + orderId, null, { silent: true }).then(function (res) {
            var order = res && res.data ? res.data : {};
            $('#order-detail-status-badge').html(statusBadge(order.status || ''));

            var user = order.user || {};
            var items = Array.isArray(order.items) ? order.items : [];
            var payments = Array.isArray(order.payments) ? order.payments : [];

            var itemsHtml = items.map(function (item) {
                var ticketTitle = item.ticket ? item.ticket.title : ('Ticket #' + item.ticket_id);
                return '<tr>' +
                    '<td>' + escape(ticketTitle) + '</td>' +
                    '<td>' + escape(item.quantity) + '</td>' +
                    '<td>' + formatMoney(item.unit_price) + '</td>' +
                    '<td class="font-weight-bold">' + formatMoney(item.subtotal) + '</td>' +
                    '</tr>';
            }).join('') || '<tr><td colspan="4" class="text-center text-muted">No items</td></tr>';

            var paymentBadgeMap = {
                completed: 'badge-success',
                pending: 'badge-warning',
                failed: 'badge-danger',
                refunded: 'badge-info'
            };

            var paymentsHtml = payments.map(function (p) {
                var pCls = paymentBadgeMap[p.status] || 'badge-light';
                return '<tr>' +
                    '<td>#' + escape(p.id) + '</td>' +
                    '<td><span class="text-uppercase small font-weight-bold">' + escape(p.payment_method) + '</span></td>' +
                    '<td><code>' + escape(p.transaction_ref || '—') + '</code></td>' +
                    '<td class="font-weight-bold">' + formatMoney(p.amount) + '</td>' +
                    '<td><span class="badge ' + pCls + '">' + escape(p.status) + '</span></td>' +
                    '<td>' + (p.paid_at ? escape(window.moment(p.paid_at).format('YYYY-MM-DD HH:mm')) : '—') + '</td>' +
                    '</tr>';
            }).join('') || '<tr><td colspan="6" class="text-center text-muted">No payments</td></tr>';

            var html = '<div class="row mb-4">' +
                '<div class="col-md-6 mb-3 mb-md-0">' +
                    '<div class="border rounded p-3 bg-light h-100">' +
                        '<div class="text-muted text-uppercase small font-weight-bold mb-1">Customer Information</div>' +
                        '<div class="h6 font-weight-bold mb-0">' + escape(user.name || 'N/A') + '</div>' +
                        '<div class="text-muted small">' + escape(user.email || '') + '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="col-md-6">' +
                    '<div class="border rounded p-3 bg-light h-100 text-md-right">' +
                        '<div class="text-muted text-uppercase small font-weight-bold mb-1">Order Total</div>' +
                        '<div class="h4 text-brand font-weight-bold mb-0">' + formatMoney(order.total_amount) + ' VND</div>' +
                        '<div class="text-muted small">Created: ' + (order.created_at ? escape(window.moment(order.created_at).format('YYYY-MM-DD HH:mm')) : '—') + '</div>' +
                    '</div>' +
                '</div>' +
                '</div>' +
                '<h6 class="font-weight-bold mb-2">Order Items</h6>' +
                '<table class="table table-bordered table-sm mb-4"><thead class="thead-light"><tr><th>Ticket</th><th>Qty</th><th>Unit Price (VND)</th><th>Subtotal (VND)</th></tr></thead><tbody>' + itemsHtml + '</tbody></table>' +
                '<h6 class="font-weight-bold mb-2">Payments Ledger</h6>' +
                '<table class="table table-bordered table-sm mb-0"><thead class="thead-light"><tr><th>ID</th><th>Method</th><th>Tx Ref</th><th>Amount (VND)</th><th>Status</th><th>Paid At</th></tr></thead><tbody>' + paymentsHtml + '</tbody></table>';

            $('#order-detail-body').html(html);
        }).catch(function (err) {
            $('#order-detail-status-badge').html('<span class="badge badge-danger">Error</span>');
            $('#order-detail-body').html('<div class="alert alert-danger mb-0">' + escape((err && (err.detail || err.message)) || 'Failed to load order details.') + '</div>');
        });
        return;
    }

    // 2. Orders DataTable & CRUD Page Logic (/backoffice/orders)
    if (!$('#orders-table').length) {
        return;
    }

    var dateRangePicker = window.BackofficeDateRangePicker.init('#filter-order-date-range');

    var table = DT.create('#orders-table', {
        endpoint: 'orders',
        filterForm: '#orders-filter-form',
        searchInput: '#filter-order-search',
        filters: function () {
            var range = dateRangePicker ? dateRangePicker.getRange() : { from: '', to: '' };
            return {
                status: $('#filter-order-status').val(),
                created_from: range.from,
                created_to: range.to
            };
        },
        columns: [
            {
                data: 'id',
                render: function (val) {
                    return '<a href="/backoffice/orders/' + escape(val) + '" class="font-weight-bold">#' + escape(val) + '</a>';
                }
            },
            {
                data: 'user',
                render: function (val) {
                    if (!val) {
                        return '<span class="text-muted">N/A</span>';
                    }
                    return '<strong>' + escape(val.name) + '</strong><div class="small text-muted">' + escape(val.email) + '</div>';
                }
            },
            {
                data: 'total_amount',
                render: function (val) {
                    return '<span class="font-weight-bold">' + formatMoney(val) + '</span>';
                }
            },
            {
                data: 'items_count',
                orderable: false,
                render: function (val) {
                    return '<span class="badge badge-light border">' + escape(val || 0) + ' item(s)</span>';
                }
            },
            {
                data: 'status',
                render: function (val) {
                    return statusBadge(val);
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
                            permission: 'orders.view_detail',
                            icon: 'la la-eye',
                            title: 'View Detail',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-view-order',
                            attrs: 'data-id="' + row.id + '"'
                        },
                        {
                            permission: 'orders.update',
                            icon: 'la la-edit',
                            title: 'Update Status',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-edit-order',
                            attrs: 'data-id="' + row.id + '"'
                        },
                        {
                            permission: 'orders.delete',
                            icon: 'la la-trash text-danger',
                            title: 'Delete Order',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-delete-order',
                            attrs: 'data-id="' + row.id + '"'
                        }
                    ]);
                }
            }
        ]
    });

    $('#btn-reset-orders').on('click', function () {
        $('#filter-order-search').val('');
        $('#filter-order-status').val('');
        if (dateRangePicker) {
            dateRangePicker.clear();
        }
        table.ajax.reload();
    });

    $('#btn-create-order').on('click', function () {
        Api.clearFormErrors($('#order-create-form')[0]);
        $('#order-create-form')[0].reset();
        var $rows = $('#order-items-container .order-item-row');
        $rows.slice(1).remove();
        $rows.first().find('.btn-remove-order-item').prop('disabled', true);
        $('#order-create-modal').modal('show');
    });

    $('#btn-add-order-item').on('click', function () {
        var $row = $(
            '<div class="form-row order-item-row mb-2">' +
                '<div class="col-md-6"><input type="number" class="form-control form-control-sm item-ticket-id" min="1" required placeholder="Ticket ID"></div>' +
                '<div class="col-md-4"><input type="number" class="form-control form-control-sm item-quantity" min="1" max="100" value="1" required placeholder="Quantity"></div>' +
                '<div class="col-md-2"><button type="button" class="btn btn-sm btn-outline-danger btn-block btn-remove-order-item"><i class="la la-trash"></i></button></div>' +
            '</div>'
        );
        $('#order-items-container').append($row);
        $('#order-items-container .btn-remove-order-item').prop('disabled', false);
    });

    $(document).on('click', '.btn-remove-order-item', function () {
        var $container = $('#order-items-container');
        if ($container.find('.order-item-row').length > 1) {
            $(this).closest('.order-item-row').remove();
        }
        if ($container.find('.order-item-row').length === 1) {
            $container.find('.btn-remove-order-item').prop('disabled', true);
        }
    });

    $('#order-create-form').on('submit', async function (e) {
        e.preventDefault();
        var items = [];
        $('#order-items-container .order-item-row').each(function () {
            items.push({
                ticket_id: parseInt($(this).find('.item-ticket-id').val(), 10),
                quantity: parseInt($(this).find('.item-quantity').val(), 10)
            });
        });

        var payload = {
            user_id: parseInt($('#order-user-id').val(), 10),
            status: $('#order-create-status').val(),
            payment_method: $('#order-payment-method').val(),
            items: items
        };

        var $btn = $('#btn-save-order').prop('disabled', true);
        try {
            await Api.post('orders', payload, { form: this });
            Api.notifySuccess('Order created successfully.');
            $('#order-create-modal').modal('hide');
            table.ajax.reload(null, false);
        } catch (err) {
            // Handled by BackofficeApi
        } finally {
            $btn.prop('disabled', false);
        }
    });

    $('#orders-table').on('click', '.js-view-order', function () {
        var id = $(this).data('id');
        if (id) {
            window.location.href = '/backoffice/orders/' + id;
        }
    });

    $('#orders-table').on('click', '.js-edit-order', async function () {
        var id = $(this).data('id');
        if (!id) {
            return;
        }
        try {
            var res = await Api.get('orders/' + id);
            var order = res && res.data ? res.data : {};
            $('#edit-order-id').val(order.id || '');
            $('#edit-order-status').val(order.status || 'pending');
            $('#order-edit-modal').modal('show');
        } catch (err) {
            // Handled by BackofficeApi
        }
    });

    $('#order-edit-form').on('submit', async function (e) {
        e.preventDefault();
        var id = $('#edit-order-id').val();
        var $btn = $('#btn-update-order').prop('disabled', true);

        try {
            await Api.put('orders/' + id, { status: $('#edit-order-status').val() }, { form: this });
            Api.notifySuccess('Order status updated successfully.');
            $('#order-edit-modal').modal('hide');
            table.ajax.reload(null, false);
        } catch (err) {
            // Handled by BackofficeApi
        } finally {
            $btn.prop('disabled', false);
        }
    });

    $('#orders-table').on('click', '.js-delete-order', async function () {
        var id = $(this).data('id');
        if (!id) {
            return;
        }
        var confirmed = await Api.confirmAction({
            title: 'Delete Order #' + id + '?',
            text: 'Active orders will restore ticket inventory before deletion.',
            confirmButtonText: 'Yes, delete'
        });

        if (!confirmed) {
            return;
        }

        try {
            await Api.delete('orders/' + id);
            Api.notifySuccess('Order deleted successfully.');
            table.ajax.reload(null, false);
        } catch (err) {
            // Handled by BackofficeApi
        }
    });
})(window, jQuery);
