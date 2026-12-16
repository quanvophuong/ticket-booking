(function (window, $) {
    'use strict';

    var Api = window.BackofficeApi;
    var DT = window.BackofficeDataTable;
    var Tree = window.BackofficePermissionTree;
    var escape = Api.escapeHtml;

    var permissionTreeCache = null;
    var $modal = $('#role-modal');
    var $form = $('#role-form');

    async function ensurePermissionTree() {
        if (permissionTreeCache !== null) {
            return permissionTreeCache;
        }
        var res = await Api.get('permissions/tree');
        permissionTreeCache = Array.isArray(res && res.data) ? res.data : [];
        return permissionTreeCache;
    }

    var table = DT.create('#roles-table', {
        endpoint: 'roles',
        filterForm: '#roles-filter-form',
        searchInput: '#filter-role-search',
        columns: [
            { data: 'id' },
            {
                data: 'name',
                render: function (val, type, row) {
                    var badge = row.is_system ? ' <span class="badge badge-danger ml-1">System</span>' : '';
                    return '<strong>' + escape(val) + '</strong>' + badge;
                }
            },
            {
                data: 'description',
                orderable: false,
                render: function (val) {
                    return escape(val || '—');
                }
            },
            {
                data: 'permissions_count',
                render: function (val) {
                    return '<span class="badge badge-info">' + escape(val) + '</span>';
                }
            },
            {
                data: 'admins_count',
                render: function (val) {
                    return '<span class="badge badge-secondary">' + escape(val) + '</span>';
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
                            permission: 'roles.update',
                            icon: 'la la-edit',
                            title: 'Edit Role',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-edit-role',
                            attrs: 'data-id="' + row.id + '"'
                        }
                    ];

                    if (!row.is_system) {
                        actions.push({
                            permission: 'roles.delete',
                            icon: 'la la-trash text-danger',
                            title: 'Delete Role',
                            className: 'btn btn-sm btn-clean btn-icon btn-icon-md js-delete-role',
                            attrs: 'data-id="' + row.id + '" data-name="' + escape(row.name) + '"'
                        });
                    }

                    return DT.renderActions(actions);
                }
            }
        ]
    });

    async function openRoleModal(mode, roleId) {
        Api.clearFormErrors($form[0]);
        $form[0].reset();
        $('#role-id').val('');
        $('#role-name, #role-description').prop('disabled', false);
        $('#btn-save-role').removeClass('d-none');

        var treeData = await ensurePermissionTree();

        if (mode === 'create') {
            $('#role-modal-title').text('Create Role');
            Tree.render('#role-permission-tree', treeData, [], { disabled: false });
            $modal.modal('show');
            return;
        }

        var res = await Api.get('roles/' + roleId);
        var role = res && res.data ? res.data : {};

        $('#role-id').val(role.id || '');
        $('#role-name').val(role.name || '');
        $('#role-description').val(role.description || '');

        var lockSystemFields = Boolean(role.is_system);

        $('#role-modal-title').text('Edit Role: ' + (role.name || ''));
        $('#role-name').prop('disabled', lockSystemFields);
        $('#role-description').prop('disabled', false);

        Tree.render('#role-permission-tree', treeData, role.permissions || [], {
            disabled: lockSystemFields
        });

        $modal.modal('show');
    }

    $('#btn-reset-roles').on('click', function () {
        $('#filter-role-search').val('');
        table.ajax.reload();
    });

    $('#btn-create-role').on('click', function () {
        openRoleModal('create');
    });

    $('#roles-table').on('click', '.js-edit-role', function () {
        openRoleModal('edit', $(this).data('id'));
    });

    $('#roles-table').on('click', '.js-delete-role', async function () {
        var id = $(this).data('id');
        var name = $(this).data('name');
        var confirmed = await Api.confirmAction({
            title: 'Delete Role?',
            text: 'Are you sure you want to delete role "' + name + '"?'
        });
        if (!confirmed) {
            return;
        }

        await Api.delete('roles/' + id);
        Api.notifySuccess('Role deleted successfully.');
        table.ajax.reload(null, false);
    });

    $form.on('submit', async function (e) {
        e.preventDefault();
        var id = $('#role-id').val();
        var payload = {
            name: $('#role-name').val(),
            description: $('#role-description').val(),
            permissions: Tree.getSelected('#role-permission-tree')
        };

        if (id) {
            await Api.put('roles/' + id, payload, { form: $form[0] });
            Api.notifySuccess('Role updated successfully.');
        } else {
            await Api.post('roles', payload, { form: $form[0] });
            Api.notifySuccess('Role created successfully.');
        }

        $modal.modal('hide');
        table.ajax.reload(null, false);
    });
})(window, window.jQuery);
