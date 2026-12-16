@extends('backoffice.layouts.app')

@section('title', 'Tickets')
@section('page_title', 'Ticket Inventory Management')

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">Tickets</span>
@endsection

@section('subheader_toolbar')
    @if (auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->can('tickets.create'))
        <button type="button" class="btn btn-brand btn-sm btn-elevate" id="btn-create-ticket">
            <i class="la la-plus"></i> Create Ticket
        </button>
    @endif
@endsection

@section('content')
    <div class="k-portlet k-portlet--mobile">
        <div class="k-portlet__head">
            <div class="k-portlet__head-label">
                <h3 class="k-portlet__head-title">Event Tickets &amp; Stock</h3>
            </div>
        </div>
        <div class="k-portlet__body">
            <x-backoffice.filter-bar form-id="tickets-filter-form" search-id="btn-search-tickets" reset-id="btn-reset-tickets">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-ticket-search">Keyword</label>
                    <input type="text" class="form-control" id="filter-ticket-search" placeholder="Title or venue...">
                </div>
                <div class="col-md-2 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-ticket-status">Status</label>
                    <select class="form-control" id="filter-ticket-status">
                        <option value="">All Statuses</option>
                        <option value="published">Published</option>
                        <option value="draft">Draft</option>
                        <option value="sold_out">Sold Out</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="col-md-4 mb-2 mb-md-0">
                    <x-backoffice.date-range-input id="filter-ticket-date-range" label="Sale Date Range" />
                </div>
            </x-backoffice.filter-bar>

            <table class="table table-striped table-bordered table-hover" id="tickets-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title &amp; Venue</th>
                        <th>Price (VND)</th>
                        <th>Stock (Avail / Total)</th>
                        <th>Sale Start</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th width="110">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    <!-- Ticket Modal (Create / Edit) -->
    <div class="modal fade" id="ticket-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">
                <form id="ticket-form" autocomplete="off">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ticket-modal-title">Ticket</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="ticket-id">

                        <div class="row">
                            <div class="col-md-7 form-group">
                                <label for="ticket-title">Event / Ticket Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="ticket-title" name="title" required>
                            </div>
                            <div class="col-md-5 form-group">
                                <label for="ticket-venue">Venue</label>
                                <input type="text" class="form-control" id="ticket-venue" name="venue">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="ticket-price">Price (VND) <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" class="form-control" id="ticket-price" name="price" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="ticket-total-stock">Total Stock <span class="text-danger">*</span></label>
                                <input type="number" min="1" class="form-control" id="ticket-total-stock" name="total_stock" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="ticket-available-stock">Available Stock</label>
                                <input type="number" min="0" class="form-control" id="ticket-available-stock" name="available_stock">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="ticket-sale-start">Sale Start At <span class="text-danger">*</span></label>
                                <input type="datetime-local" class="form-control" id="ticket-sale-start" name="sale_start_at" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="ticket-sale-end">Sale End At</label>
                                <input type="datetime-local" class="form-control" id="ticket-sale-end" name="sale_end_at">
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="ticket-event-date">Event Date</label>
                                <input type="datetime-local" class="form-control" id="ticket-event-date" name="event_date">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="ticket-status">Status <span class="text-danger">*</span></label>
                                <select class="form-control" id="ticket-status" name="status" required>
                                    <option value="draft">Draft</option>
                                    <option value="published">Published</option>
                                    <option value="sold_out">Sold Out</option>
                                    <option value="cancelled">Cancelled</option>
                                </select>
                            </div>
                            <div class="col-md-8 form-group">
                                <label for="ticket-description">Description</label>
                                <textarea class="form-control" id="ticket-description" name="description" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-brand" id="btn-save-ticket">Save Ticket</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/modules/tickets.js') }}" type="text/javascript"></script>
@endpush
