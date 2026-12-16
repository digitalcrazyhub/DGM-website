<?php declare(strict_types=1);

namespace App\Services;

final class CmsContentValidator
{
    /**
     * @param array<string, mixed>|string $content
     * @throws \InvalidArgumentException
     */
    public static function validate(string $componentType, array|string $content): void
    {
        if (!CmsComponentRegistry::isSupported($componentType)) {
            throw new \InvalidArgumentException("Unsupported component type: '{$componentType}'.");
        }

        $definition = CmsComponentRegistry::getDefinition($componentType);
        if (!$definition) {
            throw new \InvalidArgumentException("Component definition not found for: '{$componentType}'.");
        }

        $data = is_string($content) ? (json_decode($content, true) ?? []) : $content;
        if (!is_array($data)) {
            throw new \InvalidArgumentException("Component content must be a valid JSON object or array.");
        }

        // Check for disallowed/unknown fields
        $allowedFields = $definition['fields'];
        foreach (array_keys($data) as $fieldKey) {
            if (!isset($allowedFields[$fieldKey])) {
                throw new \InvalidArgumentException("Disallowed field '{$fieldKey}' for component type '{$componentType}'.");
            }
        }

        // Check required fields & types
        foreach ($allowedFields as $fieldName => $rules) {
            $value = $data[$fieldName] ?? null;
            $isRequired = $rules['required'] ?? false;

            if ($value === null || $value === '') {
                if ($isRequired) {
                    throw new \InvalidArgumentException("Missing required field '{$fieldName}' for component type '{$componentType}'.");
                }
                continue;
            }

            $type = $rules['type'];
            $maxLength = $rules['max_length'] ?? null;

            match ($type) {
                'string', 'richtext' => self::validateString((string) $value, $fieldName, $maxLength, $type === 'richtext'),
                'url' => self::validateUrl((string) $value, $fieldName),
                'int' => self::validateInt($value, $fieldName),
                'bool' => self::validateBool($value, $fieldName),
                'array' => self::validateArray($value, $fieldName, $componentType),
                default => throw new \InvalidArgumentException("Unknown validation type '{$type}'."),
            };
        }

        if ($componentType === 'inner_banner') {
            self::validateInnerBannerEnums($data);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function validateInnerBannerEnums(array $data): void
    {
        $enums = [
            'focal_position' => ['center', 'top', 'bottom', 'left', 'right'],
            'overlay_strength' => ['light', 'medium', 'strong'],
            'height' => ['compact', 'default', 'tall'],
            'alignment' => ['left', 'center'],
        ];

        foreach ($enums as $field => $allowed) {
            if (!isset($data[$field]) || $data[$field] === '') {
                continue;
            }
            $val = (string) $data[$field];
            if (!in_array($val, $allowed, true)) {
                throw new \InvalidArgumentException(
                    "Invalid value '{$val}' for inner_banner.{$field}. Allowed: " . implode(', ', $allowed) . '.'
                );
            }
        }
    }

    private static function validateString(string $val, string $field, ?int $maxLength, bool $isRichText): void
    {
        if ($maxLength !== null && mb_strlen($val) > $maxLength) {
            throw new \InvalidArgumentException("Field '{$field}' exceeds maximum length of {$maxLength} characters.");
        }

        // Reject script tags, PHP, JS
        $lower = mb_strtolower($val);
        if (str_contains($lower, '<script') || str_contains($lower, 'javascript:') || str_contains($lower, '<?php') || str_contains($lower, 'eval(')) {
            throw new \InvalidArgumentException("Field '{$field}' contains prohibited executable or script content.");
        }

        if (!$isRichText) {
            // Strict plain text check (no raw unescaped script/html)
            if (str_contains($val, '<') && str_contains($val, '>')) {
                // Allow basic safe formatting tags only if richtext, otherwise reject HTML
                throw new \InvalidArgumentException("Field '{$field}' contains HTML tags which are not permitted for plain text fields.");
            }
        }
    }

    private static function validateUrl(string $val, string $field): void
    {
        if (
            $val !== trim($val)
            || preg_match('/[\x00-\x20\x7F]/', $val) === 1
            || strpbrk($val, "\"'<>\\") !== false
        ) {
            throw new \InvalidArgumentException("Field '{$field}' contains unsupported URL characters.");
        }

        if (str_starts_with($val, '/') && !str_starts_with($val, '//')) {
            return;
        }
        if (str_starts_with($val, '#') && strlen($val) > 1) {
            return;
        }

        $parts = parse_url($val);
        if (
            is_array($parts)
            && isset($parts['scheme'], $parts['host'])
            && in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            && !isset($parts['user'])
            && !isset($parts['pass'])
        ) {
            return;
        }

        throw new \InvalidArgumentException("Field '{$field}' must be a safe relative path, anchor, or HTTP(S) URL.");
    }

    private static function validateInt(mixed $val, string $field): void
    {
        if (!is_int($val) && !is_numeric($val)) {
            throw new \InvalidArgumentException("Field '{$field}' must be an integer.");
        }
    }

    private static function validateBool(mixed $val, string $field): void
    {
        if (!is_bool($val) && $val !== 0 && $val !== 1 && $val !== '0' && $val !== '1' && $val !== 'true' && $val !== 'false') {
            throw new \InvalidArgumentException("Field '{$field}' must be a boolean value.");
        }
    }

    private static function validateArray(mixed $val, string $field, string $componentType = ''): void
    {
        if (!is_array($val)) {
            throw new \InvalidArgumentException("Field '{$field}' must be an array of items.");
        }

        if ($componentType === 'hero_carousel' && $field === 'slides') {
            if (empty($val)) {
                throw new \InvalidArgumentException("Carousel requires at least one slide.");
            }
            $allowedFocalPositions = ['center', 'top', 'bottom', 'left', 'right', 'right-30', 'right-12', 'right-10', 'right-14'];
            foreach ($val as $idx => $slide) {
                if (!is_array($slide)) {
                    throw new \InvalidArgumentException("Slide at index {$idx} must be an object.");
                }
                if (isset($slide['title'])) {
                    $title = (string) $slide['title'];
                    if (trim($title) === '') {
                        throw new \InvalidArgumentException("Slide at index {$idx} requires a non-empty title.");
                    }
                    self::validateString($title, "slides[{$idx}].title", 255, false);
                }

                if (!empty($slide['subtitle'])) {
                    self::validateString((string) $slide['subtitle'], "slides[{$idx}].subtitle", 500, false);
                }
                if (!empty($slide['cta_text'])) {
                    self::validateString((string) $slide['cta_text'], "slides[{$idx}].cta_text", 100, false);
                }
                if (!empty($slide['cta_url'])) {
                    self::validateUrl((string) $slide['cta_url'], "slides[{$idx}].cta_url");
                }
                $imagePath = (string) ($slide['image_path'] ?? '');
                if (trim($imagePath) === '') {
                    throw new \InvalidArgumentException("Slide at index {$idx} requires an image_path.");
                }
                self::validateString($imagePath, "slides[{$idx}].image_path", 500, false);

                if (isset($slide['media_id']) && $slide['media_id'] !== null && $slide['media_id'] !== '') {
                    self::validateInt($slide['media_id'], "slides[{$idx}].media_id");
                }
                if (isset($slide['image_id']) && $slide['image_id'] !== null && $slide['image_id'] !== '') {
                    self::validateInt($slide['image_id'], "slides[{$idx}].image_id");
                }
                if (!empty($slide['focal_position'])) {
                    $focal = (string) $slide['focal_position'];
                    if (!in_array($focal, $allowedFocalPositions, true)) {
                        throw new \InvalidArgumentException(
                            "Invalid focal_position '{$focal}' for slide at index {$idx}."
                        );
                    }
                }
                if (!empty($slide['alt_text'])) {
                    self::validateString((string) $slide['alt_text'], "slides[{$idx}].alt_text", 255, false);
                }
                if (isset($slide['sort_order'])) {
                    self::validateInt($slide['sort_order'], "slides[{$idx}].sort_order");
                }
                if (isset($slide['is_active'])) {
                    self::validateBool($slide['is_active'], "slides[{$idx}].is_active");
                }
            }
        }
    }
}
