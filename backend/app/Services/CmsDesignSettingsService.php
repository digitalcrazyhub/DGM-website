<?php declare(strict_types=1);

namespace App\Services;

use App\Models\CmsDesignToken;
use App\Repositories\CmsSettingsRepository;
use InvalidArgumentException;

final class CmsDesignSettingsService
{
    /** @var list<string> */
    public const ALLOWED_TOKEN_KEYS = [
        'primary_color',
        'secondary_color',
        'accent_color',
        'bg_light',
        'text_color',
        'heading_color',
        'font_family_base',
        'border_radius_base',
    ];

    /** @var array<string, string> */
    public const TOKEN_CSS_VARIABLES = [
        'primary_color' => '--primary-color',
        'secondary_color' => '--secondary-color',
        'accent_color' => '--accent-color',
        'bg_light' => '--bg-light',
        'text_color' => '--text-color',
        'heading_color' => '--heading-color',
        'font_family_base' => '--font-family-base',
        'border_radius_base' => '--border-radius-base',
    ];

    /** @var list<string> */
    private const ALLOWED_SETTING_KEYS = [
        'company_name',
        'tagline',
        'support_email',
        'contact_phone',
        'business_address',
        'business_hours',
    ];

    public function __construct(
        private readonly CmsSettingsRepository $settingsRepository,
    ) {
    }

    public static function validateTokenValue(string $key, string $value): string
    {
        if (!in_array($key, self::ALLOWED_TOKEN_KEYS, true)) {
            throw new InvalidArgumentException("Unsupported design token '{$key}'.");
        }

        $trimmed = trim($value);
        if (
            $trimmed === ''
            || mb_strlen($trimmed, 'UTF-8') > 255
            || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1
        ) {
            throw new InvalidArgumentException("Design token '{$key}' must be between 1 and 255 valid characters.");
        }

        if (str_ends_with($key, '_color')) {
            if (preg_match('/^#(?:[A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $trimmed) !== 1) {
                throw new InvalidArgumentException("Invalid color hex format for token '{$key}'.");
            }
            return $trimmed;
        }

        if ($key === 'border_radius_base') {
            if (preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|%)$/', $trimmed) !== 1) {
                throw new InvalidArgumentException("Invalid CSS length format for token '{$key}'.");
            }
            return $trimmed;
        }

        // Strict CSS font-family stack allowlist: prevents CSS breakouts, comments, url(), or expression().
        if (preg_match('/[;{}<>:\\\\\/()@]|expression\s*\(|url\s*\(|javascript:/i', $trimmed) === 1) {
            throw new InvalidArgumentException("Invalid characters in design token '{$key}'.");
        }

        $families = explode(',', $trimmed);
        if ($families === [] || count($families) > 12) {
            throw new InvalidArgumentException("Invalid font family list in design token '{$key}'.");
        }

        foreach ($families as $family) {
            $item = trim($family);
            if ($item === '') {
                throw new InvalidArgumentException("Empty font family entry in design token '{$key}'.");
            }
            $isSingleQuoted = preg_match("/^'[A-Za-z0-9][A-Za-z0-9\\s_-]*'$/", $item) === 1;
            $isDoubleQuoted = preg_match('/^"[A-Za-z0-9][A-Za-z0-9\\s_-]*"$/', $item) === 1;
            $isUnquoted = preg_match('/^-?[A-Za-z][A-Za-z0-9-]*(?:\s+[A-Za-z0-9-]+)*$/', $item) === 1;
            if (!$isSingleQuoted && !$isDoubleQuoted && !$isUnquoted) {
                throw new InvalidArgumentException("Disallowed font family token in '{$key}'.");
            }
        }

        return $trimmed;
    }

    /**
     * Validate and map design token records into safe CSS custom property declarations.
     *
     * @param array<int|string, mixed> $tokens
     * @return array<string, string>
     */
    public static function sanitizeTokenDeclarations(array $tokens): array
    {
        $declarations = [];

        foreach ($tokens as $mapKey => $item) {
            if ($item instanceof CmsDesignToken) {
                $key = $item->tokenKey;
                $rawValue = $item->tokenValue;
            } elseif (is_array($item)) {
                if (!array_key_exists('token_key', $item) || !array_key_exists('token_value', $item)) {
                    continue;
                }
                $key = (string) $item['token_key'];
                $rawValue = (string) $item['token_value'];
            } elseif (is_string($mapKey) && (is_string($item) || is_numeric($item))) {
                $key = $mapKey;
                $rawValue = (string) $item;
            } else {
                continue;
            }

            if (!isset(self::TOKEN_CSS_VARIABLES[$key])) {
                continue;
            }

            try {
                $safeValue = self::validateTokenValue($key, $rawValue);
            } catch (InvalidArgumentException) {
                continue;
            }

            $declarations[self::TOKEN_CSS_VARIABLES[$key]] = $safeValue;
        }

        return $declarations;
    }

    /**
     * Build a CSP-safe CSS stylesheet containing validated :root design token overrides.
     *
     * @param array<int|string, mixed> $tokens
     */
    public static function renderDesignTokenCss(array $tokens): string
    {
        $declarations = self::sanitizeTokenDeclarations($tokens);
        if ($declarations === []) {
            return '';
        }

        $lines = [];
        foreach ($declarations as $cssVar => $safeValue) {
            $lines[] = "  {$cssVar}: {$safeValue};";
        }

        return ":root {\n" . implode("\n", $lines) . "\n}\n";
    }

    public function updateToken(string $key, string $value): bool
    {
        $validated = self::validateTokenValue($key, $value);
        return $this->settingsRepository->updateDesignToken($key, $validated);
    }

    public function updateSetting(string $key, ?string $value): bool
    {
        if (!in_array($key, self::ALLOWED_SETTING_KEYS, true)) {
            throw new InvalidArgumentException("Unsupported website setting key '{$key}'.");
        }

        $normalized = $value !== null ? trim($value) : null;
        if ($normalized !== null) {
            if (mb_strlen($normalized, 'UTF-8') > 500 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $normalized)) {
                throw new InvalidArgumentException("Setting value for '{$key}' is invalid or exceeds 500 characters.");
            }
            if ($key === 'support_email' && $normalized !== '' && filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException("Setting 'support_email' must be a valid email address.");
            }
            if ($key === 'company_name' && $normalized !== '' && $normalized !== 'DGM Facility Services') {
                throw new InvalidArgumentException("Setting 'company_name' must remain DGM Facility Services.");
            }
            if ($key === 'contact_phone' && mb_strlen($normalized, 'UTF-8') > 80) {
                throw new InvalidArgumentException("Setting 'contact_phone' must be 80 characters or fewer.");
            }
            if ($key === 'business_hours' && mb_strlen($normalized, 'UTF-8') > 160) {
                throw new InvalidArgumentException("Setting 'business_hours' must be 160 characters or fewer.");
            }
        }

        return $this->settingsRepository->updateSetting($key, $normalized);
    }
}
