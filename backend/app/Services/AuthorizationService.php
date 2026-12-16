<?php declare(strict_types=1);

namespace App\Services;

use App\Config\DomainCatalog;
use App\Models\AdminUser;

/**
 * Server-side Role-Based Access Control (RBAC) policy evaluator.
 *
 * Security rules:
 * - Strictly enforces the 3 approved roles: super_admin, manager, staff.
 * - Denies access by default for any unknown role, unknown capability, or inactive user.
 * - Evaluates exclusively against server-verified AdminUser state (never browser input).
 */
final class AuthorizationService
{
    /**
     * @return list<string>
     */
    public function capabilitiesForRole(string $role): array
    {
        return DomainCatalog::capabilitiesForRole($role);
    }

    /**
     * @return list<string>
     */
    public function capabilitiesForAdmin(AdminUser $admin): array
    {
        if (!$admin->isActiveAdmin()) {
            return [];
        }

        return $this->capabilitiesForRole($admin->role);
    }

    public function hasCapability(AdminUser $admin, string $capability): bool
    {
        if (!$admin->isActiveAdmin() || trim($capability) === '') {
            return false;
        }

        return in_array($capability, $this->capabilitiesForAdmin($admin), true);
    }

    /**
     * @param list<string> $allowedRoles
     */
    public function hasRole(AdminUser $admin, array $allowedRoles): bool
    {
        if (!$admin->isActiveAdmin() || $allowedRoles === []) {
            return false;
        }

        return in_array($admin->role, $allowedRoles, true);
    }

    /**
     * Evaluate combined role and capability requirements with deny-by-default semantics.
     *
     * @param list<string> $requiredCapabilities
     * @param list<string> $allowedRoles
     */
    public function canAccess(
        AdminUser $admin,
        array $requiredCapabilities = [],
        array $allowedRoles = [],
    ): bool {
        if (!$admin->isActiveAdmin()) {
            return false;
        }

        // Deny by default if neither a role nor a capability was explicitly granted
        if ($requiredCapabilities === [] && $allowedRoles === []) {
            return false;
        }

        if ($allowedRoles !== [] && !$this->hasRole($admin, $allowedRoles)) {
            return false;
        }

        foreach ($requiredCapabilities as $capability) {
            if (!is_string($capability) || !$this->hasCapability($admin, $capability)) {
                return false;
            }
        }

        return true;
    }
}
