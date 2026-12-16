@extends('backoffice.layouts.app')

@section('title', 'Administrators')
@section('page_title', 'Administrators Management')

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">Administrators</span>
@endsection

@section('subheader_toolbar')
    @if (auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->can('admins.create'))
        <button type="button" class="btn btn-brand btn-sm btn-elevate" id="btn-create-admin">
            <i class="la la-plus"></i> Create Admin
        </button>
    @endif
@endsection

@section('content')
    <div class="k-portlet k-portlet--mobile">
        <div class="k-portlet__head">
            <div class="k-portlet__head-label">
                <h3 class="k-portlet__head-title">Backoffice Administrator Accounts</h3>
            </div>
        </div>
        <div class="k-portlet__body">
            <x-backoffice.filter-bar form-id="admins-filter-form" search-id="btn-search-admins" reset-id="btn-reset-admins">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-admin-search">Keyword</label>
                    <input type="text" class="form-control" id="filter-admin-search" placeholder="Name or email...">
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-admin-active">Status</label>
                    <select class="form-control" id="filter-admin-active">
                        <option value="">All Statuses</option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-admin-role">Role</label>
                    <select class="form-control" id="filter-admin-role">
                        <option value="">All Roles</option>
                    </select>
                </div>
            </x-backoffice.filter-bar>

            <table class="table table-striped table-bordered table-hover" id="admins-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Roles</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Created At</th>
                        <th width="140">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    <!-- Admin Modal (Create / Edit / View) -->
    <div class="modal fade" id="admin-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">
                <form id="admin-form" autocomplete="off">
                    <div class="modal-header">
                        <h5 class="modal-title" id="admin-modal-title">Administrator</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="admin-id">

                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label for="admin-name">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="admin-name" name="name" required>
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="admin-email">Email Address <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="admin-email" name="email" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label for="admin-password">
                                    Password <span class="text-danger" id="admin-password-required">*</span>
                                </label>
                                <input type="password" class="form-control" id="admin-password" name="password" placeholder="Min 8 characters">
                                <small class="form-text text-muted d-none" id="admin-password-hint">Leave blank to keep current password.</small>
                            </div>
                            <div class="col-md-6 form-group">
                                <label>Account Status</label>
                                <div class="mt-2">
                                    <label class="k-checkbox k-checkbox--brand">
                                        <input type="checkbox" id="admin-is-active" name="is_active" value="1" checked>
                                        <span></span> Active Administrator
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="form-group mb-0">
                            <label class="font-weight-bold">Assigned Roles <span class="text-danger">*</span></label>
                            <div id="admin-roles-container" class="border rounded p-3">
                                <div class="text-muted">Loading roles...</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-brand" id="btn-save-admin">Save Administrator</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/modules/admins.js') }}" type="text/javascript"></script>
@endpush
