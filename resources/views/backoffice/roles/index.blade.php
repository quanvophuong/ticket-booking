@extends('backoffice.layouts.app')

@section('title', 'Roles & Permissions')
@section('page_title', 'Roles & Permissions Management')

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">Roles &amp; Permissions</span>
@endsection

@section('subheader_toolbar')
    @if (auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->can('roles.create'))
        <button type="button" class="btn btn-brand btn-sm btn-elevate" id="btn-create-role">
            <i class="la la-plus"></i> Create Role
        </button>
    @endif
@endsection

@section('content')
    <div class="k-portlet k-portlet--mobile">
        <div class="k-portlet__head">
            <div class="k-portlet__head-label">
                <h3 class="k-portlet__head-title">Administrator Roles (Guard: admin)</h3>
            </div>
        </div>
        <div class="k-portlet__body">
            <x-backoffice.filter-bar form-id="roles-filter-form" search-id="btn-search-roles" reset-id="btn-reset-roles">
                <div class="col-md-4 mb-2 mb-md-0">
                    <label class="small font-weight-bold text-muted mb-1" for="filter-role-search">Keyword</label>
                    <input type="text" class="form-control" id="filter-role-search" placeholder="Role name or description...">
                </div>
            </x-backoffice.filter-bar>

            <table class="table table-striped table-bordered table-hover" id="roles-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Role Name</th>
                        <th>Description</th>
                        <th>Permissions</th>
                        <th>Admins</th>
                        <th>Created At</th>
                        <th width="110">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    <!-- Role Modal (Create / Edit) -->
    <div class="modal fade" id="role-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
            <div class="modal-content">
                <form id="role-form" autocomplete="off">
                    <div class="modal-header">
                        <h5 class="modal-title" id="role-modal-title">Edit Role</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="role-id">

                        <div class="row">
                            <div class="col-md-5 form-group">
                                <label for="role-name">Role Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="role-name" name="name" required placeholder="e.g. Support Manager">
                            </div>
                            <div class="col-md-7 form-group">
                                <label for="role-description">Description</label>
                                <input type="text" class="form-control" id="role-description" name="description" placeholder="Short summary of role responsibilities">
                            </div>
                        </div>

                        <div class="form-group mb-0">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <label class="font-weight-bold mb-0">Permission Matrix</label>
                                <small class="text-muted">Select a module on the left to configure its child permissions on the right.</small>
                            </div>
                            <div id="role-permission-tree">
                                <div class="text-muted text-center py-4">Loading permission matrix...</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-brand" id="btn-save-role">Save Role</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/permission-tree.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/js/modules/roles.js') }}" type="text/javascript"></script>
@endpush
