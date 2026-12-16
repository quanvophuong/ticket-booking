<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiProblemException;
use App\Models\Admin;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAuthenticated
{
    /**
     * Ensure the request is authenticated via the dedicated admin web session guard.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard(Admin::GUARD_NAME);
        $admin = $guard->user();

        if (empty($admin)) {
            if ($request->expectsJson()) {
                throw new AuthenticationException('Unauthenticated.', [Admin::GUARD_NAME]);
            }

            return redirect()->guest(route('backoffice.login'));
        }

        if (! ($admin instanceof Admin) || ! (bool) data_get($admin, 'is_active', false)) {
            $intendedUrl = $request->isMethod('GET') ? $request->fullUrl() : '';
            $guard->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if (! blank($intendedUrl)) {
                    $request->session()->put('url.intended', $intendedUrl);
                }
            }

            if ($request->expectsJson()) {
                throw new ApiProblemException(
                    detail: 'Your administrator account is currently inactive.',
                    status: 403,
                    title: 'Admin Account Inactive',
                    type: 'admin-inactive',
                    errorCode: 'ADMIN_INACTIVE',
                );
            }

            return redirect()->route('backoffice.login')->withErrors([
                'email' => 'Your administrator account is currently inactive.',
            ]);
        }

        $admin->loadMissing(['roles.permissions', 'permissions']);

        Auth::shouldUse(Admin::GUARD_NAME);
        $request->setUserResolver(static fn (): Admin => $admin);

        return $next($request);
    }
}
