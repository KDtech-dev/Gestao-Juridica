<?php

namespace App\Services;

interface IAuthService
{
    public function login(array $credentials): array;

    public function logout(string $token): void;

    public function refresh(string $token): array;
}
