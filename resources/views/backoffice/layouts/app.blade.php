@php
    /** @var \App\Models\Admin|null $currentAdmin */
    $currentAdmin = auth('admin')->user();
    $isSuperAdmin = $currentAdmin?->isSuperAdmin() ?? false;
    $grantedPermissions = $isSuperAdmin
        ? \App\Support\BackofficePermissionCatalog::names()
        : (! empty($currentAdmin) ? $currentAdmin->getAllPermissions()->pluck('name')->values()->all() : []);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>@yield('title', 'Dashboard') | Ticket Booking Backoffice</title>
    <meta name="description" content="Ticket Booking Backoffice Administration Portal">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <script src="https://ajax.googleapis.com/ajax/libs/webfont/1.6.16/webfont.js"></script>
    <script>
        if (window.WebFont) {
            WebFont.load({
                google: { families: ["Poppins:300,400,500,600,700"] },
                active: function () { sessionStorage.fonts = true; }
            });
        }
    </script>

    <link href="{{ asset('vendor/backoffice/assets/vendors/general/perfect-scrollbar/css/perfect-scrollbar.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/general/bootstrap-datepicker/dist/css/bootstrap-datepicker3.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/general/bootstrap-select/dist/css/bootstrap-select.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/general/animate.css/animate.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/general/toastr/build/toastr.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/general/sweetalert2/dist/sweetalert2.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/custom/datatables/datatables.bundle.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/custom/vendors/line-awesome/css/line-awesome.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/custom/vendors/flaticon/flaticon.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/custom/vendors/flaticon2/flaticon.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/custom/vendors/fontawesome5/css/all.min.css') }}" rel="stylesheet" type="text/css" />

    <link href="{{ asset('vendor/backoffice/assets/demo/default/base/style.bundle.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/demo/default/skins/header/base/light.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/demo/default/skins/header/menu/light.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/demo/default/skins/brand/navy.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/demo/default/skins/aside/navy.min.css') }}" rel="stylesheet" type="text/css" />

    <link rel="shortcut icon" href="{{ asset('vendor/backoffice/assets/media/logos/favicon.ico') }}" />
    @stack('styles')
</head>
<body class="k-header--fixed k-header-mobile--fixed k-aside--enabled k-aside--fixed">

    <!-- begin:: Header Mobile -->
    <div id="k_header_mobile" class="k-header-mobile k-header-mobile--fixed">
        <div class="k-header-mobile__logo">
            <a href="{{ route('backoffice.dashboard') }}">
                <img alt="Ticket Booking" src="{{ asset('vendor/backoffice/assets/media/logos/logo-6.png') }}" />
            </a>
        </div>
        <div class="k-header-mobile__toolbar">
            <button class="k-header-mobile__toolbar-toggler k-header-mobile__toolbar-toggler--left" id="k_aside_mobile_toggler"><span></span></button>
            <button class="k-header-mobile__toolbar-topbar-toggler" id="k_header_mobile_topbar_toggler"><i class="flaticon-more"></i></button>
        </div>
    </div>
    <!-- end:: Header Mobile -->

    <div class="k-grid k-grid--hor k-grid--root">
        <div class="k-grid__item k-grid__item--fluid k-grid k-grid--ver k-page">

            @include('backoffice.partials.sidebar', ['currentAdmin' => $currentAdmin, 'isSuperAdmin' => $isSuperAdmin])

            <div class="k-grid__item k-grid__item--fluid k-grid k-grid--hor k-wrapper" id="k_wrapper">

                @include('backoffice.partials.topbar', ['currentAdmin' => $currentAdmin, 'isSuperAdmin' => $isSuperAdmin])

                <!-- begin:: Content -->
                <div class="k-content k-grid__item k-grid__item--fluid k-grid k-grid--hor" id="k_content">
                    <!-- begin:: Content Head -->
                    <div class="k-content__head k-grid__item">
                        <div class="k-content__head-main">
                            <h3 class="k-content__head-title">@yield('page_title', 'Dashboard')</h3>
                            <div class="k-content__head-breadcrumbs">
                                <a href="{{ route('backoffice.dashboard') }}" class="k-content__head-breadcrumb-home"><i class="flaticon2-shelter"></i></a>
                                @yield('breadcrumbs')
                            </div>
                        </div>
                        <div class="k-content__head-toolbar">
                            <div class="k-content__head-wrapper">
                                @yield('subheader_toolbar')
                            </div>
                        </div>
                    </div>
                    <!-- end:: Content Head -->

                    <!-- begin:: Content Body -->
                    <div class="k-content__body k-grid__item k-grid__item--fluid" id="k_content_body">
                        @include('backoffice.partials.alerts')
                        @yield('content')
                    </div>
                    <!-- end:: Content Body -->
                </div>
                <!-- end:: Content -->

                <!-- begin:: Footer -->
                <div class="k-footer k-grid__item k-grid k-grid--desktop k-grid--ver-desktop">
                    <div class="k-footer__copyright">
                        {{ now()->year }}&nbsp;&copy;&nbsp;<a href="{{ route('backoffice.dashboard') }}" class="k-link">Ticket Booking Backoffice</a>
                    </div>
                    <div class="k-footer__menu">
                        <span class="k-footer__menu-link">Environment: {{ app()->environment() }}</span>
                    </div>
                </div>
                <!-- end:: Footer -->

            </div>
        </div>
    </div>

    <div id="k_scrolltop" class="k-scrolltop">
        <i class="la la-arrow-up"></i>
    </div>

    @include('backoffice.partials.date-range-modal')

    <script>
        var KEENAppOptions = {
            colors: {
                state: {
                    brand: "#5d78ff",
                    metal: "#c4c5d6",
                    light: "#ffffff",
                    accent: "#00c5dc",
                    primary: "#5867dd",
                    success: "#34bfa3",
                    info: "#36a3f7",
                    warning: "#ffb822",
                    danger: "#fd3995",
                    focus: "#9816f4"
                },
                base: {
                    label: ["#c5cbe3", "#a1a8c3", "#3d4465", "#3e4466"],
                    shape: ["#f0f3ff", "#d9dffa", "#afb4d4", "#646c9a"]
                }
            }
        };

        window.BACKOFFICE_CONFIG = {
            csrfToken: @json(csrf_token()),
            apiBaseUrl: @json(url('/api/v1/backoffice')),
            loginUrl: @json(route('backoffice.login')),
            adminId: @json(data_get($currentAdmin, 'id')),
            isSuperAdmin: @json($isSuperAdmin),
            permissions: @json($grantedPermissions)
        };
        window.BACKOFFICE_PERMISSIONS = window.BACKOFFICE_CONFIG.permissions;
    </script>

    <script src="{{ asset('vendor/backoffice/assets/vendors/general/jquery/dist/jquery.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/popper.js/dist/umd/popper.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/bootstrap/dist/js/bootstrap.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/js-cookie/src/js.cookie.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/moment/min/moment.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/tooltip.js/dist/umd/tooltip.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/perfect-scrollbar/dist/perfect-scrollbar.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/sticky-js/dist/sticky.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/wnumb/wNumb.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/block-ui/jquery.blockUI.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/bootstrap-datepicker/dist/js/bootstrap-datepicker.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/bootstrap-select/dist/js/bootstrap-select.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/toastr/build/toastr.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/sweetalert2/dist/sweetalert2.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/custom/theme/framework/vendors/sweetalert2/init.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/custom/datatables/datatables.bundle.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/demo/default/base/scripts.bundle.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/app/scripts/bundle/app.bundle.min.js') }}" type="text/javascript"></script>

    <script src="{{ asset('vendor/backoffice/js/backoffice-api.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/js/datatable-factory.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/js/date-range-picker.js') }}" type="text/javascript"></script>
    @stack('scripts')
</body>
</html>
