(function (window, $) {
    'use strict';

    var Api = window.BackofficeApi;
    var DT = window.BackofficeDataTable;
    var escape = Api.escapeHtml;

    var $modal = $('#ticket-modal');
    var $form = $('#ticket-form');

    function toDateTimeLocal(isoString) {
        if (!isoString) {
            return '';
        }
        return window.moment(isoString).format('YYYY-MM-DDTHH:mm');
    }

    function statusBadge(status) {
        var map = {
            published: 'badge-success',
            draft: 'badge-secondary',
            sold_out: 'badge-warning',
            cancelled: 'badge-danger'
        };
        var cls = map[status] || 'badge-light';
        return '<span class="badge ' + cls + '">' + escape(status) + '</span>';
    }

    var dateRangePicker = window.BackofficeDateRangePicker.init('#filter-ticket-date-range');

    var table = DT.create('#tickets-table', {
        endpoint: 'tickets',
        filterForm: '#tickets-filter-form',
        searchInput: '#filter-ticket-search',
        filters: function () {
            var range = dateRangePicker ? dateRangePicker.getRange() : { from: '', to: '' };
            return {
                status: $('#filter-ticket-status').val(),
                sale_from: range.from,
                sale_to: range.to
            };
        },
        columns: [
            { data: 'id' },
            {
                data: 'title',
                render: function (val, type, row) {
                    var venue = row.venue ? '<div class="small text-muted">' + escape(row.venue) + '</div>' : '';
                    return '<strong>' + escape(val) + '</strong>' + venue;
                }
            },
            {
                data: 'price',
                render: function (val) {
                    return Number(val || 0).toLocaleString('vi-VN');
                }
            },
            {
                data: 'available_stock',
                render: function (val, type, row) {
                    return '<span class="font-weight-bold">' + escape(val) + '</span> / ' + escape(row.total_stock);
                }
            },
            {
                data: 'sale_start_at',
                render: function (val) {
                    return val ? escape(window.moment(val).format('YYYY-MM-DD HH:mm')) : '—';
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
                            permission: 'tickets.update',
                            icon: 'la la-edit',
                            title: 'Edit Ticket',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-edit-ticket',
                            attrs: 'data-id="' + row.id + '"'
                        },
                        {
                            permission: 'tickets.delete',
                            icon: 'la la-trash text-danger',
                            title: 'Delete Ticket',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-delete-ticket',
                            attrs: 'data-id="' + row.id + '" data-title="' + escape(row.title) + '"'
                        }
                    ]);
                }
            }
        ]
    });

    $('#btn-reset-tickets').on('click', function () {
        $('#filter-ticket-search').val('');
        $('#filter-ticket-status').val('');
        if (dateRangePicker) {
            dateRangePicker.clear();
        }
        table.ajax.reload();
    });

    async function openTicketModal(mode, ticketId) {
        Api.clearFormErrors($form[0]);
        $form[0].reset();
        $('#ticket-id').val('');

        if (mode === 'create') {
            $('#ticket-modal-title').text('Create Ticket');
            $('#ticket-status').val('published');
            $('#ticket-available-stock').prop('required', false);
            $modal.modal('show');
            return;
        }

        var res = await Api.get('tickets/' + ticketId);
        var ticket = res && res.data ? res.data : {};

        $('#ticket-modal-title').text('Edit Ticket #' + (ticket.id || ''));
        $('#ticket-id').val(ticket.id || '');
        $('#ticket-title').val(ticket.title || '');
        $('#ticket-venue').val(ticket.venue || '');
        $('#ticket-price').val(ticket.price ?? 0);
        $('#ticket-total-stock').val(ticket.total_stock ?? 1);
        $('#ticket-available-stock').val(ticket.available_stock ?? 0).prop('required', true);
        $('#ticket-sale-start').val(toDateTimeLocal(ticket.sale_start_at));
        $('#ticket-sale-end').val(toDateTimeLocal(ticket.sale_end_at));
        $('#ticket-event-date').val(toDateTimeLocal(ticket.event_date));
        $('#ticket-status').val(ticket.status || 'draft');
        $('#ticket-description').val(ticket.description || '');

        $modal.modal('show');
    }

    $('#btn-create-ticket').on('click', function () {
        openTicketModal('create');
    });

    $('#tickets-table').on('click', '.js-edit-ticket', function () {
        openTicketModal('edit', $(this).data('id'));
    });

    $('#tickets-table').on('click', '.js-delete-ticket', async function () {
        var id = $(this).data('id');
        var title = $(this).data('title');
        var confirmed = await Api.confirmAction({
            title: 'Delete Ticket?',
            text: 'Are you sure you want to delete "' + title + '"?'
        });
        if (!confirmed) {
            return;
        }

        await Api.delete('tickets/' + id);
        Api.notifySuccess('Ticket deleted successfully.');
        table.ajax.reload(null, false);
    });

    $form.on('submit', async function (e) {
        e.preventDefault();
        var id = $('#ticket-id').val();
        var payload = {
            title: $('#ticket-title').val(),
            venue: $('#ticket-venue').val() || null,
            price: $('#ticket-price').val(),
            total_stock: $('#ticket-total-stock').val(),
            sale_start_at: $('#ticket-sale-start').val(),
            sale_end_at: $('#ticket-sale-end').val() || null,
            event_date: $('#ticket-event-date').val() || null,
            status: $('#ticket-status').val(),
            description: $('#ticket-description').val() || null
        };

        var availStock = $('#ticket-available-stock').val();
        if (availStock !== '') {
            payload.available_stock = availStock;
        }

        if (id) {
            await Api.put('tickets/' + id, payload, { form: $form[0] });
            Api.notifySuccess('Ticket updated successfully.');
        } else {
            await Api.post('tickets', payload, { form: $form[0] });
            Api.notifySuccess('Ticket created successfully.');
        }

        $modal.modal('hide');
        table.ajax.reload(null, false);
    });
})(window, window.jQuery);
