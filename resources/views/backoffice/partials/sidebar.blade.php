@php
    $canTickets = $isSuperAdmin || ($currentAdmin?->can('tickets.view_list') ?? false);
    $canOrders = $isSuperAdmin || ($currentAdmin?->can('orders.view_list') ?? false);
    $canPayments = $isSuperAdmin || ($currentAdmin?->can('payments.view_list') ?? false);
    $canUsers = $isSuperAdmin || ($currentAdmin?->can('users.view_list') ?? false);
    $showOperationsSection = $canTickets || $canOrders || $canPayments || $canUsers;

    $canRoles = $isSuperAdmin || ($currentAdmin?->can('roles.view_list') ?? false);
    $canAdmins = $isSuperAdmin || ($currentAdmin?->can('admins.view_list') ?? false);
    $showAccessControlSection = $canRoles || $canAdmins;

    $isTicketsActive = request()->is('backoffice/tickets*');
    $isOrdersActive = request()->is('backoffice/orders*');
    $isPaymentsActive = request()->is('backoffice/payments*');
    $isUsersActive = request()->is('backoffice/users*');
    $isRbacActive = request()->is('backoffice/roles*') || request()->is('backoffice/admins*');
    $isMonitoringActive = request()->is('telescope*') || request()->is('totem*');
@endphp

<!-- begin:: Aside -->
<button class="k-aside-close" id="k_aside_close_btn"><i class="la la-close"></i></button>
<div class="k-aside k-aside--fixed k-grid__item k-grid k-grid--desktop k-grid--hor-desktop" id="k_aside">

    <!-- begin:: Aside Brand -->
    <div class="k-aside__brand k-grid__item" id="k_aside_brand">
        <div class="k-aside__brand-logo">
            <a href="{{ route('backoffice.dashboard') }}">
                <img alt="Ticket Booking" src="{{ asset('vendor/backoffice/assets/media/logos/logo-6.png') }}" />
            </a>
        </div>
        <div class="k-aside__brand-tools">
            <button class="k-aside__brand-aside-toggler k-aside__brand-aside-toggler--left" id="k_aside_toggler"><span></span></button>
        </div>
    </div>
    <!-- end:: Aside Brand -->

    <!-- begin:: Aside Menu -->
    <div class="k-aside-menu-wrapper k-grid__item k-grid__item--fluid" id="k_aside_menu_wrapper">
        <div id="k_aside_menu" class="k-aside-menu" data-kmenu-vertical="1" data-kmenu-scroll="1" data-kmenu-dropdown-timeout="500">
            <ul class="k-menu__nav">
                <li class="k-menu__item {{ request()->routeIs('backoffice.dashboard') ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                    <a href="{{ route('backoffice.dashboard') }}" class="k-menu__link">
                        <i class="k-menu__link-icon flaticon2-graphic"></i>
                        <span class="k-menu__link-text">Dashboard</span>
                    </a>
                </li>

                @if ($showOperationsSection)
                    <li class="k-menu__section">
                        <h4 class="k-menu__section-text">Ticketing &amp; Operations</h4>
                        <i class="k-menu__section-icon flaticon-more-v2"></i>
                    </li>

                    @if ($canTickets)
                        <li class="k-menu__item k-menu__item--submenu {{ $isTicketsActive ? 'k-menu__item--open k-menu__item--here' : '' }}" aria-haspopup="true" data-kmenu-submenu-toggle="hover">
                            <a href="javascript:;" class="k-menu__link k-menu__toggle">
                                <i class="k-menu__link-icon la la-ticket"></i>
                                <span class="k-menu__link-text">Tickets</span>
                                <i class="k-menu__ver-arrow la la-angle-right"></i>
                            </a>
                            <div class="k-menu__submenu">
                                <span class="k-menu__arrow"></span>
                                <ul class="k-menu__subnav">
                                    <li class="k-menu__item k-menu__item--parent" aria-haspopup="true">
                                        <span class="k-menu__link"><span class="k-menu__link-text">Tickets</span></span>
                                    </li>
                                    <li class="k-menu__item {{ $isTicketsActive ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                        <a href="{{ Route::has('backoffice.tickets.index') ? route('backoffice.tickets.index') : url('/backoffice/tickets') }}" class="k-menu__link">
                                            <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                            <span class="k-menu__link-text">Ticket Inventory</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                    @endif

                    @if ($canOrders)
                        <li class="k-menu__item k-menu__item--submenu {{ $isOrdersActive ? 'k-menu__item--open k-menu__item--here' : '' }}" aria-haspopup="true" data-kmenu-submenu-toggle="hover">
                            <a href="javascript:;" class="k-menu__link k-menu__toggle">
                                <i class="k-menu__link-icon flaticon2-shopping-cart-1"></i>
                                <span class="k-menu__link-text">Orders</span>
                                <i class="k-menu__ver-arrow la la-angle-right"></i>
                            </a>
                            <div class="k-menu__submenu">
                                <span class="k-menu__arrow"></span>
                                <ul class="k-menu__subnav">
                                    <li class="k-menu__item k-menu__item--parent" aria-haspopup="true">
                                        <span class="k-menu__link"><span class="k-menu__link-text">Orders</span></span>
                                    </li>
                                    <li class="k-menu__item {{ $isOrdersActive ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                        <a href="{{ Route::has('backoffice.orders.index') ? route('backoffice.orders.index') : url('/backoffice/orders') }}" class="k-menu__link">
                                            <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                            <span class="k-menu__link-text">All Orders</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                    @endif

                    @if ($canPayments)
                        <li class="k-menu__item k-menu__item--submenu {{ $isPaymentsActive ? 'k-menu__item--open k-menu__item--here' : '' }}" aria-haspopup="true" data-kmenu-submenu-toggle="hover">
                            <a href="javascript:;" class="k-menu__link k-menu__toggle">
                                <i class="k-menu__link-icon la la-credit-card"></i>
                                <span class="k-menu__link-text">Payments</span>
                                <i class="k-menu__ver-arrow la la-angle-right"></i>
                            </a>
                            <div class="k-menu__submenu">
                                <span class="k-menu__arrow"></span>
                                <ul class="k-menu__subnav">
                                    <li class="k-menu__item k-menu__item--parent" aria-haspopup="true">
                                        <span class="k-menu__link"><span class="k-menu__link-text">Payments</span></span>
                                    </li>
                                    <li class="k-menu__item {{ $isPaymentsActive ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                        <a href="{{ Route::has('backoffice.payments.index') ? route('backoffice.payments.index') : url('/backoffice/payments') }}" class="k-menu__link">
                                            <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                            <span class="k-menu__link-text">Payment Transactions</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                    @endif

                    @if ($canUsers)
                        <li class="k-menu__item k-menu__item--submenu {{ $isUsersActive ? 'k-menu__item--open k-menu__item--here' : '' }}" aria-haspopup="true" data-kmenu-submenu-toggle="hover">
                            <a href="javascript:;" class="k-menu__link k-menu__toggle">
                                <i class="k-menu__link-icon flaticon2-user"></i>
                                <span class="k-menu__link-text">Users</span>
                                <i class="k-menu__ver-arrow la la-angle-right"></i>
                            </a>
                            <div class="k-menu__submenu">
                                <span class="k-menu__arrow"></span>
                                <ul class="k-menu__subnav">
                                    <li class="k-menu__item k-menu__item--parent" aria-haspopup="true">
                                        <span class="k-menu__link"><span class="k-menu__link-text">Users</span></span>
                                    </li>
                                    <li class="k-menu__item {{ $isUsersActive ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                        <a href="{{ Route::has('backoffice.users.index') ? route('backoffice.users.index') : url('/backoffice/users') }}" class="k-menu__link">
                                            <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                            <span class="k-menu__link-text">Customers</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                    @endif
                @endif

                @if ($showAccessControlSection)
                    <li class="k-menu__section">
                        <h4 class="k-menu__section-text">Security &amp; Access</h4>
                        <i class="k-menu__section-icon flaticon-more-v2"></i>
                    </li>

                    <li class="k-menu__item k-menu__item--submenu {{ $isRbacActive ? 'k-menu__item--open k-menu__item--here' : '' }}" aria-haspopup="true" data-kmenu-submenu-toggle="hover">
                        <a href="javascript:;" class="k-menu__link k-menu__toggle">
                            <i class="k-menu__link-icon flaticon2-shield"></i>
                            <span class="k-menu__link-text">Access Control</span>
                            <i class="k-menu__ver-arrow la la-angle-right"></i>
                        </a>
                        <div class="k-menu__submenu">
                            <span class="k-menu__arrow"></span>
                            <ul class="k-menu__subnav">
                                <li class="k-menu__item k-menu__item--parent" aria-haspopup="true">
                                    <span class="k-menu__link"><span class="k-menu__link-text">Access Control</span></span>
                                </li>
                                @if ($canRoles)
                                    <li class="k-menu__item {{ request()->is('backoffice/roles*') ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                        <a href="{{ Route::has('backoffice.roles.index') ? route('backoffice.roles.index') : url('/backoffice/roles') }}" class="k-menu__link">
                                            <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                            <span class="k-menu__link-text">Roles &amp; Permissions</span>
                                        </a>
                                    </li>
                                @endif
                                @if ($canAdmins)
                                    <li class="k-menu__item {{ request()->is('backoffice/admins*') ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                        <a href="{{ Route::has('backoffice.admins.index') ? route('backoffice.admins.index') : url('/backoffice/admins') }}" class="k-menu__link">
                                            <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                            <span class="k-menu__link-text">Administrators</span>
                                        </a>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    </li>
                @endif

                @if ($isSuperAdmin)
                    <li class="k-menu__section">
                        <h4 class="k-menu__section-text">System / Monitoring</h4>
                        <i class="k-menu__section-icon flaticon-more-v2"></i>
                    </li>

                    <li class="k-menu__item k-menu__item--submenu {{ $isMonitoringActive ? 'k-menu__item--open k-menu__item--here' : '' }}" aria-haspopup="true" data-kmenu-submenu-toggle="hover">
                        <a href="javascript:;" class="k-menu__link k-menu__toggle">
                            <i class="k-menu__link-icon flaticon2-settings"></i>
                            <span class="k-menu__link-text">System Monitoring</span>
                            <i class="k-menu__ver-arrow la la-angle-right"></i>
                        </a>
                        <div class="k-menu__submenu">
                            <span class="k-menu__arrow"></span>
                            <ul class="k-menu__subnav">
                                <li class="k-menu__item k-menu__item--parent" aria-haspopup="true">
                                    <span class="k-menu__link"><span class="k-menu__link-text">System Monitoring</span></span>
                                </li>
                                <li class="k-menu__item {{ request()->is('telescope*') ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                    <a href="{{ url('/telescope') }}" target="_blank" rel="noopener" class="k-menu__link">
                                        <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                        <span class="k-menu__link-text">Laravel Telescope</span>
                                    </a>
                                </li>
                                <li class="k-menu__item {{ request()->is('totem*') ? 'k-menu__item--active' : '' }}" aria-haspopup="true">
                                    <a href="{{ url('/totem') }}" target="_blank" rel="noopener" class="k-menu__link">
                                        <i class="k-menu__link-bullet k-menu__link-bullet--dot"><span></span></i>
                                        <span class="k-menu__link-text">Cronjobs / Totem</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>
                @endif
            </ul>
        </div>
    </div>
    <!-- end:: Aside Menu -->

</div>
<!-- end:: Aside -->
