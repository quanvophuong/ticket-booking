(function (window, $) {
    'use strict';

    var $modal = $('#backoffice-daterange-modal');
    var $calStart = $('#shared-dr-cal-start');
    var $calEnd = $('#shared-dr-cal-end');
    var $preview = $('#shared-dr-preview');

    var activeInput = null;
    var activeOnChange = null;
    var startVal = '';
    var endVal = '';
    var initialized = false;

    function updatePreview() {
        if (startVal && endVal) {
            $preview.html('<span class="badge badge-primary px-2 py-1">' + startVal + '</span> <span class="mx-1">&rarr;</span> <span class="badge badge-primary px-2 py-1">' + endVal + '</span>');
        } else {
            $preview.html('<span class="text-muted">No range selected</span>');
        }
    }

    function syncTargetInput($input, from, to) {
        if (!$input || !$input.length) {
            return;
        }

        var $clearBtn = $input.closest('.js-date-range-group').find('.js-date-range-clear');

        if (from && to) {
            $input.val(from + ' - ' + to);
            $input.data('from', from);
            $input.data('to', to);
            $clearBtn.removeClass('d-none');
        } else {
            $input.val('');
            $input.data('from', '');
            $input.data('to', '');
            $clearBtn.addClass('d-none');
        }
    }

    function ensureModalInitialized() {
        if (initialized || !$modal.length || !$ || !$.fn || !$.fn.datepicker) {
            return;
        }
        initialized = true;

        $calStart.datepicker({
            format: 'yyyy-mm-dd',
            todayHighlight: true
        }).on('changeDate', function (e) {
            startVal = window.moment(e.date).format('YYYY-MM-DD');
            if (!endVal || endVal < startVal) {
                endVal = startVal;
                $calEnd.datepicker('update', endVal);
            }
            updatePreview();
        });

        $calEnd.datepicker({
            format: 'yyyy-mm-dd',
            todayHighlight: true
        }).on('changeDate', function (e) {
            endVal = window.moment(e.date).format('YYYY-MM-DD');
            if (!startVal || startVal > endVal) {
                startVal = endVal;
                $calStart.datepicker('update', startVal);
            }
            updatePreview();
        });

        $modal.on('click', '.js-shared-dr-preset', function () {
            var preset = $(this).data('preset');
            var today = window.moment();

            if (preset === 'today') {
                startVal = today.format('YYYY-MM-DD');
                endVal = startVal;
            } else if (preset === 'last7') {
                startVal = today.clone().subtract(6, 'days').format('YYYY-MM-DD');
                endVal = today.format('YYYY-MM-DD');
            } else if (preset === 'last30') {
                startVal = today.clone().subtract(29, 'days').format('YYYY-MM-DD');
                endVal = today.format('YYYY-MM-DD');
            } else if (preset === 'this_month') {
                startVal = today.clone().startOf('month').format('YYYY-MM-DD');
                endVal = today.clone().endOf('month').format('YYYY-MM-DD');
            } else if (preset === 'next30') {
                startVal = today.format('YYYY-MM-DD');
                endVal = today.clone().add(29, 'days').format('YYYY-MM-DD');
            }

            $calStart.datepicker('update', startVal);
            $calEnd.datepicker('update', endVal);
            updatePreview();
        });

        $('#shared-dr-clear').on('click', function () {
            startVal = '';
            endVal = '';
            $calStart.datepicker('clearDates');
            $calEnd.datepicker('clearDates');
            updatePreview();

            if (activeInput) {
                syncTargetInput(activeInput, '', '');
                if (typeof activeOnChange === 'function') {
                    activeOnChange({ from: '', to: '' });
                }
            }
            $modal.modal('hide');
        });

        $('#shared-dr-apply').on('click', function () {
            if (activeInput) {
                syncTargetInput(activeInput, startVal, endVal);
                if (typeof activeOnChange === 'function') {
                    activeOnChange({ from: startVal, to: endVal });
                }
            }
            $modal.modal('hide');
        });
    }

    function openForInput($input, onChange) {
        ensureModalInitialized();

        activeInput = $input;
        activeOnChange = onChange || null;
        startVal = String($input.data('from') || '');
        endVal = String($input.data('to') || '');

        var title = $input.data('title') || 'Select Date Range';
        $('#backoffice-daterange-modal-title').html('<i class="la la-calendar text-brand mr-1"></i> ' + window.BackofficeApi.escapeHtml(title));

        if (startVal) {
            $calStart.datepicker('update', startVal);
        } else {
            $calStart.datepicker('clearDates');
        }

        if (endVal) {
            $calEnd.datepicker('update', endVal);
        } else {
            $calEnd.datepicker('clearDates');
        }

        updatePreview();
        $modal.modal('show');
    }

    function init(inputSelector, options) {
        var $input = $(inputSelector);
        if (!$input.length) {
            return null;
        }

        var opts = options || {};
        var onChange = typeof opts.onChange === 'function' ? opts.onChange : null;

        $input.off('click.dr').on('click.dr', function () {
            openForInput($input, onChange);
        });

        $input.closest('.js-date-range-group').find('.js-date-range-open').off('click.dr').on('click.dr', function () {
            openForInput($input, onChange);
        });

        $input.closest('.js-date-range-group').find('.js-date-range-clear').off('click.dr').on('click.dr', function () {
            syncTargetInput($input, '', '');
            if (onChange) {
                onChange({ from: '', to: '' });
            }
        });

        return {
            getRange: function () {
                return {
                    from: String($input.data('from') || ''),
                    to: String($input.data('to') || '')
                };
            },
            clear: function () {
                syncTargetInput($input, '', '');
            }
        };
    }

    window.BackofficeDateRangePicker = {
        init: init
    };
})(window, window.jQuery);
