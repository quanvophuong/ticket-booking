(function (window, $) {
    'use strict';

    var Api = window.BackofficeApi;
    var escape = Api.escapeHtml;

    function formatNumber(n) {
        return Number(n || 0).toLocaleString('vi-VN');
    }

    function statusBadge(status) {
        var map = {
            paid: 'badge-success',
            pending: 'badge-warning',
            cancelled: 'badge-danger',
            expired: 'badge-secondary'
        };
        return '<span class="badge ' + (map[status] || 'badge-light') + '">' + escape(status) + '</span>';
    }

    function loadSummary() {
        Api.get('dashboard/summary').then(function (res) {
            var data = res && res.data ? res.data : {};
            var tickets = data.tickets || {};
            var orders = data.orders || {};
            var payments = data.payments || {};
            var users = data.users || {};
            var recent = Array.isArray(data.recent_orders) ? data.recent_orders : [];

            $('#kpi-tickets-published').text(formatNumber(tickets.published));
            $('#kpi-tickets-stock').text(formatNumber(tickets.total_available_stock));
            $('#kpi-orders-total').text(formatNumber(orders.total));
            $('#kpi-orders-paid').text(formatNumber(orders.paid));
            $('#kpi-orders-pending').text(formatNumber(orders.pending));
            $('#kpi-payments-revenue').text(formatNumber(payments.total_revenue));
            $('#kpi-payments-completed').text(formatNumber(payments.completed));
            $('#kpi-users-customers').text(formatNumber(users.total_customers));

            if (!recent.length) {
                $('#dashboard-recent-orders-body').html('<tr><td colspan="5" class="text-center text-muted py-4">No orders yet.</td></tr>');
                return;
            }

            var rowsHtml = recent.map(function (order) {
                return '<tr>' +
                    '<td><a href="/backoffice/orders/' + escape(order.id) + '" class="font-weight-bold">#' + escape(order.id) + '</a></td>' +
                    '<td><strong>' + escape(order.user_name) + '</strong><div class="small text-muted">' + escape(order.user_email) + '</div></td>' +
                    '<td class="font-weight-bold">' + formatNumber(order.total_amount) + '</td>' +
                    '<td>' + statusBadge(order.status) + '</td>' +
                    '<td>' + (order.created_at ? escape(window.moment(order.created_at).format('YYYY-MM-DD HH:mm')) : '—') + '</td>' +
                    '</tr>';
            }).join('');

            $('#dashboard-recent-orders-body').html(rowsHtml);
        }).catch(function () {
            $('#dashboard-recent-orders-body').html('<tr><td colspan="5" class="text-center text-danger py-4">Failed to load dashboard summary.</td></tr>');
        });
    }

    $('#btn-refresh-dashboard').on('click', loadSummary);
    loadSummary();
})(window, jQuery);
