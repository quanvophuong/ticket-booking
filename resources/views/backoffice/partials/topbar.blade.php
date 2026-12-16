@php
    $adminName = (string) data_get($currentAdmin, 'name', 'Administrator');
    $adminEmail = (string) data_get($currentAdmin, 'email', '');
    $adminInitial = strtoupper(substr($adminName, 0, 1) ?: 'A');
    $roleLabel = $isSuperAdmin
        ? \App\Models\Admin::ROLE_SUPER_ADMIN
        : ($currentAdmin?->roles?->pluck('name')->implode(', ') ?: 'Operator');
@endphp

<!-- begin:: Header -->
<div id="k_header" class="k-header k-grid__item k-header--fixed">
    <div class="k-header-menu-wrapper" id="k_header_menu_wrapper">
        <div id="k_header_menu" class="k-header-menu k-header-menu-mobile">
            <ul class="k-menu__nav">
                <li class="k-menu__item k-menu__item--rel">
                    <span class="k-menu__link">
                        <span class="k-menu__link-text k-font-bold">Ticket Booking Administration</span>
                    </span>
                </li>
            </ul>
        </div>
    </div>

    <!-- begin:: Header Topbar -->
    <div class="k-header__topbar">
        <div class="k-header__topbar-item k-header__topbar-item--user">
            <div class="k-header__topbar-wrapper" data-toggle="dropdown" data-offset="10px -2px">
                <div class="k-header__topbar-user">
                    <span class="k-header__topbar-welcome k-hidden-mobile">Hi,</span>
                    <span class="k-header__topbar-username k-hidden-mobile">{{ $adminName }}</span>
                    <span class="k-badge k-badge--username k-badge--lg k-badge--brand">{{ $adminInitial }}</span>
                </div>
            </div>

            <div class="dropdown-menu dropdown-menu-fit dropdown-menu-right dropdown-menu-anim dropdown-menu-top-unround dropdown-menu-md">
                <div class="k-user-card k-margin-b-20" style="background-image: url({{ asset('vendor/backoffice/assets/media/misc/head_bg_sm.jpg') }})">
                    <div class="k-user-card__wrapper">
                        <div class="k-user-card__pic">
                            <img alt="Avatar" src="{{ asset('vendor/backoffice/assets/media/users/default.jpg') }}" />
                        </div>
                        <div class="k-user-card__details">
                            <div class="k-user-card__name">{{ $adminName }}</div>
                            <div class="k-user-card__position">{{ $roleLabel }} &bull; {{ $adminEmail }}</div>
                        </div>
                    </div>
                </div>

                <ul class="k-nav k-margin-b-10">
                    <li class="k-nav__item k-nav__item--custom k-padding-l-20 k-padding-r-20">
                        <form method="POST" action="{{ route('backoffice.logout') }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-metal btn-hover-brand btn-upper btn-font-dark btn-sm btn-bold btn-block">
                                <i class="la la-sign-out"></i> Sign Out
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </div>
    <!-- end:: Header Topbar -->
</div>
<!-- end:: Header -->
