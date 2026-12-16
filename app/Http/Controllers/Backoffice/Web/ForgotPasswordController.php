<?php

namespace App\Http\Controllers\Backoffice\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Auth\ForgotPasswordRequest;
use App\Models\Admin;
use App\Services\Contracts\BackofficeAuthServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function __construct(
        private readonly BackofficeAuthServiceInterface $backofficeAuthService,
    ) {}

    public function showLinkRequestForm(): View|RedirectResponse
    {
        $admin = Auth::guard(Admin::GUARD_NAME)->user();

        if (! empty($admin) && (bool) data_get($admin, 'is_active', false)) {
            return redirect()->route('backoffice.dashboard');
        }

        return view('backoffice.auth.forgot-password');
    }

    public function sendResetLinkEmail(ForgotPasswordRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $email = (string) data_get($validated, 'email', '');

        $status = $this->backofficeAuthService->sendPasswordResetLink($email);

        if ($status === Password::RESET_LINK_SENT) {
            return back()->with('status', __($status));
        }

        return back()
            ->withInput(['email' => $email])
            ->withErrors(['email' => __($status)]);
    }
}
