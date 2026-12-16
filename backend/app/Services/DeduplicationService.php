<?php declare(strict_types=1);

namespace App\Services;

use App\Config\SecurityConfig;
use App\Repositories\EnquiryRepository;
use RuntimeException;

/**
 * Keyed HMAC duplicate enquiry submission detector using `enquiries.submission_fingerprint`.
 *
 * Schema concurrency note:
 * - `004_create_enquiries.sql` uses a non-unique composite index (`idx_enquiries_fingerprint_created`)
 *   so legitimate visitors may resubmit similar details after the 10-minute cooldown window expires.
 * - Without adding an extra time-bucket unique constraint migration, concurrent race protection is
 *   enforced via `EnquiryRepository::acquireFingerprintLock()` (MySQL GET_LOCK) around duplicate checks
 *   and transactional insertion on the active database instance.
 */
final class DeduplicationService
{
    public function __construct(
        private readonly EnquiryRepository $enquiryRepository,
        private readonly SecurityConfig $securityConfig,
    ) {
    }

    public function computeFingerprint(
        string $email,
        string $phoneDigits,
        string $enquiryType,
        string $serviceSlug,
        string $message,
    ): string {
        if ($this->securityConfig->appKey === '') {
            throw new RuntimeException('Application HMAC key (APP_KEY) is not configured.');
        }

        $normalizedEmail = strtolower(trim($email));
        $normalizedDigits = trim($phoneDigits);
        $normalizedType = strtolower(trim($enquiryType));
        $normalizedService = strtolower(trim($serviceSlug));
        $normalizedMessage = strtolower(preg_replace('/\s+/u', ' ', trim($message)) ?? trim($message));

        $material = implode('|', [
            'dgm-enquiry-v1',
            $normalizedEmail,
            $normalizedDigits,
            $normalizedType,
            $normalizedService,
            $normalizedMessage,
        ]);

        return hash_hmac('sha256', $material, $this->securityConfig->appKey);
    }

    public function isRecentDuplicate(string $fingerprint): bool
    {
        return $this->enquiryRepository->hasRecentFingerprint(
            $fingerprint,
            $this->windowSeconds()
        );
    }

    public function windowSeconds(): int
    {
        return max(60, $this->securityConfig->enquiryDuplicateWindow);
    }
}
