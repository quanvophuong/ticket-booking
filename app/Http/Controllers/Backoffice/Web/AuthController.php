<?php

namespace App\Http\Controllers\Backoffice\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Auth\WebLoginRequest;
use App\Models\Admin;
use App\Services\Contracts\BackofficeAuthServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Auth routes that must never be used as post-login redirect targets.
     *
     * @var array<int, string>
     */
    private const DISALLOWED_REDIRECT_PATHS = [
        '/backoffice/login',
        '/backoffice/logout',
        '/backoffice/forgot-password',
    ];

    public function __construct(
        private readonly BackofficeAuthServiceInterface $backofficeAuthService,
    ) {}

    public function showLoginForm(Request $request): View|RedirectResponse
    {
        $admin = Auth::guard(Admin::GUARD_NAME)->user();

        if (! empty($admin) && (bool) data_get($admin, 'is_active', false)) {
            $existingIntended = (string) $request->session()->pull('url.intended', '');

            return redirect()->to($this->sanitizeRedirectTarget($existingIntended, $request));
        }

        $redirectQuery = (string) $request->query('redirect', '');
        if (! blank($redirectQuery)) {
            $safeFromQuery = $this->extractSafeRelativeTarget($redirectQuery, $request);
            if (! blank($safeFromQuery)) {
                $request->session()->put('url.intended', $safeFromQuery);
            }
        }

        $sessionIntended = (string) $request->session()->get('url.intended', '');
        $redirectTo = $this->extractSafeRelativeTarget($sessionIntended, $request);

        return view('backoffice.auth.login', [
            'redirectTo' => $redirectTo,
        ]);
    }

    public function login(WebLoginRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $sessionIntended = (string) $request->session()->get('url.intended', '');
        $formRedirect = (string) data_get($validated, 'redirect', '');

        $this->backofficeAuthService->attemptWebLogin(
            email: (string) data_get($validated, 'email', ''),
            password: (string) data_get($validated, 'password', ''),
            remember: $request->boolean('remember'),
        );

        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        $candidate = ! blank($sessionIntended) ? $sessionIntended : $formRedirect;
        $targetUrl = $this->sanitizeRedirectTarget($candidate, $request);

        return redirect()->to($targetUrl);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard(Admin::GUARD_NAME)->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('backoffice.login')
            ->with('status', 'You have been signed out successfully.');
    }

    private function sanitizeRedirectTarget(string $candidate, Request $request): string
    {
        $safeRelative = $this->extractSafeRelativeTarget($candidate, $request);

        if (! blank($safeRelative)) {
            return $safeRelative;
        }

        return route('backoffice.dashboard');
    }

    private function extractSafeRelativeTarget(string $candidate, Request $request): string
    {
        $trimmed = trim($candidate);

        if (blank($trimmed) || str_starts_with($trimmed, '//')) {
            return '';
        }

        $parsed = parse_url($trimmed);
        if (! is_array($parsed)) {
            return '';
        }

        $targetHost = (string) data_get($parsed, 'host', '');
        if (! blank($targetHost) && strcasecmp($targetHost, $request->getHost()) !== 0) {
            return '';
        }

        $rawPath = (string) data_get($parsed, 'path', '');
        if (blank($rawPath)) {
            return '';
        }

        $normalizedPath = '/'.ltrim($rawPath, '/');
        if ($normalizedPath !== '/') {
            $normalizedPath = rtrim($normalizedPath, '/');
        }

        $isAllowedArea = $normalizedPath === '/backoffice'
            || str_starts_with($normalizedPath, '/backoffice/')
            || $normalizedPath === '/telescope'
            || str_starts_with($normalizedPath, '/telescope/')
            || $normalizedPath === '/totem'
            || str_starts_with($normalizedPath, '/totem/');

        if (! $isAllowedArea) {
            return '';
        }

        if (
            in_array($normalizedPath, self::DISALLOWED_REDIRECT_PATHS, true)
            || str_starts_with($normalizedPath, '/backoffice/reset-password')
        ) {
            return '';
        }

        $query = (string) data_get($parsed, 'query', '');

        return ! blank($query) ? "{$normalizedPath}?{$query}" : $normalizedPath;
    }
}
