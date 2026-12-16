(function (window, $) {
    'use strict';

    var Api = window.BackofficeApi;
    var DT = window.BackofficeDataTable;
    var escape = Api.escapeHtml;

    var $modal = $('#user-modal');
    var $form = $('#user-form');
    var $ordersModal = $('#user-orders-modal');
    var ordersTable = null;
    var activeOrdersUserId = null;

    function orderStatusBadge(status) {
        var map = {
            paid: 'badge-success',
            pending: 'badge-warning',
            cancelled: 'badge-danger',
            expired: 'badge-secondary'
        };
        return '<span class="badge ' + (map[status] || 'badge-light') + '">' + escape(status) + '</span>';
    }

    var table = DT.create('#users-table', {
        endpoint: 'users',
        filterForm: '#users-filter-form',
        searchInput: '#filter-user-search',
        filters: function () {
            return {
                role: $('#filter-user-role').val(),
                verified: $('#filter-user-verified').val()
            };
        },
        columns: [
            { data: 'id' },
            {
                data: 'name',
                render: function (val) {
                    return '<strong>' + escape(val) + '</strong>';
                }
            },
            { data: 'email' },
            {
                data: 'role',
                render: function (val) {
                    var cls = val === 'admin' ? 'badge-warning' : 'badge-info';
                    return '<span class="badge ' + cls + '">' + escape(val) + '</span>';
                }
            },
            {
                data: 'email_verified_at',
                render: function (val, type, row) {
                    return row.is_verified
                        ? '<span class="badge badge-success">Verified</span>'
                        : '<span class="badge badge-secondary">Unverified</span>';
                }
            },
            {
                data: 'orders_count',
                render: function (val, type, row) {
                    return '<button type="button" class="btn btn-sm btn-outline-info py-0 px-2 js-view-user-orders" data-id="' + row.id + '" data-name="' + escape(row.name) + '" data-email="' + escape(row.email) + '" title="View Customer Orders">' +
                        '<i class="la la-shopping-cart"></i> ' + escape(val) +
                        '</button>';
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
                    var canOrders = Api.can('users.view_detail') || Api.can('orders.view_list');
                    var actions = [];

                    if (canOrders) {
                        actions.push({
                            permission: null,
                            icon: 'la la-shopping-cart text-info',
                            title: 'Customer Orders',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-view-user-orders',
                            attrs: 'data-id="' + row.id + '" data-name="' + escape(row.name) + '" data-email="' + escape(row.email) + '"'
                        });
                    }

                    actions.push(
                        {
                            permission: 'users.update',
                            icon: 'la la-edit',
                            title: 'Edit User',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-edit-user',
                            attrs: 'data-id="' + row.id + '"'
                        },
                        {
                            permission: 'users.delete',
                            icon: 'la la-trash text-danger',
                            title: 'Delete User',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-delete-user',
                            attrs: 'data-id="' + row.id + '" data-email="' + escape(row.email) + '"'
                        }
                    );

                    return DT.renderActions(actions);
                }
            }
        ]
    });

    function openCustomerOrdersModal(userId, userName, userEmail) {
        activeOrdersUserId = userId;
        $('#user-orders-modal-title').text('Customer Orders — #' + userId);
        $('#user-orders-customer-name').text(userName || 'Customer');
        $('#user-orders-customer-email').text(userEmail || '');
        $('#filter-user-orders-search').val('');
        $('#filter-user-orders-status').val('');

        if (ordersTable !== null) {
            ordersTable.destroy();
            $('#user-orders-table tbody').empty();
        }

        ordersTable = DT.create('#user-orders-table', {
            endpoint: 'users/' + userId + '/orders',
            filterForm: '#user-orders-filter-form',
            searchInput: '#filter-user-orders-search',
            order: [[5, 'desc']],
            filters: function () {
                return {
                    status: $('#filter-user-orders-status').val()
                };
            },
            datatableOptions: {
                pageLength: 10
            },
            columns: [
                { data: 'id' },
                {
                    data: 'items',
                    orderable: false,
                    searchable: false,
                    render: function (items) {
                        if (!Array.isArray(items) || items.length === 0) {
                            return '<span class="text-muted">—</span>';
                        }
                        return items.map(function (item) {
                            var title = (item.ticket && item.ticket.title) ? item.ticket.title : ('Ticket #' + item.ticket_id);
                            return '<div>' + escape(title) + ' <span class="badge badge-light border">x' + escape(item.quantity) + '</span></div>';
                        }).join('');
                    }
                },
                {
                    data: 'total_amount',
                    render: function (val) {
                        return Number(val || 0).toLocaleString('vi-VN');
                    }
                },
                {
                    data: 'payments',
                    orderable: false,
                    searchable: false,
                    render: function (payments) {
                        if (!Array.isArray(payments) || payments.length === 0) {
                            return '<span class="text-muted">None</span>';
                        }
                        var p = payments[0];
                        return escape(p.payment_method) + ' <small class="text-muted">(' + escape(p.status) + ')</small>';
                    }
                },
                {
                    data: 'status',
                    render: function (val) {
                        return orderStatusBadge(val);
                    }
                },
                {
                    data: 'created_at',
                    render: function (val) {
                        return val ? escape(window.moment(val).format('YYYY-MM-DD HH:mm')) : '—';
                    }
                }
            ]
        });

        $ordersModal.modal('show');
    }

    $('#btn-reset-users').on('click', function () {
        $('#filter-user-search').val('');
        $('#filter-user-role').val('');
        $('#filter-user-verified').val('');
        table.ajax.reload();
    });

    $('#users-table').on('click', '.js-view-user-orders', function () {
        openCustomerOrdersModal(
            $(this).data('id'),
            $(this).data('name'),
            $(this).data('email')
        );
    });

    async function openUserModal(mode, userId) {
        Api.clearFormErrors($form[0]);
        $form[0].reset();
        $('#user-id').val('');

        if (mode === 'create') {
            $('#user-modal-title').text('Create User');
            $('#user-password').prop('required', true);
            $('#user-password-required').removeClass('d-none');
            $('#user-password-hint').addClass('d-none');
            $('#user-role').val('customer');
            $('#user-is-verified').prop('checked', true);
            $modal.modal('show');
            return;
        }

        var res = await Api.get('users/' + userId);
        var user = res && res.data ? res.data : {};

        $('#user-modal-title').text('Edit User #' + (user.id || ''));
        $('#user-id').val(user.id || '');
        $('#user-name').val(user.name || '');
        $('#user-email').val(user.email || '');
        $('#user-role').val(user.role || 'customer');
        $('#user-is-verified').prop('checked', Boolean(user.is_verified));
        $('#user-password').val('').prop('required', false);
        $('#user-password-required').addClass('d-none');
        $('#user-password-hint').removeClass('d-none');

        $modal.modal('show');
    }

    $('#btn-create-user').on('click', function () {
        openUserModal('create');
    });

    $('#users-table').on('click', '.js-edit-user', function () {
        openUserModal('edit', $(this).data('id'));
    });

    $('#users-table').on('click', '.js-delete-user', async function () {
        var id = $(this).data('id');
        var email = $(this).data('email');
        var confirmed = await Api.confirmAction({
            title: 'Delete User?',
            text: 'Are you sure you want to delete "' + email + '"?'
        });
        if (!confirmed) {
            return;
        }

        await Api.delete('users/' + id);
        Api.notifySuccess('User deleted successfully.');
        table.ajax.reload(null, false);
    });

    $form.on('submit', async function (e) {
        e.preventDefault();
        var id = $('#user-id').val();
        var payload = {
            name: $('#user-name').val(),
            email: $('#user-email').val(),
            role: $('#user-role').val(),
            is_verified: $('#user-is-verified').is(':checked')
        };

        var password = $('#user-password').val();
        if (password) {
            payload.password = password;
        }

        if (id) {
            await Api.put('users/' + id, payload, { form: $form[0] });
            Api.notifySuccess('User updated successfully.');
        } else {
            await Api.post('users', payload, { form: $form[0] });
            Api.notifySuccess('User created successfully.');
        }

        $modal.modal('hide');
        table.ajax.reload(null, false);
    });
})(window, window.jQuery);
