<?php

namespace App\Services\Contracts;

use App\Models\Admin;
use DateTimeInterface;

interface BackofficeAuthServiceInterface
{
    /**
     * Authenticate an administrator and issue a Sanctum personal access token.
     *
     * @return array{admin: Admin, token: string, expires_at: DateTimeInterface, expires_in: int}
     */
    public function login(string $email, string $password): array;

    /**
     * Authenticate an administrator into the dedicated 'admin' web session guard.
     */
    public function attemptWebLogin(string $email, string $password, bool $remember = false): Admin;

    /**
     * Dispatch a password reset link via the isolated 'admins' password broker.
     */
    public function sendPasswordResetLink(string $email): string;

    /**
     * Reset an administrator password via the isolated 'admins' password broker.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function resetPassword(array $credentials): string;

    public function logout(Admin $admin): void;

    public function getProfile(Admin $admin): Admin;
}
