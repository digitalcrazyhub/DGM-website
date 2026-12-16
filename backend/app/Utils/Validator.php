<?php declare(strict_types=1);

namespace App\Utils;

use App\Config\DomainCatalog;

/**
 * Server-side enquiry input validator mirroring and enforcing all rules from
 * approved contact.html, contact.js, DomainCatalog, and MySQL column limits.
 */
final class Validator
{
    public const MAX_FULL_NAME_LENGTH = 120;
    public const MIN_FULL_NAME_LENGTH = 2;
    public const MAX_EMAIL_LENGTH = 190;
    public const MAX_PHONE_LENGTH = 30;
    public const MIN_PHONE_DIGITS = 10;
    public const MAX_PHONE_DIGITS = 12;
    public const MAX_LOCATION_LENGTH = 120;
    public const MIN_LOCATION_LENGTH = 2;
    public const MIN_MESSAGE_LENGTH = 10;
    public const MAX_MESSAGE_LENGTH = 2000;
    public const MAX_ENQUIRY_SOURCE_LENGTH = 60;

    /**
     * Validate public contact enquiry submission JSON payload.
     *
     * @param array<string, mixed> $input
     * @return array{
     *   valid: bool,
     *   errors: array<string, string>,
     *   data: array{
     *     full_name: string,
     *     email: string,
     *     phone: string,
     *     phone_digits: string,
     *     property_type: string,
     *     enquiry_type: string,
     *     service_slug: string,
     *     location: string,
     *     message: string,
     *     consent: bool,
     *     enquiry_source: string
     *   }
     * }
     */
    public static function validatePublicEnquiry(array $input): array
    {
        $errors = [];

        $rawFullName = $input['full_name'] ?? '';
        $rawEmail = $input['email'] ?? '';
        $rawPhone = $input['phone'] ?? '';
        $rawPropertyType = $input['property_type'] ?? '';
        $rawEnquiryType = $input['enquiry_type'] ?? '';
        $rawServiceSlug = $input['service_slug'] ?? '';
        $rawLocation = $input['location'] ?? '';
        $rawMessage = $input['message'] ?? '';
        $rawConsent = $input['consent'] ?? null;
        $rawSource = $input['enquiry_source'] ?? 'contact';

        // Header-injection sanity check on single-line identity fields
        if (
            Sanitizer::hasHeaderInjectionChars($rawFullName)
            || Sanitizer::hasHeaderInjectionChars($rawEmail)
            || Sanitizer::hasHeaderInjectionChars($rawPhone)
            || Sanitizer::hasHeaderInjectionChars($rawLocation)
        ) {
            if (Sanitizer::hasHeaderInjectionChars($rawFullName)) {
                $errors['full_name'] = 'Full name contains unsupported line break characters.';
            }
            if (Sanitizer::hasHeaderInjectionChars($rawEmail)) {
                $errors['email'] = 'Email address contains invalid characters.';
            }
            if (Sanitizer::hasHeaderInjectionChars($rawPhone)) {
                $errors['phone'] = 'Phone number contains invalid characters.';
            }
            if (Sanitizer::hasHeaderInjectionChars($rawLocation)) {
                $errors['location'] = 'Property location contains invalid characters.';
            }
        }

        $fullName = Sanitizer::cleanSingleLine($rawFullName);
        $email = Sanitizer::normalizeEmail($rawEmail);
        $phone = Sanitizer::cleanSingleLine($rawPhone);
        $phoneDigits = Sanitizer::extractPhoneDigits($phone);
        $propertyType = Sanitizer::cleanSlug($rawPropertyType);
        $enquiryType = Sanitizer::cleanSlug($rawEnquiryType);
        $serviceSlug = Sanitizer::cleanSlug($rawServiceSlug);
        $location = Sanitizer::cleanSingleLine($rawLocation);
        $message = Sanitizer::cleanMultiLine($rawMessage);
        $consent = $rawConsent === true;
        $enquirySource = self::normalizeEnquirySource($rawSource);

        // 1. full_name
        if (!isset($errors['full_name'])) {
            $nameLen = self::length($fullName);
            if ($nameLen < self::MIN_FULL_NAME_LENGTH) {
                $errors['full_name'] = 'Please enter your full name (at least 2 characters).';
            } elseif ($nameLen > self::MAX_FULL_NAME_LENGTH) {
                $errors['full_name'] = 'Full name must be 120 characters or fewer.';
            }
        }

        // 2. email
        if (!isset($errors['email'])) {
            if ($email === '') {
                $errors['email'] = 'Please enter your email address.';
            } elseif (
                strlen($email) > self::MAX_EMAIL_LENGTH
                || !self::hasValidEmailLocalPart($email)
                || !self::hasValidEmailDomain($email)
            ) {
                $errors['email'] = 'Please enter a valid email address (for example, name@example.com).';
            }
        }

        // 3. phone (10-digit Indian mobile, optionally prefixed by +91)
        if (!isset($errors['phone'])) {
            if ($phone === '') {
                $errors['phone'] = 'Please enter your phone number.';
            } elseif (!self::isValidPhone($phone, $phoneDigits)) {
                $errors['phone'] = 'Please enter a valid 10-digit Indian mobile number, optionally prefixed by +91.';
            } else {
                $phoneDigits = self::normalizeIndianMobileDigits($phoneDigits) ?? $phoneDigits;
            }
        }

        // 4. property_type
        if (!array_key_exists($propertyType, DomainCatalog::PROPERTY_TYPES)) {
            $errors['property_type'] = 'Please select a valid property type.';
        }

        // 5. enquiry_type
        if (!array_key_exists($enquiryType, DomainCatalog::ENQUIRY_TYPES)) {
            $errors['enquiry_type'] = 'Please select a valid enquiry type.';
        }

        // 6. service_slug (never accept service_id from browser; only the 9 approved services or 'general-enquiry')
        $isApprovedService = DomainCatalog::isApprovedServiceSlug($serviceSlug);
        $isGeneralEnquiry = $serviceSlug === DomainCatalog::GENERAL_ENQUIRY_OPTION['slug'];
        if (!$isApprovedService && !$isGeneralEnquiry) {
            $errors['service_slug'] = 'Please select one of the nine approved services or General Enquiry.';
        }

        // 7. location
        if (!isset($errors['location'])) {
            $locLen = self::length($location);
            if ($locLen < self::MIN_LOCATION_LENGTH) {
                $errors['location'] = 'Please enter your property location or area in Chennai.';
            } elseif ($locLen > self::MAX_LOCATION_LENGTH) {
                $errors['location'] = 'Property location must be 120 characters or fewer.';
            }
        }

        // 8. message
        $msgLen = self::length($message);
        if ($msgLen < self::MIN_MESSAGE_LENGTH) {
            $errors['message'] = 'Please describe your maintenance requirement in at least 10 characters.';
        } elseif ($msgLen > self::MAX_MESSAGE_LENGTH) {
            $errors['message'] = 'Message must be 2,000 characters or fewer.';
        }

        // 9. consent (explicit boolean true only)
        if (!$consent) {
            $errors['consent'] = 'Please confirm your consent so we can process your enquiry.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'phone_digits' => $phoneDigits,
                'property_type' => $propertyType,
                'enquiry_type' => $enquiryType,
                'service_slug' => $serviceSlug,
                'location' => $location,
                'message' => $message,
                'consent' => $consent,
                'enquiry_source' => $enquirySource,
            ],
        ];
    }

    public static function isValidPhone(string $phone, string $digits): bool
    {
        if (strlen($phone) === 0 || strlen($phone) > self::MAX_PHONE_LENGTH) {
            return false;
        }

        if (preg_match('/^[+\d\s().-]+$/', $phone) !== 1) {
            return false;
        }

        $firstPlus = strpos($phone, '+');
        if ($firstPlus !== false) {
            if ($firstPlus !== 0 || strrpos($phone, '+') !== 0) {
                return false;
            }
        }

        return self::normalizeIndianMobileDigits($digits) !== null;
    }

    private static function normalizeIndianMobileDigits(string $digits): ?string
    {
        if (strlen($digits) === self::MAX_PHONE_DIGITS && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return strlen($digits) === self::MIN_PHONE_DIGITS
            && preg_match('/^[6-9]\d{9}$/', $digits) === 1
                ? $digits
                : null;
    }

    private static function hasValidEmailLocalPart(string $email): bool
    {
        $atPos = strrpos($email, '@');
        if ($atPos === false) {
            return false;
        }

        $localPart = substr($email, 0, $atPos);
        return strlen($localPart) <= 64
            && preg_match('/^[A-Za-z0-9_%+-]+(?:\.[A-Za-z0-9_%+-]+)*$/D', $localPart) === 1;
    }

    private static function hasValidEmailDomain(string $email): bool
    {
        $atPos = strrpos($email, '@');
        if ($atPos === false) {
            return false;
        }

        $domain = substr($email, $atPos + 1);
        if ($domain === '' || strlen($domain) > 253 || !str_contains($domain, '.') || str_contains($domain, '..')) {
            return false;
        }

        $labels = explode('.', $domain);
        $lastIndex = count($labels) - 1;
        foreach ($labels as $index => $label) {
            if ($label === '' || strlen($label) > 63) {
                return false;
            }
            if (preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?$/', $label) !== 1) {
                return false;
            }
            if ($index === $lastIndex && preg_match('/^(?:[A-Za-z]{2,}|xn--[A-Za-z0-9]{2,})$/i', $label) !== 1) {
                return false;
            }
        }

        return true;
    }

    private static function normalizeEnquirySource(mixed $rawSource): string
    {
        $clean = Sanitizer::cleanSlug($rawSource);
        if ($clean === '' || strlen($clean) > self::MAX_ENQUIRY_SOURCE_LENGTH) {
            return 'contact';
        }

        return $clean === 'contact' ? 'contact' : 'contact';
    }

    private static function length(string $text): int
    {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    }
}
