<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'ADMIN';
    case Hr = 'HR';
    case Employee = 'EMPLOYEE';

    /**
     * Resolve a role from a case-insensitive string or enum instance.
     */
    public static function tryFromInput(self|string $role): ?self
    {
        if ($role instanceof self) {
            return $role;
        }

        return self::tryFrom(strtoupper(trim($role)));
    }
}
