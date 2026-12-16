(function (window, $) {
    'use strict';

    var Api = window.BackofficeApi;
    var DT = window.BackofficeDataTable;
    var escape = Api.escapeHtml;

    var rolesCache = null;
    var $modal = $('#admin-modal');
    var $form = $('#admin-form');

    async function ensureRoles() {
        if (rolesCache !== null) {
            return rolesCache;
        }
        var res = await Api.get('roles/all');
        rolesCache = Array.isArray(res && res.data) ? res.data : [];

        var $filter = $('#filter-admin-role');
        rolesCache.forEach(function (role) {
            $filter.append('<option value="' + escape(role.name) + '">' + escape(role.name) + '</option>');
        });

        return rolesCache;
    }

    function renderRoleCheckboxes(roles, selectedRoles, disabled) {
        var selectedSet = new Set(Array.isArray(selectedRoles) ? selectedRoles : []);
        var html = '<div class="row">';
        roles.forEach(function (role) {
            var checked = selectedSet.has(role.name) ? 'checked' : '';
            html += '<div class="col-md-4 mb-1">';
            html += '<label class="k-checkbox mb-1">';
            html += '<input type="checkbox" class="js-admin-role-checkbox" name="roles[]" value="' + escape(role.name) + '" ' + checked + ' ' + (disabled ? 'disabled' : '') + '>';
            html += '<span></span> ' + escape(role.name);
            html += '</label>';
            html += '</div>';
        });
        html += '</div>';
        $('#admin-roles-container').html(html);
    }

    ensureRoles();

    var table = DT.create('#admins-table', {
        endpoint: 'admins',
        filterForm: '#admins-filter-form',
        searchInput: '#filter-admin-search',
        filters: function () {
            return {
                is_active: $('#filter-admin-active').val(),
                role: $('#filter-admin-role').val()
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
                data: 'roles',
                orderable: false,
                render: function (roles) {
                    if (!Array.isArray(roles) || roles.length === 0) {
                        return '<span class="text-muted">—</span>';
                    }
                    return roles.map(function (r) {
                        var cls = r === 'Super Admin' ? 'badge-danger' : 'badge-brand';
                        return '<span class="badge ' + cls + ' mr-1">' + escape(r) + '</span>';
                    }).join('');
                }
            },
            {
                data: 'is_active',
                render: function (val) {
                    return val
                        ? '<span class="badge badge-success">Active</span>'
                        : '<span class="badge badge-secondary">Inactive</span>';
                }
            },
            {
                data: 'last_login_at',
                render: function (val) {
                    return val ? escape(window.moment(val).format('YYYY-MM-DD HH:mm')) : '<span class="text-muted">Never</span>';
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
                    var actions = [
                        {
                            permission: 'admins.update',
                            icon: 'la la-edit',
                            title: 'Edit Administrator',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-edit-admin',
                            attrs: 'data-id="' + row.id + '"'
                        }
                    ];

                    if (row.id !== (window.BACKOFFICE_CONFIG && window.BACKOFFICE_CONFIG.adminId)) {
                        actions.push({
                            permission: 'admins.delete',
                            icon: 'la la-trash text-danger',
                            title: 'Delete Administrator',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-delete-admin',
                            attrs: 'data-id="' + row.id + '" data-email="' + escape(row.email) + '"'
                        });
                    }

                    return DT.renderActions(actions);
                }
            }
        ]
    });

    $('#btn-reset-admins').on('click', function () {
        $('#filter-admin-search').val('');
        $('#filter-admin-active').val('');
        $('#filter-admin-role').val('');
        table.ajax.reload();
    });

    async function openAdminModal(mode, adminId) {
        Api.clearFormErrors($form[0]);
        $form[0].reset();
        $('#admin-id').val('');
        $('#admin-name, #admin-email, #admin-password, #admin-is-active').prop('disabled', false);
        $('#btn-save-admin').removeClass('d-none');

        var roles = await ensureRoles();

        if (mode === 'create') {
            $('#admin-modal-title').text('Create Administrator');
            $('#admin-password').prop('required', true);
            $('#admin-password-required').removeClass('d-none');
            $('#admin-password-hint').addClass('d-none');
            $('#admin-is-active').prop('checked', true);
            renderRoleCheckboxes(roles, ['Admin'], false);
            $modal.modal('show');
            return;
        }

        var res = await Api.get('admins/' + adminId);
        var admin = res && res.data ? res.data : {};
        var isReadOnly = mode === 'view';

        $('#admin-modal-title').text(isReadOnly ? 'Administrator Details' : 'Edit Administrator');
        $('#admin-id').val(admin.id || '');
        $('#admin-name').val(admin.name || '').prop('disabled', isReadOnly);
        $('#admin-email').val(admin.email || '').prop('disabled', isReadOnly);
        $('#admin-password').val('').prop('required', false).prop('disabled', isReadOnly);
        $('#admin-password-required').addClass('d-none');
        $('#admin-password-hint').toggleClass('d-none', isReadOnly);
        $('#admin-is-active').prop('checked', Boolean(admin.is_active)).prop('disabled', isReadOnly);
        $('#btn-save-admin').toggleClass('d-none', isReadOnly);

        renderRoleCheckboxes(roles, admin.roles || [], isReadOnly);
        $modal.modal('show');
    }

    $('#btn-create-admin').on('click', function () {
        openAdminModal('create');
    });

    $('#admins-table').on('click', '.js-edit-admin', function () {
        openAdminModal('edit', $(this).data('id'));
    });

    $('#admins-table').on('click', '.js-delete-admin', async function () {
        var id = $(this).data('id');
        var email = $(this).data('email');
        var confirmed = await Api.confirmAction({
            title: 'Delete Administrator?',
            text: 'Are you sure you want to delete "' + email + '"?'
        });
        if (!confirmed) {
            return;
        }

        await Api.delete('admins/' + id);
        Api.notifySuccess('Administrator deleted successfully.');
        table.ajax.reload(null, false);
    });

    $form.on('submit', async function (e) {
        e.preventDefault();
        var id = $('#admin-id').val();
        var selectedRoles = [];
        $('#admin-roles-container .js-admin-role-checkbox:checked').each(function () {
            selectedRoles.push($(this).val());
        });

        var payload = {
            name: $('#admin-name').val(),
            email: $('#admin-email').val(),
            is_active: $('#admin-is-active').is(':checked'),
            roles: selectedRoles
        };

        var password = $('#admin-password').val();
        if (password) {
            payload.password = password;
        }

        if (id) {
            await Api.put('admins/' + id, payload, { form: $form[0] });
            Api.notifySuccess('Administrator updated successfully.');
        } else {
            await Api.post('admins', payload, { form: $form[0] });
            Api.notifySuccess('Administrator created successfully.');
        }

        $modal.modal('hide');
        table.ajax.reload(null, false);
    });
})(window, window.jQuery);
