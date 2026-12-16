(function (window, $) {
    'use strict';

    function create(selector, options) {
        if (!$ || !$.fn || !$.fn.DataTable) {
            throw new Error('DataTables plugin is not loaded.');
        }

        var opts = options || {};
        var endpoint = opts.url || opts.endpoint;
        var $table = $(selector);

        var defaultDom = opts.showBuiltInSearch
            ? "<'row mb-3'<'col-sm-12 col-md-6 d-flex justify-content-start'f><'col-sm-12 col-md-6'>>" +
              "<'row'<'col-sm-12'tr>>" +
              "<'row align-items-center mt-3'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7 d-flex flex-wrap align-items-center justify-content-md-end'<'mr-3'l>p>>"
            : "<'row'<'col-sm-12'tr>>" +
              "<'row align-items-center mt-3'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7 d-flex flex-wrap align-items-center justify-content-md-end'<'mr-3'l>p>>";

        var dtOptions = Object.assign({
            responsive: true,
            processing: true,
            serverSide: true,
            searching: true,
            searchDelay: 350,
            pageLength: 15,
            lengthMenu: [[10, 15, 25, 50, 100], [10, 15, 25, 50, 100]],
            dom: defaultDom,
            order: opts.order || [[0, 'desc']],
            columns: opts.columns || [],
            ajax: {
                url: window.BackofficeApi.buildUrl(endpoint),
                type: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': (window.BACKOFFICE_CONFIG && window.BACKOFFICE_CONFIG.csrfToken) || ''
                },
                xhrFields: {
                    withCredentials: true
                },
                data: function (dtParams) {
                    if (opts.searchInput) {
                        var keyword = $(opts.searchInput).val();
                        dtParams.search = dtParams.search || {};
                        dtParams.search.value = keyword !== undefined && keyword !== null ? String(keyword).trim() : '';
                    }

                    if (typeof opts.filters === 'function') {
                        var extraFilters = opts.filters() || {};
                        Object.keys(extraFilters).forEach(function (key) {
                            var val = extraFilters[key];
                            if (val !== undefined && val !== null && val !== '') {
                                dtParams[key] = val;
                            }
                        });
                    }
                    return dtParams;
                },
                error: function (xhr) {
                    if (xhr.status === 401) {
                        var baseLogin = (window.BACKOFFICE_CONFIG && window.BACKOFFICE_CONFIG.loginUrl) || '/backoffice/login';
                        var returnTo = window.location.pathname + window.location.search;
                        window.location.href = baseLogin + '?redirect=' + encodeURIComponent(returnTo);
                        return;
                    }
                    var problem = xhr.responseJSON || {
                        title: 'Data Load Error',
                        detail: 'Failed to load DataTable records (HTTP ' + xhr.status + ').'
                    };
                    window.BackofficeApi.notifyError(problem);
                    $table.find('tbody').html(
                        '<tr><td colspan="100%" class="text-center text-danger py-4">' +
                        window.BackofficeApi.escapeHtml(problem.detail || 'Failed to load records.') +
                        '</td></tr>'
                    );
                }
            }
        }, opts.datatableOptions || {});

        var dtInstance = $table.DataTable(dtOptions);

        if (opts.filterForm) {
            $(opts.filterForm).on('submit', function (e) {
                e.preventDefault();
                dtInstance.ajax.reload();
            });
        }

        return dtInstance;
    }

    function renderActions(actions) {
        if (!Array.isArray(actions)) {
            return '';
        }

        return actions
            .filter(function (action) {
                return action && window.BackofficeApi.can(action.permission);
            })
            .map(function (action) {
                var btnClass = action.className || 'btn btn-sm btn-clean btn-icon btn-icon-md';
                var title = window.BackofficeApi.escapeHtml(action.title || '');
                var icon = action.icon ? '<i class="' + window.BackofficeApi.escapeHtml(action.icon) + '"></i>' : '';
                var label = action.label ? ' ' + window.BackofficeApi.escapeHtml(action.label) : '';
                var attrs = action.attrs || '';

                return '<button type="button" class="' + btnClass + '" title="' + title + '" ' + attrs + '>' + icon + label + '</button>';
            })
            .join(' ');
    }

    window.BackofficeDataTable = {
        create: create,
        renderActions: renderActions
    };
})(window, window.jQuery);
