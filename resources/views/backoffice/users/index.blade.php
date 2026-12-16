@extends('backoffice.layouts.app')

@section('title', 'Users (Customers)')
@section('page_title', 'Customers Management')

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">Users</span>
@endsection

@section('subheader_toolbar')
    @if (auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->can('users.create'))
        <button type="button" class="btn btn-brand btn-sm btn-elevate" id="btn-create-user">
            <i class="la la-plus"></i> Create User
        </button>
    @endif
@endsection

@section('content')
    <div class="k-portlet k-portlet--mobile">
        <div class="k-portlet__head">
            <div class="k-portlet__head-label">
                <h3 class="k-portlet__head-title">Registered Storefront Users</h3>
            </div>
        </div>
        <div class="k-portlet__body">
            <x-backoffice.filter-bar form-id="users-filter-form" search-id="btn-search-users" reset-id="btn-reset-users">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-user-search">Keyword</label>
                    <input type="text" class="form-control" id="filter-user-search" placeholder="Name or email...">
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-user-role">Role</label>
                    <select class="form-control" id="filter-user-role">
                        <option value="">All Roles</option>
                        <option value="customer">Customer</option>
                        <option value="admin">Legacy Admin</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-user-verified">Verification</label>
                    <select class="form-control" id="filter-user-verified">
                        <option value="">All Verification</option>
                        <option value="1">Verified</option>
                        <option value="0">Unverified</option>
                    </select>
                </div>
            </x-backoffice.filter-bar>

            <table class="table table-striped table-bordered table-hover" id="users-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Verified</th>
                        <th>Orders</th>
                        <th>Created At</th>
                        <th width="110">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    <!-- User Modal (Create / Edit) -->
    <div class="modal fade" id="user-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">
                <form id="user-form" autocomplete="off">
                    <div class="modal-header">
                        <h5 class="modal-title" id="user-modal-title">User</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="user-id">

                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label for="user-name">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="user-name" name="name" required>
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="user-email">Email Address <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="user-email" name="email" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label for="user-password">
                                    Password <span class="text-danger" id="user-password-required">*</span>
                                </label>
                                <input type="password" class="form-control" id="user-password" name="password" placeholder="Min 8 characters">
                                <small class="form-text text-muted d-none" id="user-password-hint">Leave blank to keep current password.</small>
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="user-role">Role</label>
                                <select class="form-control" id="user-role" name="role">
                                    <option value="customer">Customer</option>
                                    <option value="admin">Legacy Admin</option>
                                </select>
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Email Status</label>
                                <div class="mt-2">
                                    <label class="k-checkbox k-checkbox--brand">
                                        <input type="checkbox" id="user-is-verified" name="is_verified" value="1" checked>
                                        <span></span> Verified
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-brand" id="btn-save-user">Save User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Customer Orders Modal -->
    <div class="modal fade" id="user-orders-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="user-orders-modal-title">Customer Orders</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between bg-light border rounded p-3 mb-3">
                        <div class="mb-2 mb-md-0">
                            <div class="font-weight-bold text-dark" id="user-orders-customer-name">—</div>
                            <small class="text-muted" id="user-orders-customer-email">—</small>
                        </div>
                        <form id="user-orders-filter-form" class="form-inline" autocomplete="off">
                            <input type="text" class="form-control form-control-sm mr-2" id="filter-user-orders-search" placeholder="Order ID or key...">
                            <select class="form-control form-control-sm mr-2" id="filter-user-orders-status">
                                <option value="">All Order Statuses</option>
                                <option value="pending">Pending</option>
                                <option value="paid">Paid</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="expired">Expired</option>
                            </select>
                            <button type="submit" class="btn btn-sm btn-brand">
                                <i class="la la-search"></i> Search
                            </button>
                        </form>
                    </div>

                    <table class="table table-striped table-bordered table-hover" id="user-orders-table" style="width: 100%;">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Tickets</th>
                                <th>Total Amount (VND)</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th>Created At</th>
                            </tr>
                        </thead>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/modules/users.js') }}" type="text/javascript"></script>
@endpush
