@extends('backoffice.layouts.auth')

@section('title', 'Sign In')

@section('content')
    <h3 class="k-login-v1__body-title">
        Sign In To Backoffice
    </h3>

    <form class="k-login-v1__body-form k-form" method="POST" action="{{ route('backoffice.login.submit') }}" autocomplete="off">
        @csrf

        @if (! blank(old('redirect', $redirectTo ?? '')))
            <input type="hidden" name="redirect" value="{{ old('redirect', $redirectTo ?? '') }}">
        @endif

        <div class="form-group">
            <input
                class="form-control @error('email') is-invalid @enderror"
                type="email"
                placeholder="Administrator Email"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
                autocomplete="username"
            >
        </div>

        <div class="form-group">
            <input
                class="form-control @error('password') is-invalid @enderror"
                type="password"
                placeholder="Password"
                name="password"
                required
                autocomplete="current-password"
            >
        </div>

        <div class="form-group mt-3 mb-2">
            <label class="k-checkbox k-checkbox--light">
                <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                Remember Me
                <span></span>
            </label>
        </div>

        <div class="k-login-v1__body-action">
            <a href="{{ route('backoffice.password.request') }}" class="k-link">
                <span>Forgot Password?</span>
            </a>
            <button type="submit" class="btn btn-pill btn-elevate">Sign In</button>
        </div>
    </form>
@endsection
