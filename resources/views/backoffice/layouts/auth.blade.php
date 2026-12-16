<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>@yield('title', 'Sign In') | Ticket Booking Backoffice</title>
    <meta name="description" content="Ticket Booking Backoffice Authentication">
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

    <link href="{{ asset('vendor/backoffice/assets/custom/user/login-v1.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/general/perfect-scrollbar/css/perfect-scrollbar.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('vendor/backoffice/assets/vendors/general/animate.css/animate.min.css') }}" rel="stylesheet" type="text/css" />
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
    <style>
        .k-login-v1__body-form .form-control:-webkit-autofill,
        .k-login-v1__body-form .form-control:-webkit-autofill:hover,
        .k-login-v1__body-form .form-control:-webkit-autofill:focus,
        .k-login-v1__body-form .form-control:-webkit-autofill:active {
            -webkit-text-fill-color: #ffffff !important;
            caret-color: #ffffff !important;
            -webkit-box-shadow: 0 0 0 1000px rgba(33, 41, 108, 0.92) inset !important;
            transition: background-color 9999s ease-in-out 0s;
        }
        .k-login-v1__body-form .k-checkbox {
            color: rgba(255, 255, 255, 0.85) !important;
        }
    </style>
</head>
<body style="background-image: url({{ asset('vendor/backoffice/assets/media/misc/bg_1.jpg') }})" class="k-login-v1--enabled k-header--fixed k-header-mobile--fixed k-aside--enabled k-aside--fixed">

    <div class="k-grid k-grid--ver k-grid--root k-page">
        <div class="k-grid__item k-grid__item--fluid k-grid k-grid--hor k-login-v1" id="k_login_v1">

            <!-- begin::Head -->
            <div class="k-grid__item k-grid--hor">
                <div class="k-login-v1__head">
                    <div class="k-login-v1__head-logo">
                        <a href="{{ route('backoffice.login') }}">
                            <img src="{{ asset('vendor/backoffice/assets/media/logos/logo-4.png') }}" alt="Ticket Booking Backoffice" />
                        </a>
                    </div>
                    <div class="k-login-v1__head-signup">
                        <h4>Ticket Booking Portal</h4>
                        <span class="k-link">Authorized Staff Only</span>
                    </div>
                </div>
            </div>
            <!-- end::Head -->

            <!-- begin::Body -->
            <div class="k-grid__item k-grid k-grid--ver k-grid__item--fluid">
                <div class="k-login-v1__body">
                    <div class="k-login-v1__body-section">
                        <div class="k-login-v1__body-section-info">
                            <h3>High-Concurrency Ticket Booking Backoffice</h3>
                            <p>Manage inventory, orders, payments, RBAC permissions, and platform observability.</p>
                        </div>
                    </div>

                    <div class="k-login-v1__body-seaprator"></div>

                    <div class="k-login-v1__body-wrapper">
                        <div class="k-login-v1__body-container">
                            @include('backoffice.partials.alerts')
                            @yield('content')
                        </div>
                    </div>
                </div>
            </div>
            <!-- end::Body -->

            <!-- begin::Footer -->
            <div class="k-grid__item">
                <div class="k-login-v1__footer">
                    <div class="k-login-v1__footer-link">
                        <span class="k-link">Admin Guard Isolation Enabled</span>
                    </div>
                    <div class="k-login-v1__footer-info">
                        <span class="k-link">&copy; {{ now()->year }} Ticket Booking</span>
                    </div>
                </div>
            </div>
            <!-- end::Footer -->

        </div>
    </div>

    <script src="{{ asset('vendor/backoffice/assets/vendors/general/jquery/dist/jquery.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/popper.js/dist/umd/popper.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/bootstrap/dist/js/bootstrap.min.js') }}" type="text/javascript"></script>
    <script src="{{ asset('vendor/backoffice/assets/vendors/general/perfect-scrollbar/dist/perfect-scrollbar.min.js') }}" type="text/javascript"></script>
</body>
</html>
