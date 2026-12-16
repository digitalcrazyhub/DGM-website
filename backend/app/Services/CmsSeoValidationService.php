<?php declare(strict_types=1);

namespace App\Services;

final class CmsSeoValidationService
{
    /**
     * @var list<string>
     */
    public const ALLOWED_SCHEMA_TYPES = [
        'Organization',
        'LocalBusiness',
        'Service',
        'WebSite',
        'WebPage',
        'BreadcrumbList',
        'FAQPage',
    ];

    /**
     * @param array<string, mixed> $pageData
     * @param list<array<string, mixed>> $allPages
     * @return list<string>
     */
    public static function validatePageSeo(array $pageData, array $allPages = []): array
    {
        $errors = [];

        $seoTitle = trim((string) ($pageData['seo_title'] ?? ''));
        if ($seoTitle === '') {
            $errors[] = "Missing SEO title.";
        } elseif (mb_strlen($seoTitle) > 160) {
            $errors[] = "SEO title exceeds maximum length of 160 characters.";
        }

        $seoDesc = trim((string) ($pageData['seo_description'] ?? ''));
        if ($seoDesc === '') {
            $errors[] = "Missing meta description.";
        } elseif (mb_strlen($seoDesc) > 300) {
            $errors[] = "Meta description exceeds maximum length of 300 characters.";
        }

        foreach (self::validateSeoMetadataFields($pageData['canonical_url'] ?? null, $pageData['structured_data'] ?? null) as $metadataError) {
            $errors[] = $metadataError;
        }

        // Duplicate checks
        $currentPageId = $pageData['id'] ?? null;
        if ($seoTitle !== '') {
            foreach ($allPages as $p) {
                if (($p['id'] ?? null) !== $currentPageId && trim((string) ($p['seo_title'] ?? '')) === $seoTitle) {
                    $errors[] = "Duplicate SEO title detected across pages.";
                    break;
                }
            }
        }

        if ($seoDesc !== '') {
            foreach ($allPages as $p) {
                if (($p['id'] ?? null) !== $currentPageId && trim((string) ($p['seo_description'] ?? '')) === $seoDesc) {
                    $errors[] = "Duplicate meta description detected across pages.";
                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * Validates optional canonical_url and structured_data metadata fields.
     *
     * @return list<string>
     */
    public static function validateSeoMetadataFields(mixed $canonicalUrlRaw, mixed $structuredData): array
    {
        $errors = [];

        if ($canonicalUrlRaw !== null && !is_string($canonicalUrlRaw)) {
            $errors[] = "Canonical URL must be a valid string or null.";
        } else {
            $canonicalUrl = trim((string) ($canonicalUrlRaw ?? ''));
            if ($canonicalUrl !== '') {
                $parts = @parse_url($canonicalUrl);
                $isRelativePath = str_starts_with($canonicalUrl, '/')
                    && !str_starts_with($canonicalUrl, '//')
                    && !str_contains($canonicalUrl, '\\')
                    && is_array($parts)
                    && !isset($parts['scheme'], $parts['host'], $parts['user'], $parts['pass']);
                $isCanonicalHost = is_array($parts)
                    && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
                    && in_array(strtolower((string) ($parts['host'] ?? '')), ['dgmfacilityservices.com', 'www.dgmfacilityservices.com'], true)
                    && !isset($parts['user'], $parts['pass']);
                if (preg_match('/[\x00-\x20\x7f]/', $canonicalUrl) === 1) {
                    $errors[] = "Canonical URL cannot contain whitespace or control characters.";
                } elseif (!$isRelativePath && !$isCanonicalHost) {
                    $errors[] = "Canonical URL must be a same-site path or HTTPS URL on dgmfacilityservices.com.";
                } elseif (isset($parts['fragment'])) {
                    $errors[] = "Canonical URL cannot contain a fragment.";
                }
            }
        }

        if ($structuredData !== null && $structuredData !== '') {
            if (is_string($structuredData)) {
                $decoded = json_decode($structuredData, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $errors[] = "Structured data must be valid JSON.";
                } else {
                    self::validateSchemaObject($decoded, $errors);
                }
            } elseif (is_array($structuredData)) {
                self::validateSchemaObject($structuredData, $errors);
            } else {
                $errors[] = "Structured data must be a valid JSON object or string.";
            }
        }

        return $errors;
    }

    /**
     * @param mixed $data
     * @param list<string> $errors
     */
    private static function validateSchemaObject(mixed $data, array &$errors): void
    {
        if (!is_array($data)) {
            $errors[] = "Structured data root must be a JSON object.";
            return;
        }

        $type = $data['@type'] ?? null;
        if ($type === null) {
            $errors[] = "Structured data missing '@type' property.";
            return;
        }

        if (is_array($type)) {
            foreach ($type as $t) {
                if (!is_string($t) || !in_array($t, self::ALLOWED_SCHEMA_TYPES, true)) {
                    $errors[] = 'Disallowed or unsupported schema type.';
                }
            }
        } elseif (is_string($type)) {
            if (!in_array($type, self::ALLOWED_SCHEMA_TYPES, true)) {
                $errors[] = "Disallowed or unsupported schema type: '{$type}'.";
            }
        } else {
            $errors[] = "Invalid '@type' property in structured data.";
        }
    }
}
