<?php declare(strict_types=1);

namespace App\Services;

use App\Config\DomainCatalog;
use App\Config\SecurityConfig;
use App\Models\Enquiry;
use App\Repositories\EnquiryRepository;
use App\Utils\Logger;
use App\Utils\Validator;
use RuntimeException;
use Throwable;

/**
 * Coordinates activation-gate enforcement, validation, sanitization, deduplication,
 * non-guessable reference generation, service lookup, transactional DB persistence,
 * and post-commit SMTP company notification delivery.
 *
 * Notice: DB commit always finishes before SMTP runs. Delivery failures or disabled
 * SMTP never roll back or reject a persisted enquiry.
 */
final class EnquirySubmissionService
{
    public function __construct(
        private readonly EnquiryRepository $enquiryRepository,
        private readonly DeduplicationService $deduplicationService,
        private readonly SecurityConfig $securityConfig,
        private readonly ?SmtpMailerService $mailerService = null,
        private readonly ?Logger $logger = null,
    ) {
    }

    /**
     * Validate and persist a public enquiry submission when server-side gate and
     * approved privacy policy version are explicitly enabled/configured.
     *
     * @param array<string, mixed> $payload
     * @return array{
     *   outcome: 'disabled'|'created'|'validation_error'|'duplicate',
     *   errors?: array<string, string>,
     *   enquiry?: Enquiry
     * }
     */
    public function submit(array $payload, ?string $clientIp): array
    {
        if (!$this->securityConfig->isEnquirySubmissionEnabled()) {
            return [
                'outcome' => 'disabled',
            ];
        }

        $validation = Validator::validatePublicEnquiry($payload);
        if (!$validation['valid']) {
            return [
                'outcome' => 'validation_error',
                'errors' => $validation['errors'],
            ];
        }

        $policyVersion = $this->securityConfig->privacyPolicyVersion;
        if ($policyVersion === '') {
            throw new RuntimeException('Approved privacy policy disclosure version is not configured.');
        }

        $clean = $validation['data'];

        $fingerprint = $this->deduplicationService->computeFingerprint(
            email: $clean['email'],
            phoneDigits: $clean['phone_digits'],
            enquiryType: $clean['enquiry_type'],
            serviceSlug: $clean['service_slug'],
            message: $clean['message'],
        );

        $lockAcquired = false;
        $saved = null;
        try {
            $lockAcquired = $this->enquiryRepository->acquireFingerprintLock($fingerprint, 3);
            if (!$lockAcquired) {
                $this->logger?->warning('Enquiry submission aborted: deduplication lock timeout', [
                    'fingerprint_prefix' => substr($fingerprint, 0, 12),
                ]);

                throw new RuntimeException('Unable to acquire enquiry deduplication lock. Please retry shortly.');
            }

            if ($this->deduplicationService->isRecentDuplicate($fingerprint)) {
                return [
                    'outcome' => 'duplicate',
                ];
            }

            $serviceId = null;
            if ($clean['service_slug'] !== DomainCatalog::GENERAL_ENQUIRY_OPTION['slug']) {
                $serviceId = $this->enquiryRepository->findActiveServiceIdBySlug($clean['service_slug']);
                if ($serviceId === null) {
                    throw new RuntimeException('Approved service record could not be resolved.');
                }
            }

            $referenceCode = $this->generateUniqueReferenceCode();
            $nowUtc = gmdate('Y-m-d H:i:s');

            $enquiry = new Enquiry(
                id: null,
                referenceCode: $referenceCode,
                fullName: $clean['full_name'],
                email: $clean['email'],
                phone: $clean['phone'],
                phoneDigits: $clean['phone_digits'],
                propertyType: $clean['property_type'],
                enquiryType: $clean['enquiry_type'],
                serviceId: $serviceId,
                serviceSlug: $clean['service_slug'],
                location: $clean['location'],
                message: $clean['message'],
                enquirySource: $clean['enquiry_source'],
                consentAccepted: true,
                consentAcceptedAt: $nowUtc,
                privacyPolicyVersion: $policyVersion,
                submissionFingerprint: $fingerprint,
                ipAddress: $clientIp,
                status: 'new',
            );

            $saved = $this->enquiryRepository->insertWithInitialHistory($enquiry);
        } finally {
            if ($lockAcquired) {
                try {
                    $this->enquiryRepository->releaseFingerprintLock($fingerprint);
                } catch (Throwable) {
                    // Advisory lock automatically releases on connection teardown
                }
            }
        }

        // Database transaction is already committed and fingerprint lock released.
        // Attempt company SMTP notification safely without risking stored enquiry persistence.
        $this->notifyAfterCommit($saved);

        return [
            'outcome' => 'created',
            'enquiry' => $saved,
        ];
    }

    private function notifyAfterCommit(Enquiry $savedEnquiry): void
    {
        if ($this->mailerService === null) {
            return;
        }

        try {
            $this->mailerService->deliverAndTrackPersistedEnquiry($savedEnquiry, $this->enquiryRepository);
        } catch (Throwable $exception) {
            $this->logger?->error('Post-commit SMTP notification handler raised an exception', [
                'reference_code' => $savedEnquiry->referenceCode,
                'exception' => $exception::class,
            ], 'mail');
        }
    }

    private function generateUniqueReferenceCode(): string
    {
        $year = gmdate('Y');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $randomPart = strtoupper(bin2hex(random_bytes(4)));
            $candidate = sprintf('DGM-%s-%s', $year, $randomPart);

            if (!$this->enquiryRepository->referenceCodeExists($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to allocate unique enquiry reference code.');
    }
}
