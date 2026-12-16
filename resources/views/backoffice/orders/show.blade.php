@extends('backoffice.layouts.app')

@section('title', 'Order #' . $orderId)
@section('page_title', 'Order Detail #' . $orderId)

@section('breadcrumbs')
    <span class="k-content__head-breadcrumb-separator"></span>
    <a href="{{ route('backoffice.orders.index') }}" class="k-content__head-breadcrumb-link">Orders</a>
    <span class="k-content__head-breadcrumb-separator"></span>
    <span class="k-content__head-breadcrumb-link k-content__head-breadcrumb-link--active">#{{ $orderId }}</span>
@endsection

@section('subheader_toolbar')
    <a href="{{ route('backoffice.orders.index') }}" class="btn btn-secondary btn-sm">
        <i class="la la-arrow-left"></i> Back to Orders
    </a>
@endsection

@section('content')
    <div class="k-portlet" id="order-detail-container" data-order-id="{{ $orderId }}">
        <div class="k-portlet__head">
            <div class="k-portlet__head-label">
                <h3 class="k-portlet__head-title">Order #{{ $orderId }} Summary</h3>
            </div>
            <div class="k-portlet__head-toolbar" id="order-detail-status-badge">
                <span class="badge badge-secondary">Loading...</span>
            </div>
        </div>
        <div class="k-portlet__body" id="order-detail-body">
            <div class="text-center py-5 text-muted">
                <i class="la la-spinner la-spin la-2x"></i>
                <p class="mt-2 mb-0">Loading order details...</p>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/backoffice/js/modules/orders.js') }}"></script>
@endpush
