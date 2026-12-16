<?php declare(strict_types=1);

/**
 * DGM Facility Services — PHP 8.4 Password Hasher, RBAC & Session Policy Runtime Check
 *
 * Execute on local Windows XAMPP once downloaded (also test live DB auth after migrate.php + seed_admin.php):
 *   C:\xampp\php\php.exe dgm-website\tests\backend\auth-check.php
 */

$backendRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'backend';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

use App\Config\DomainCatalog;
use App\Models\AdminUser;
use App\Services\AuthorizationService;
use App\Utils\PasswordHasher;

$failures = 0;
$assertTrue = static function (bool $condition, string $label) use (&$failures): void {
    if ($condition) {
        fwrite(STDOUT, "[PASS] {$label}\n");
    } else {
        $failures++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

// 1. PasswordHasher strength validation, Argon2id/Bcrypt hashing, verify, and needsRehash
$hasher = new PasswordHasher();
$assertTrue($hasher->validateStrength('short1!A') !== [], 'Rejects passwords shorter than 12 chars');
$assertTrue($hasher->validateStrength('alllowercase123!') !== [], 'Rejects passwords missing uppercase');
$assertTrue($hasher->validateStrength('NoSpecialChar123') !== [], 'Rejects passwords missing symbol');

$strongPw = 'Dgm!Test#2026Auth';
$assertTrue($hasher->validateStrength($strongPw) === [], 'Accepts strong 12+ character mixed password');
$hash = $hasher->hash($strongPw);
$assertTrue($hash !== $strongPw && $hash !== '', 'Computes non-plaintext password hash');
$assertTrue($hasher->verify($strongPw, $hash) === true, 'Verifies valid password against computed hash');
$assertTrue($hasher->verify('WrongPassword#2026', $hash) === false, 'Rejects invalid password');
$assertTrue($hasher->needsRehash($hash) === false, 'Current preferred hash does not require immediate rehash');

$legacyWeakCost = password_hash($strongPw, PASSWORD_BCRYPT, ['cost' => 4]);
$assertTrue($hasher->needsRehash($legacyWeakCost) === true, 'Detects legacy/low-cost hash needing rehash');

// 2. AdminUser entity safe profile & hash redaction
$activeSuperAdmin = new AdminUser(1, 'Owner Name', 'owner@example.com', $hash, 'super_admin', true, null);
$inactiveManager = new AdminUser(2, 'Disabled Mgr', 'mgr@example.com', $hash, 'manager', false, null);
$activeStaff = new AdminUser(3, 'Staff User', 'staff@example.com', $hash, 'staff', true, null);
$unknownRoleUser = new AdminUser(4, 'Unknown Role', 'bad@example.com', $hash, 'guest_admin', true, null);

$profile = $activeSuperAdmin->toSafeProfile();
$assertTrue(!array_key_exists('password_hash', $profile) && !array_key_exists('passwordHash', $profile), 'toSafeProfile excludes password hash');
$debugText = print_r($activeSuperAdmin, true);
$assertTrue(!str_contains($debugText, $hash), '__debugInfo redacts password hash');

// 3. RBAC AuthorizationService checks
$authz = new AuthorizationService();
$assertTrue(DomainCatalog::ADMIN_ROLES === ['super_admin', 'manager', 'staff'], 'Strictly 3 approved roles configured');
$assertTrue($authz->hasCapability($activeSuperAdmin, 'admins.manage') === true, 'super_admin grants admins.manage');
$assertTrue($authz->hasCapability($activeStaff, 'admins.manage') === false, 'staff denies admins.manage');
$assertTrue($authz->hasCapability($activeStaff, 'enquiries.view') === true, 'staff grants enquiries.view');
$assertTrue($authz->hasCapability($inactiveManager, 'enquiries.view') === false, 'inactive admin denied all capabilities');
$assertTrue($authz->hasCapability($unknownRoleUser, 'enquiries.view') === false, 'unknown role denied all capabilities');
$assertTrue($authz->hasCapability($activeSuperAdmin, 'nonexistent.capability') === false, 'unknown capability denied by default');
$assertTrue($authz->canAccess($activeSuperAdmin, [], []) === false, 'empty route policy denies by default');

if ($failures > 0) {
    fwrite(STDERR, "\nTotal failures: {$failures}\n");
    exit(1);
}

fwrite(STDOUT, "\nAll PHP 8.4 password hasher, AdminUser redaction, and RBAC checks passed cleanly.\n");
exit(0);
