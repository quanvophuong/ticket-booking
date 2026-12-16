@extends('backoffice.layouts.auth')

@section('title', 'Reset Password')

@section('content')
    <h3 class="k-login-v1__body-title">
        Reset Administrator Password
    </h3>

    <form class="k-login-v1__body-form k-form" method="POST" action="{{ route('backoffice.password.update') }}" autocomplete="off">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="form-group">
            <input
                class="form-control @error('email') is-invalid @enderror"
                type="email"
                placeholder="Administrator Email"
                name="email"
                value="{{ old('email', $email) }}"
                required
                autocomplete="username"
            >
        </div>

        <div class="form-group">
            <input
                class="form-control @error('password') is-invalid @enderror"
                type="password"
                placeholder="New Password (min 8 characters)"
                name="password"
                required
                autofocus
                autocomplete="new-password"
            >
        </div>

        <div class="form-group">
            <input
                class="form-control"
                type="password"
                placeholder="Confirm New Password"
                name="password_confirmation"
                required
                autocomplete="new-password"
            >
        </div>

        <div class="k-login-v1__body-action">
            <a href="{{ route('backoffice.login') }}" class="k-link">
                <span>&larr; Back to Sign In</span>
            </a>
            <button type="submit" class="btn btn-pill btn-elevate">Reset Password</button>
        </div>
    </form>
@endsection
