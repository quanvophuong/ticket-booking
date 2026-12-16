(function (window, $) {
    'use strict';

    var config = window.BACKOFFICE_CONFIG || {};
    var permissionSet = new Set(Array.isArray(config.permissions) ? config.permissions : []);

    if (window.toastr) {
        window.toastr.options = {
            closeButton: true,
            progressBar: true,
            positionClass: 'toast-top-right',
            timeOut: 4000
        };
    }

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && meta.getAttribute('content')) || config.csrfToken || '';
    }

    function escapeHtml(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function can(permission) {
        if (!permission) {
            return true;
        }
        if (config.isSuperAdmin) {
            return true;
        }
        return permissionSet.has(permission);
    }

    function buildUrl(endpoint, params) {
        var base = config.apiBaseUrl || '/api/v1/backoffice';
        var rawUrl = /^https?:\/\//i.test(endpoint)
            ? endpoint
            : (endpoint.indexOf('/api/') === 0 ? endpoint : base.replace(/\/$/, '') + '/' + endpoint.replace(/^\//, ''));

        var url = new URL(rawUrl, window.location.origin);
        if (params && typeof params === 'object') {
            Object.keys(params).forEach(function (key) {
                var val = params[key];
                if (val !== undefined && val !== null && val !== '') {
                    url.searchParams.append(key, val);
                }
            });
        }
        return url.toString();
    }

    function clearFormErrors(formEl) {
        if (!formEl) {
            return;
        }
        $(formEl).find('.is-invalid').removeClass('is-invalid');
        $(formEl).find('.invalid-feedback.js-api-error').remove();
    }

    function renderFormErrors(formEl, problem) {
        clearFormErrors(formEl);
        if (!formEl || !problem || typeof problem.errors !== 'object') {
            return;
        }

        Object.keys(problem.errors).forEach(function (field) {
            var messages = problem.errors[field];
            var firstMessage = Array.isArray(messages) ? messages[0] : String(messages);
            var input = $(formEl).find('[name="' + field + '"], [name="' + field + '[]"]').first();

            if (input.length) {
                input.addClass('is-invalid');
                input.after('<div class="invalid-feedback js-api-error d-block">' + escapeHtml(firstMessage) + '</div>');
            }
        });
    }

    function notifySuccess(message, title) {
        if (window.toastr) {
            window.toastr.success(escapeHtml(message), title ? escapeHtml(title) : 'Success');
        }
    }

    function notifyError(problemOrMessage, title) {
        var detail = typeof problemOrMessage === 'string'
            ? problemOrMessage
            : ((problemOrMessage && (problemOrMessage.detail || problemOrMessage.message)) || 'An unexpected error occurred.');
        var heading = title || (problemOrMessage && problemOrMessage.title) || 'Error';

        if (window.toastr) {
            window.toastr.error(escapeHtml(detail), escapeHtml(heading));
        }
    }

    function confirmAction(options) {
        var opts = Object.assign({
            title: 'Are you sure?',
            text: 'This action cannot be undone.',
            type: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, confirm',
            cancelButtonText: 'Cancel'
        }, options || {});

        if (window.swal) {
            return window.swal(opts).then(function (result) {
                return Boolean(result && result.value);
            });
        }

        return Promise.resolve(window.confirm(opts.text));
    }

    async function request(endpoint, options) {
        var opts = options || {};
        var method = (opts.method || 'GET').toUpperCase();
        var url = buildUrl(endpoint, opts.params);

        var headers = Object.assign({
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': getCsrfToken()
        }, opts.headers || {});

        var fetchConfig = {
            method: method,
            headers: headers,
            credentials: 'same-origin'
        };

        if (opts.data !== undefined && method !== 'GET' && method !== 'HEAD') {
            if (opts.data instanceof FormData) {
                fetchConfig.body = opts.data;
            } else {
                headers['Content-Type'] = 'application/json';
                fetchConfig.body = JSON.stringify(opts.data);
            }
        }

        var response = await window.fetch(url, fetchConfig);

        if (response.status === 401) {
            var baseLoginUrl = config.loginUrl || '/backoffice/login';
            var returnTo = window.location.pathname + window.location.search;
            window.location.href = baseLoginUrl + '?redirect=' + encodeURIComponent(returnTo);
            throw { status: 401, title: 'Unauthenticated', detail: 'Session expired. Redirecting to login...' };
        }

        var payload = null;
        var contentType = response.headers.get('content-type') || '';
        if (response.status !== 204 && contentType.indexOf('json') !== -1) {
            payload = await response.json();
        }

        if (!response.ok) {
            var problem = payload || {
                status: response.status,
                title: response.statusText || 'HTTP Error',
                detail: 'Request failed with status ' + response.status
            };

            if (opts.form) {
                renderFormErrors(opts.form, problem);
            }
            if (opts.silent !== true) {
                notifyError(problem);
            }

            throw problem;
        }

        if (opts.form) {
            clearFormErrors(opts.form);
        }

        return payload;
    }

    window.BackofficeApi = {
        can: can,
        escapeHtml: escapeHtml,
        buildUrl: buildUrl,
        request: request,
        clearFormErrors: clearFormErrors,
        renderFormErrors: renderFormErrors,
        notifySuccess: notifySuccess,
        notifyError: notifyError,
        confirmAction: confirmAction,
        get: function (endpoint, params, options) {
            return request(endpoint, Object.assign({}, options, { method: 'GET', params: params }));
        },
        post: function (endpoint, data, options) {
            return request(endpoint, Object.assign({}, options, { method: 'POST', data: data }));
        },
        put: function (endpoint, data, options) {
            return request(endpoint, Object.assign({}, options, { method: 'PUT', data: data }));
        },
        patch: function (endpoint, data, options) {
            return request(endpoint, Object.assign({}, options, { method: 'PATCH', data: data }));
        },
        delete: function (endpoint, options) {
            return request(endpoint, Object.assign({}, options, { method: 'DELETE' }));
        }
    };
})(window, window.jQuery);
