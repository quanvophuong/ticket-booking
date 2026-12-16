@extends('backoffice.layouts.auth')

@section('title', 'Forgot Password')

@section('content')
    <h3 class="k-login-v1__body-title">
        Forgotten Password?
    </h3>
    <p class="text-center text-light opacity-75 mb-4">
        Enter your administrator email address to receive a password reset link.
    </p>

    <form class="k-login-v1__body-form k-form" method="POST" action="{{ route('backoffice.password.email') }}" autocomplete="off">
        @csrf

        <div class="form-group">
            <input
                class="form-control @error('email') is-invalid @enderror"
                type="email"
                placeholder="Administrator Email"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
            >
        </div>

        <div class="k-login-v1__body-action">
            <a href="{{ route('backoffice.login') }}" class="k-link">
                <span>&larr; Back to Sign In</span>
            </a>
            <button type="submit" class="btn btn-pill btn-elevate">Send Reset Link</button>
        </div>
    </form>
@endsection
