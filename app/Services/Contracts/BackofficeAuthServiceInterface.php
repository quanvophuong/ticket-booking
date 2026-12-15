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

    public function logout(Admin $admin): void;

    public function getProfile(Admin $admin): Admin;
}
