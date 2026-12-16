<?php declare(strict_types=1);

namespace App\Models;

/**
 * Typed Enquiry domain entity matching the approved `enquiries` schema.
 * Strictly separates internal storage fields from public visitor confirmation payloads.
 */
final readonly class Enquiry
{
    public function __construct(
        public ?int $id,
        public string $referenceCode,
        public string $fullName,
        public string $email,
        public string $phone,
        public string $phoneDigits,
        public string $propertyType,
        public string $enquiryType,
        public ?int $serviceId,
        public string $serviceSlug,
        public string $location,
        public string $message,
        public string $enquirySource,
        public bool $consentAccepted,
        public string $consentAcceptedAt,
        public string $privacyPolicyVersion,
        public string $submissionFingerprint,
        public ?string $ipAddress,
        public string $status = 'new',
    ) {
    }

    public function withId(int $id): self
    {
        return new self(
            id: $id,
            referenceCode: $this->referenceCode,
            fullName: $this->fullName,
            email: $this->email,
            phone: $this->phone,
            phoneDigits: $this->phoneDigits,
            propertyType: $this->propertyType,
            enquiryType: $this->enquiryType,
            serviceId: $this->serviceId,
            serviceSlug: $this->serviceSlug,
            location: $this->location,
            message: $this->message,
            enquirySource: $this->enquirySource,
            consentAccepted: $this->consentAccepted,
            consentAcceptedAt: $this->consentAcceptedAt,
            privacyPolicyVersion: $this->privacyPolicyVersion,
            submissionFingerprint: $this->submissionFingerprint,
            ipAddress: $this->ipAddress,
            status: $this->status,
        );
    }

    /**
     * Public API response projection — excludes internal DB IDs, fingerprints, IP, and raw fields.
     *
     * @return array{reference_code: string, status: string, submitted_at: string}
     */
    public function toPublicConfirmation(): array
    {
        return [
            'reference_code' => $this->referenceCode,
            'status' => $this->status,
            'submitted_at' => $this->consentAcceptedAt,
        ];
    }
}
