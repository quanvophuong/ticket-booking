<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiProblemException;
use App\Models\Admin;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminApiAuthenticated
{
    /**
     * Authenticate backoffice API requests via stateful admin session or Admin Sanctum Bearer token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $sessionAdmin = Auth::guard(Admin::GUARD_NAME)->user();
        $tokenActor = empty($sessionAdmin) ? Auth::guard('sanctum')->user() : null;
        $actor = ! empty($sessionAdmin) ? $sessionAdmin : $tokenActor;

        if (empty($actor)) {
            throw new AuthenticationException(
                'Authentication is required to access backoffice resources.',
                [Admin::GUARD_NAME],
            );
        }

        if (! ($actor instanceof Admin)) {
            throw new ApiProblemException(
                detail: 'Access denied. Backoffice endpoints require an administrator account.',
                status: 403,
                title: 'Admin Guard Required',
                type: 'admin-guard-required',
                errorCode: 'ADMIN_GUARD_REQUIRED',
            );
        }

        if (! (bool) data_get($actor, 'is_active', false)) {
            throw new ApiProblemException(
                detail: 'Your administrator account is currently inactive.',
                status: 403,
                title: 'Admin Account Inactive',
                type: 'admin-inactive',
                errorCode: 'ADMIN_INACTIVE',
            );
        }

        Auth::guard(Admin::GUARD_NAME)->setUser($actor);
        Auth::shouldUse(Admin::GUARD_NAME);
        $request->setUserResolver(static fn (): Admin => $actor);

        return $next($request);
    }
}
