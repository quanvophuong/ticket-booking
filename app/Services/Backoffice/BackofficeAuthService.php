<?php

namespace App\Services\Backoffice;

use App\Exceptions\ApiProblemException;
use App\Models\Admin;
use App\Repositories\Contracts\AdminRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficeAuthServiceInterface;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class BackofficeAuthService implements BackofficeAuthServiceInterface
{
    use HandlesTransactions;

    private const DEFAULT_EXPIRATION_MINUTES = 480; // 8 hours

    private const PASSWORD_BROKER = 'admins';

    public function __construct(
        private readonly AdminRepositoryInterface $adminRepository,
    ) {}

    public function login(string $email, string $password): array
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (empty($admin) || ! Hash::check($password, (string) data_get($admin, 'password', ''))) {
            throw new ApiProblemException(
                detail: 'The provided administrator credentials are incorrect.',
                status: 401,
                title: 'Invalid Credentials',
                type: 'invalid-credentials',
                errorCode: 'INVALID_CREDENTIALS',
            );
        }

        if (! (bool) data_get($admin, 'is_active', false)) {
            throw new ApiProblemException(
                detail: 'Your administrator account is currently inactive.',
                status: 403,
                title: 'Admin Account Inactive',
                type: 'admin-inactive',
                errorCode: 'ADMIN_INACTIVE',
            );
        }

        return $this->executeInTransaction(
            callback: function () use ($admin): array {
                $updatedAdmin = $this->adminRepository->touchLastLogin($admin);

                $configuredMinutes = (int) config('sanctum.expiration', self::DEFAULT_EXPIRATION_MINUTES);
                $expirationMinutes = $configuredMinutes > 0 ? $configuredMinutes : self::DEFAULT_EXPIRATION_MINUTES;
                $expiresAt = now()->addMinutes($expirationMinutes);

                $token = $updatedAdmin->createToken(
                    name: 'backoffice-api-token',
                    abilities: ['backoffice'],
                    expiresAt: $expiresAt,
                )->plainTextToken;

                return [
                    'admin' => $updatedAdmin,
                    'token' => $token,
                    'expires_at' => $expiresAt,
                    'expires_in' => $expirationMinutes * 60,
                ];
            },
            operation: 'backoffice.auth.login',
            context: ['admin_id' => $admin->id, 'email' => $email],
        );
    }

    public function attemptWebLogin(string $email, string $password, bool $remember = false): Admin
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (empty($admin) || ! Hash::check($password, (string) data_get($admin, 'password', ''))) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! (bool) data_get($admin, 'is_active', false)) {
            throw ValidationException::withMessages([
                'email' => ['Your administrator account is currently inactive.'],
            ]);
        }

        $updatedAdmin = $this->executeInTransaction(
            callback: fn (): Admin => $this->adminRepository->touchLastLogin($admin),
            operation: 'backoffice.web.login',
            context: ['admin_id' => $admin->id, 'email' => $email],
        );

        Auth::guard(Admin::GUARD_NAME)->login($updatedAdmin, $remember);

        return $updatedAdmin;
    }

    public function sendPasswordResetLink(string $email): string
    {
        return Password::broker(self::PASSWORD_BROKER)->sendResetLink([
            'email' => $email,
        ]);
    }

    public function resetPassword(array $credentials): string
    {
        $payload = [
            'token' => (string) data_get($credentials, 'token', ''),
            'email' => (string) data_get($credentials, 'email', ''),
            'password' => (string) data_get($credentials, 'password', ''),
            'password_confirmation' => (string) data_get($credentials, 'password_confirmation', ''),
        ];

        return Password::broker(self::PASSWORD_BROKER)->reset(
            $payload,
            function (Admin $admin, string $password): void {
                $this->executeInTransaction(
                    callback: function () use ($admin, $password): void {
                        $admin->forceFill([
                            'password' => $password,
                            'remember_token' => Str::random(60),
                        ])->save();

                        $admin->tokens()->delete();
                    },
                    operation: 'backoffice.password.reset',
                    context: ['admin_id' => $admin->id],
                );

                event(new PasswordReset($admin));
            },
        );
    }

    public function logout(Admin $admin): void
    {
        $currentToken = $admin->currentAccessToken();

        if ($currentToken instanceof PersonalAccessToken) {
            $currentToken->delete();
        }
    }

    public function getProfile(Admin $admin): Admin
    {
        return $admin->loadMissing(['roles.permissions', 'permissions']);
    }
}
