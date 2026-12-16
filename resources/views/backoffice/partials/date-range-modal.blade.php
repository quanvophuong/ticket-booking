{{-- Shared Reusable Date Range Picker Modal --}}
<div class="modal fade" id="backoffice-daterange-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="backoffice-daterange-modal-title">
                    <i class="la la-calendar text-brand mr-1"></i> Select Date Range
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-3 border-right mb-3 mb-md-0">
                        <div class="small font-weight-bold text-muted text-uppercase mb-2">Quick Presets</div>
                        <div class="list-group list-group-flush">
                            <button type="button" class="list-group-item list-group-item-action py-2 px-2 small js-shared-dr-preset" data-preset="today">Today</button>
                            <button type="button" class="list-group-item list-group-item-action py-2 px-2 small js-shared-dr-preset" data-preset="last7">Last 7 Days</button>
                            <button type="button" class="list-group-item list-group-item-action py-2 px-2 small js-shared-dr-preset" data-preset="last30">Last 30 Days</button>
                            <button type="button" class="list-group-item list-group-item-action py-2 px-2 small js-shared-dr-preset" data-preset="this_month">This Month</button>
                            <button type="button" class="list-group-item list-group-item-action py-2 px-2 small js-shared-dr-preset" data-preset="next30">Next 30 Days</button>
                        </div>
                    </div>

                    <div class="col-md-9">
                        <div class="row">
                            <div class="col-sm-6 mb-3 mb-sm-0">
                                <div class="border rounded p-2 text-center bg-light">
                                    <div class="small font-weight-bold text-dark mb-2 pb-1 border-bottom">Start Date</div>
                                    <div id="shared-dr-cal-start" class="d-inline-block bg-white rounded p-1"></div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="border rounded p-2 text-center bg-light">
                                    <div class="small font-weight-bold text-dark mb-2 pb-1 border-bottom">End Date</div>
                                    <div id="shared-dr-cal-end" class="d-inline-block bg-white rounded p-1"></div>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-light border mt-3 mb-0 py-2 px-3 d-flex align-items-center justify-content-between">
                            <span class="small text-muted">Selected Range:</span>
                            <span class="font-weight-bold text-dark" id="shared-dr-preview">No range selected</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" id="shared-dr-clear">Clear</button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-brand" id="shared-dr-apply">Apply Range</button>
            </div>
        </div>
    </div>
</div>
