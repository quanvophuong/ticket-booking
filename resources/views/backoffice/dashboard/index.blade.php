@extends('backoffice.layouts.app')

@section('title', 'Dashboard')
@section('page_title', 'Backoffice Overview')

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">Dashboard</span>
@endsection

@section('content')
    @php
        /** @var \App\Models\Admin|null $admin */
        $admin = auth('admin')->user();
        $isSuper = $admin?->isSuperAdmin() ?? false;
    @endphp

    <div class="row">
        <div class="col-md-3 mb-3">
            <div class="k-portlet k-portlet--height-fluid border-left border-primary" style="border-left-width: 4px !important;">
                <div class="k-portlet__body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase font-weight-bold">Published Tickets</div>
                        <div class="h3 mb-1 mt-2 font-weight-bold text-brand" id="kpi-tickets-published">—</div>
                        <div class="small text-muted">Available Stock: <span class="font-weight-bold" id="kpi-tickets-stock">—</span></div>
                    </div>
                    <div class="text-primary opacity-75" style="font-size: 2.2rem;">
                        <i class="la la-ticket"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="k-portlet k-portlet--height-fluid border-left border-info" style="border-left-width: 4px !important;">
                <div class="k-portlet__body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase font-weight-bold">Total Orders</div>
                        <div class="h3 mb-1 mt-2 font-weight-bold text-info" id="kpi-orders-total">—</div>
                        <div class="small text-muted">Paid: <span class="font-weight-bold text-success" id="kpi-orders-paid">—</span> &middot; Pending: <span class="font-weight-bold text-warning" id="kpi-orders-pending">—</span></div>
                    </div>
                    <div class="text-info opacity-75" style="font-size: 2.2rem;">
                        <i class="la la-shopping-cart"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="k-portlet k-portlet--height-fluid border-left border-success" style="border-left-width: 4px !important;">
                <div class="k-portlet__body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase font-weight-bold">Completed Revenue (VND)</div>
                        <div class="h3 mb-1 mt-2 font-weight-bold text-success" id="kpi-payments-revenue">—</div>
                        <div class="small text-muted">Completed Tx: <span class="font-weight-bold" id="kpi-payments-completed">—</span></div>
                    </div>
                    <div class="text-success opacity-75" style="font-size: 2.2rem;">
                        <i class="la la-credit-card"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="k-portlet k-portlet--height-fluid border-left border-warning" style="border-left-width: 4px !important;">
                <div class="k-portlet__body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase font-weight-bold">Registered Customers</div>
                        <div class="h3 mb-1 mt-2 font-weight-bold text-dark" id="kpi-users-customers">—</div>
                        <div class="small text-muted">
                            Role: <span class="badge badge-{{ $isSuper ? 'danger' : 'brand' }}">{{ $isSuper ? 'Super Admin' : ($admin?->roles?->pluck('name')->implode(', ') ?: 'Admin') }}</span>
                        </div>
                    </div>
                    <div class="text-warning opacity-75" style="font-size: 2.2rem;">
                        <i class="la la-users"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-12">
            <div class="k-portlet k-portlet--height-fluid">
                <div class="k-portlet__head">
                    <div class="k-portlet__head-label">
                        <span class="k-portlet__head-icon">
                            <i class="la la-list-alt text-brand"></i>
                        </span>
                        <h3 class="k-portlet__head-title">Recent Orders</h3>
                    </div>
                    <div class="k-portlet__head-toolbar">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-refresh-dashboard">
                            <i class="la la-refresh"></i> Refresh
                        </button>
                    </div>
                </div>
                <div class="k-portlet__body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover mb-0" id="dashboard-recent-orders-table">
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Customer</th>
                                    <th>Amount (VND)</th>
                                    <th>Status</th>
                                    <th>Created At</th>
                                </tr>
                            </thead>
                            <tbody id="dashboard-recent-orders-body">
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Loading recent orders...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/modules/dashboard.js') }}"></script>
@endpush
