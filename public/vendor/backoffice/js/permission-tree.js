(function (window, $) {
    'use strict';

    function render(containerSelector, treeData, selectedNames, options) {
        var $container = $(containerSelector);
        var opts = options || {};
        var disabled = Boolean(opts.disabled);
        var escape = window.BackofficeApi.escapeHtml;

        if (!Array.isArray(treeData) || treeData.length === 0) {
            $container.html('<div class="text-muted text-center py-4">No permissions available.</div>');
            $container.data('permSelectedSet', new Set());
            return;
        }

        var selectedSet = new Set(Array.isArray(selectedNames) ? selectedNames : []);
        $container.data('permSelectedSet', selectedSet);

        var activeModule = treeData[0].module;

        function getTotalCount() {
            return treeData.reduce(function (sum, group) {
                return sum + (Array.isArray(group.permissions) ? group.permissions.length : 0);
            }, 0);
        }

        function getModuleStats(group) {
            var perms = Array.isArray(group.permissions) ? group.permissions : [];
            var total = perms.length;
            var selected = 0;
            perms.forEach(function (perm) {
                if (selectedSet.has(perm.name)) {
                    selected += 1;
                }
            });
            var pct = total > 0 ? Math.round((selected / total) * 100) : 0;
            return { total: total, selected: selected, pct: pct };
        }

        function getProgressClass(selected, total) {
            if (total > 0 && selected === total) {
                return 'bg-success';
            }
            if (selected > 0) {
                return 'bg-primary';
            }
            return 'bg-secondary';
        }

        function getBadgeClass(selected, total) {
            if (total > 0 && selected === total) {
                return 'badge-success';
            }
            if (selected > 0) {
                return 'badge-primary';
            }
            return 'badge-light text-muted border';
        }

        function buildShell() {
            var html = '';

            // Top Overall Progress Summary Bar
            html += '<div class="border rounded bg-light p-3 mb-3">';
            html += '<div class="d-flex flex-wrap align-items-center justify-content-between mb-2">';
            html += '<div>';
            html += '<span class="font-weight-bold text-dark">Overall Access Coverage: </span>';
            html += '<span class="badge badge-pill badge-primary ml-1 js-overall-badge">0 / 0</span>';
            html += '<small class="text-muted ml-2 js-overall-percent">(0%)</small>';
            html += '</div>';
            if (!disabled) {
                html += '<div class="btn-group btn-group-sm" role="group">';
                html += '<button type="button" class="btn btn-outline-primary js-select-all-global">Select All</button>';
                html += '<button type="button" class="btn btn-outline-secondary js-clear-all-global">Clear All</button>';
                html += '</div>';
            }
            html += '</div>';
            html += '<div class="progress" style="height: 8px;">';
            html += '<div class="progress-bar js-overall-progress" role="progressbar" style="width: 0%;"></div>';
            html += '</div>';
            html += '</div>';

            // Split Master-Detail Panel: Left (Parent Modules) | Right (Child Permissions + Module Progress)
            html += '<div class="row no-gutters border rounded overflow-hidden" style="min-height: 360px;">';

            // Left Column: Parent Modules
            html += '<div class="col-md-5 col-lg-4 border-right bg-light" style="max-height: 430px; overflow-y: auto;">';
            html += '<div class="list-group list-group-flush js-module-list">';

            treeData.forEach(function (group) {
                var moduleKey = String(group.module || '');
                var isActive = moduleKey === activeModule;
                html += '<div class="list-group-item list-group-item-action js-module-item ' + (isActive ? 'active' : '') + '" data-module="' + escape(moduleKey) + '" style="cursor: pointer; padding: 0.85rem 1rem;">';
                html += '<div class="d-flex align-items-center justify-content-between mb-2">';
                html += '<div class="d-flex align-items-center">';
                html += '<input type="checkbox" class="js-parent-checkbox mr-2" data-module="' + escape(moduleKey) + '" ' + (disabled ? 'disabled' : '') + ' style="width: 16px; height: 16px; cursor: pointer;">';
                html += '<span class="font-weight-bold js-module-title">' + escape(group.label || moduleKey) + '</span>';
                html += '</div>';
                html += '<span class="badge js-module-badge" data-module="' + escape(moduleKey) + '">0/0</span>';
                html += '</div>';
                html += '<div class="progress" style="height: 5px; background-color: rgba(0,0,0,0.08);">';
                html += '<div class="progress-bar js-module-mini-progress" data-module="' + escape(moduleKey) + '" role="progressbar" style="width: 0%;"></div>';
                html += '</div>';
                html += '</div>';
            });

            html += '</div>';
            html += '</div>';

            // Right Column: Active Module Child Permissions
            html += '<div class="col-md-7 col-lg-8 bg-white p-3 d-flex flex-column" style="max-height: 430px; overflow-y: auto;">';
            html += '<div class="js-right-panel"></div>';
            html += '</div>';

            html += '</div>';

            $container.html(html);
        }

        function renderRightPanel() {
            var group = treeData.find(function (g) {
                return g.module === activeModule;
            }) || treeData[0];

            var stats = getModuleStats(group);
            var perms = Array.isArray(group.permissions) ? group.permissions : [];
            var barClass = getProgressClass(stats.selected, stats.total);

            var html = '';
            html += '<div class="border-bottom pb-3 mb-3">';
            html += '<div class="d-flex flex-wrap align-items-center justify-content-between mb-2">';
            html += '<div>';
            html += '<h6 class="font-weight-bold mb-0 text-dark">' + escape(group.label || group.module) + '</h6>';
            html += '<small class="text-muted">Manage granular permissions for this module</small>';
            html += '</div>';
            html += '<div class="d-flex align-items-center">';
            html += '<span class="badge ' + getBadgeClass(stats.selected, stats.total) + ' px-2 py-1 mr-2">' + stats.selected + ' / ' + stats.total + '</span>';
            if (!disabled) {
                if (stats.selected < stats.total) {
                    html += '<button type="button" class="btn btn-sm btn-outline-primary js-module-select-all" data-module="' + escape(group.module) + '">Select All</button>';
                } else {
                    html += '<button type="button" class="btn btn-sm btn-outline-secondary js-module-clear-all" data-module="' + escape(group.module) + '">Deselect All</button>';
                }
            }
            html += '</div>';
            html += '</div>';
            html += '<div class="progress" style="height: 8px;">';
            html += '<div class="progress-bar ' + barClass + '" role="progressbar" style="width: ' + stats.pct + '%;" aria-valuenow="' + stats.pct + '" aria-valuemin="0" aria-valuemax="100"></div>';
            html += '</div>';
            html += '</div>';

            html += '<div class="list-group">';
            perms.forEach(function (perm) {
                var permName = String(perm.name || '');
                var isChecked = selectedSet.has(permName);
                var rowBg = isChecked ? 'background-color: #f4f7ff; border-color: #c5d4ff;' : '';

                html += '<label class="list-group-item list-group-item-action d-flex align-items-center justify-content-between mb-2 rounded border" style="cursor: ' + (disabled ? 'default' : 'pointer') + '; ' + rowBg + '">';
                html += '<div class="d-flex align-items-center">';
                html += '<input type="checkbox" class="js-child-checkbox mr-3" value="' + escape(permName) + '" ' + (isChecked ? 'checked' : '') + ' ' + (disabled ? 'disabled' : '') + ' style="width: 17px; height: 17px; cursor: pointer;">';
                html += '<div>';
                html += '<div class="font-weight-bold text-dark">' + escape(perm.display_name || permName) + '</div>';
                html += '<small class="text-muted"><code>' + escape(permName) + '</code></small>';
                html += '</div>';
                html += '</div>';
                html += isChecked
                    ? '<span class="badge badge-success">Enabled</span>'
                    : '<span class="badge badge-light text-muted border">Disabled</span>';
                html += '</label>';
            });
            html += '</div>';

            $container.find('.js-right-panel').html(html);
        }

        function syncAllIndicators() {
            var totalAll = getTotalCount();
            var selectedAll = selectedSet.size;
            var overallPct = totalAll > 0 ? Math.round((selectedAll / totalAll) * 100) : 0;

            $container.find('.js-overall-badge')
                .text(selectedAll + ' / ' + totalAll)
                .removeClass('badge-primary badge-success badge-secondary')
                .addClass(selectedAll === totalAll && totalAll > 0 ? 'badge-success' : (selectedAll > 0 ? 'badge-primary' : 'badge-secondary'));
            $container.find('.js-overall-percent').text('(' + overallPct + '%)');
            $container.find('.js-overall-progress')
                .css('width', overallPct + '%')
                .removeClass('bg-success bg-primary bg-secondary')
                .addClass(getProgressClass(selectedAll, totalAll));

            treeData.forEach(function (group) {
                var stats = getModuleStats(group);
                var $item = $container.find('.js-module-item[data-module="' + group.module + '"]');
                var $cb = $item.find('.js-parent-checkbox');
                var $badge = $item.find('.js-module-badge');
                var $bar = $item.find('.js-module-mini-progress');
                var isActive = group.module === activeModule;

                $item.toggleClass('active', isActive);
                if (isActive) {
                    $item.css({ 'background-color': '#5d78ff', 'border-color': '#5d78ff', 'color': '#ffffff' });
                } else {
                    $item.css({ 'background-color': '', 'border-color': '', 'color': '' });
                }

                if (stats.selected === 0) {
                    $cb.prop('checked', false).prop('indeterminate', false);
                } else if (stats.selected === stats.total) {
                    $cb.prop('checked', true).prop('indeterminate', false);
                } else {
                    $cb.prop('checked', false).prop('indeterminate', true);
                }

                $badge.text(stats.selected + '/' + stats.total)
                    .removeClass('badge-success badge-primary badge-light text-muted border badge-dark')
                    .addClass(isActive ? 'badge-light text-dark' : getBadgeClass(stats.selected, stats.total));

                $bar.css('width', stats.pct + '%')
                    .removeClass('bg-success bg-primary bg-secondary bg-white')
                    .addClass(isActive ? 'bg-white' : getProgressClass(stats.selected, stats.total));
            });

            renderRightPanel();
        }

        buildShell();
        syncAllIndicators();

        $container.off('.permTree');

        $container.on('click.permTree', '.js-module-item', function (e) {
            if ($(e.target).is('.js-parent-checkbox')) {
                return;
            }
            activeModule = $(this).data('module');
            syncAllIndicators();
        });

        $container.on('change.permTree', '.js-parent-checkbox', function (e) {
            e.stopPropagation();
            if (disabled) {
                return;
            }
            var mod = $(this).data('module');
            activeModule = mod;
            var checked = $(this).is(':checked');
            var group = treeData.find(function (g) {
                return g.module === mod;
            });
            if (group && Array.isArray(group.permissions)) {
                group.permissions.forEach(function (perm) {
                    if (checked) {
                        selectedSet.add(perm.name);
                    } else {
                        selectedSet.delete(perm.name);
                    }
                });
            }
            syncAllIndicators();
        });

        $container.on('change.permTree', '.js-child-checkbox', function () {
            if (disabled) {
                return;
            }
            var val = $(this).val();
            if ($(this).is(':checked')) {
                selectedSet.add(val);
            } else {
                selectedSet.delete(val);
            }
            syncAllIndicators();
        });

        $container.on('click.permTree', '.js-module-select-all', function () {
            var mod = $(this).data('module');
            var group = treeData.find(function (g) {
                return g.module === mod;
            });
            if (group && Array.isArray(group.permissions)) {
                group.permissions.forEach(function (perm) {
                    selectedSet.add(perm.name);
                });
            }
            syncAllIndicators();
        });

        $container.on('click.permTree', '.js-module-clear-all', function () {
            var mod = $(this).data('module');
            var group = treeData.find(function (g) {
                return g.module === mod;
            });
            if (group && Array.isArray(group.permissions)) {
                group.permissions.forEach(function (perm) {
                    selectedSet.delete(perm.name);
                });
            }
            syncAllIndicators();
        });

        $container.on('click.permTree', '.js-select-all-global', function () {
            treeData.forEach(function (group) {
                (group.permissions || []).forEach(function (perm) {
                    selectedSet.add(perm.name);
                });
            });
            syncAllIndicators();
        });

        $container.on('click.permTree', '.js-clear-all-global', function () {
            selectedSet.clear();
            syncAllIndicators();
        });
    }

    function getSelected(containerSelector) {
        var selectedSet = $(containerSelector).data('permSelectedSet');
        if (selectedSet instanceof Set) {
            return Array.from(selectedSet);
        }
        return [];
    }

    window.BackofficePermissionTree = {
        render: render,
        getSelected: getSelected
    };
})(window, window.jQuery);
