<?php

namespace App\Http\Controllers\Backoffice\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Auth\ResetPasswordRequest;
use App\Services\Contracts\BackofficeAuthServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ResetPasswordController extends Controller
{
    public function __construct(
        private readonly BackofficeAuthServiceInterface $backofficeAuthService,
    ) {}

    public function showResetForm(Request $request, string $token): View
    {
        return view('backoffice.auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(ResetPasswordRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $status = $this->backofficeAuthService->resetPassword($validated);

        if ($status === Password::PASSWORD_RESET) {
            return redirect()
                ->route('backoffice.login')
                ->with('status', __($status));
        }

        return back()
            ->withInput(['email' => (string) data_get($validated, 'email', '')])
            ->withErrors(['email' => [__($status)]]);
    }
}
