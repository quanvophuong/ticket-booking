<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EnsureUserHasRole
{
    /**
     * Ensure the authenticated user has at least one of the required roles.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (empty($user)) {
            throw new AuthenticationException('Unauthenticated.');
        }

        if (! empty($roles) && ! in_array(data_get($user, 'role'), $roles, true)) {
            throw new AccessDeniedHttpException(
                sprintf('Access denied. Required role: %s.', implode(' or ', $roles))
            );
        }

        return $next($request);
    }
}
