@extends('backoffice.layouts.app')

@section('title', 'Payments')
@section('page_title', 'Payment Transactions')

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">Payments</span>
@endsection

@section('subheader_toolbar')
    @if (auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->can('payments.create'))
        <button type="button" class="btn btn-brand btn-sm btn-elevate" id="btn-create-payment">
            <i class="la la-plus"></i> Record Payment
        </button>
    @endif
@endsection

@section('content')
    <div class="k-portlet k-portlet--mobile">
        <div class="k-portlet__head">
            <div class="k-portlet__head-label">
                <span class="k-portlet__head-icon">
                    <i class="la la-credit-card text-brand"></i>
                </span>
                <h3 class="k-portlet__head-title">Payments Ledger</h3>
            </div>
        </div>
        <div class="k-portlet__body">
            <x-backoffice.filter-bar form-id="payments-filter-form" search-id="btn-search-payments" reset-id="btn-reset-payments">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-payment-search">Keyword</label>
                    <input type="text" class="form-control" id="filter-payment-search" placeholder="Tx ref, order ID or customer...">
                </div>
                <div class="col-md-2 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-payment-status">Status</label>
                    <select class="form-control" id="filter-payment-status">
                        <option value="">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="completed">Completed</option>
                        <option value="failed">Failed</option>
                        <option value="refunded">Refunded</option>
                    </select>
                </div>
                <div class="col-md-2 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-payment-method">Method</label>
                    <select class="form-control" id="filter-payment-method">
                        <option value="">All Methods</option>
                        <option value="vnpay">VNPay</option>
                        <option value="momo">MoMo</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="credit_card">Credit Card</option>
                        <option value="e_wallet">E-Wallet</option>
                        <option value="cash">Cash</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <x-backoffice.date-range-input id="filter-payment-date-range" label="Created Date Range" />
                </div>
            </x-backoffice.filter-bar>

            <table class="table table-striped table-bordered table-hover" id="payments-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Order / Customer</th>
                        <th>Method</th>
                        <th>Transaction Ref</th>
                        <th>Amount (VND)</th>
                        <th>Status</th>
                        <th>Paid At</th>
                        <th>Created At</th>
                        <th width="110">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    {{-- Create / Edit Payment Modal --}}
    <x-backoffice.modal
        id="payment-modal"
        title="Record Payment"
        size="modal-md"
        form-id="payment-form"
        submit-id="btn-save-payment"
        submit-label="Save Payment"
    >
        <input type="hidden" id="payment-id">

        <div class="form-group" id="payment-order-id-group">
            <label class="font-weight-bold" for="payment-order-id">Order ID <span class="text-danger">*</span></label>
            <input type="number" class="form-control" name="order_id" id="payment-order-id" min="1" required placeholder="Enter Order ID">
        </div>

        <div class="form-row">
            <div class="form-group col-md-6">
                <label class="font-weight-bold" for="payment-method">Payment Method <span class="text-danger">*</span></label>
                <select class="form-control" name="payment_method" id="payment-method" required>
                    <option value="vnpay">VNPay</option>
                    <option value="momo">MoMo</option>
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="credit_card">Credit Card</option>
                    <option value="e_wallet">E-Wallet</option>
                    <option value="cash">Cash</option>
                </select>
            </div>
            <div class="form-group col-md-6">
                <label class="font-weight-bold" for="payment-status">Status <span class="text-danger">*</span></label>
                <select class="form-control" name="status" id="payment-status" required>
                    <option value="pending">Pending</option>
                    <option value="completed">Completed</option>
                    <option value="failed">Failed</option>
                    <option value="refunded">Refunded</option>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group col-md-6 mb-md-0">
                <label class="font-weight-bold" for="payment-amount">Amount (VND) <span class="text-danger">*</span></label>
                <input type="number" class="form-control" name="amount" id="payment-amount" min="0.01" step="0.01" required>
            </div>
            <div class="form-group col-md-6 mb-0">
                <label class="font-weight-bold" for="payment-tx-ref">Transaction Ref</label>
                <input type="text" class="form-control" name="transaction_ref" id="payment-tx-ref" placeholder="Auto-generated if empty">
            </div>
        </div>
    </x-backoffice.modal>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/modules/payments.js') }}"></script>
@endpush
