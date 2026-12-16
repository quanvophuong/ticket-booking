@extends('backoffice.layouts.app')

@section('title', 'Orders')
@section('page_title', 'Orders Management')

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">Orders</span>
@endsection

@section('subheader_toolbar')
    @if (auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->can('orders.create'))
        <button type="button" class="btn btn-brand btn-sm btn-elevate" id="btn-create-order">
            <i class="la la-plus"></i> Create Order
        </button>
    @endif
@endsection

@section('content')
    <div class="k-portlet k-portlet--mobile">
        <div class="k-portlet__head">
            <div class="k-portlet__head-label">
                <span class="k-portlet__head-icon">
                    <i class="la la-shopping-cart text-brand"></i>
                </span>
                <h3 class="k-portlet__head-title">Orders &amp; Booking Pipeline</h3>
            </div>
        </div>
        <div class="k-portlet__body">
            <x-backoffice.filter-bar form-id="orders-filter-form" search-id="btn-search-orders" reset-id="btn-reset-orders">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-order-search">Keyword</label>
                    <input type="text" class="form-control" id="filter-order-search" placeholder="Order ID, customer name or email...">
                </div>
                <div class="col-md-2 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-order-status">Status</label>
                    <select class="form-control" id="filter-order-status">
                        <option value="">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="expired">Expired</option>
                    </select>
                </div>
                <div class="col-md-4 mb-2 mb-md-0">
                    <x-backoffice.date-range-input id="filter-order-date-range" label="Created Date Range" />
                </div>
            </x-backoffice.filter-bar>

            <table class="table table-striped table-bordered table-hover" id="orders-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Total Amount (VND)</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th width="130">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    {{-- Create Order Modal --}}
    <x-backoffice.modal
        id="order-create-modal"
        title="Create Manual Order"
        size="modal-lg"
        form-id="order-create-form"
        submit-id="btn-save-order"
        submit-label="Create Order"
    >
        <div class="form-row">
            <div class="form-group col-md-4">
                <label class="font-weight-bold" for="order-user-id">Customer User ID <span class="text-danger">*</span></label>
                <input type="number" class="form-control" name="user_id" id="order-user-id" min="1" required placeholder="e.g. 1">
            </div>
            <div class="form-group col-md-4">
                <label class="font-weight-bold" for="order-create-status">Initial Status</label>
                <select class="form-control" name="status" id="order-create-status">
                    <option value="pending">Pending</option>
                    <option value="paid">Paid</option>
                </select>
            </div>
            <div class="form-group col-md-4">
                <label class="font-weight-bold" for="order-payment-method">Payment Method</label>
                <select class="form-control" name="payment_method" id="order-payment-method">
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="vnpay">VNPay</option>
                    <option value="momo">MoMo</option>
                    <option value="credit_card">Credit Card</option>
                    <option value="cash">Cash</option>
                </select>
            </div>
        </div>
        <hr class="my-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="font-weight-bold mb-0">Order Items <span class="text-danger">*</span></label>
            <button type="button" class="btn btn-sm btn-outline-brand" id="btn-add-order-item">
                <i class="la la-plus"></i> Add Item
            </button>
        </div>
        <div id="order-items-container">
            <div class="form-row order-item-row mb-2">
                <div class="col-md-6">
                    <input type="number" class="form-control form-control-sm item-ticket-id" min="1" required placeholder="Ticket ID">
                </div>
                <div class="col-md-4">
                    <input type="number" class="form-control form-control-sm item-quantity" min="1" max="100" value="1" required placeholder="Quantity">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-sm btn-outline-danger btn-block btn-remove-order-item" disabled>
                        <i class="la la-trash"></i>
                    </button>
                </div>
            </div>
        </div>
    </x-backoffice.modal>

    {{-- Update Order Status Modal --}}
    <x-backoffice.modal
        id="order-edit-modal"
        title="Update Order Status"
        size="modal-md"
        form-id="order-edit-form"
        submit-id="btn-update-order"
        submit-label="Save Status"
    >
        <input type="hidden" id="edit-order-id">
        <div class="alert alert-light border small mb-3">
            <i class="la la-info-circle text-brand mr-1"></i>
            Transitioning an active order (<code>pending</code> / <code>paid</code>) to <code>cancelled</code> or <code>expired</code> will atomically restore ticket inventory.
        </div>
        <div class="form-group mb-0">
            <label class="font-weight-bold" for="edit-order-status">Order Status <span class="text-danger">*</span></label>
            <select class="form-control" name="status" id="edit-order-status" required>
                <option value="pending">Pending</option>
                <option value="paid">Paid</option>
                <option value="cancelled">Cancelled</option>
                <option value="expired">Expired</option>
            </select>
        </div>
    </x-backoffice.modal>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/modules/orders.js') }}"></script>
@endpush
