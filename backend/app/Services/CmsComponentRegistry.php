<?php declare(strict_types=1);

namespace App\Services;

final class CmsComponentRegistry
{
    /**
     * @var array<string, array{label: string, fields: array<string, array{type: string, required: bool, max_length?: int}>, allowed_backgrounds: list<string>}>
     */
    private const COMPONENTS = [
        'hero' => [
            'label' => 'Hero Section',
            'fields' => [
                'heading' => ['type' => 'string', 'required' => true, 'max_length' => 255],
                'subheading' => ['type' => 'string', 'required' => false, 'max_length' => 500],
                'cta_text' => ['type' => 'string', 'required' => false, 'max_length' => 100],
                'cta_url' => ['type' => 'url', 'required' => false, 'max_length' => 255],
                'background_image_id' => ['type' => 'int', 'required' => false],
            ],
            'allowed_backgrounds' => ['default', 'dark', 'light', 'gradient', 'brand'],
        ],
        'hero_carousel' => [
            'label' => 'Hero Banner Carousel',
            'fields' => [
                'heading' => ['type' => 'string', 'required' => false, 'max_length' => 255],
                'subtitle' => ['type' => 'string', 'required' => false, 'max_length' => 500],
                'cta_text' => ['type' => 'string', 'required' => false, 'max_length' => 100],
                'cta_url' => ['type' => 'url', 'required' => false, 'max_length' => 255],
                'slides' => ['type' => 'array', 'required' => true],
                'autoplay' => ['type' => 'bool', 'required' => false],
                'interval_seconds' => ['type' => 'int', 'required' => false],
                'transition_effect' => ['type' => 'string', 'required' => false, 'max_length' => 20],
                'transition_duration_ms' => ['type' => 'int', 'required' => false],
                'enabled' => ['type' => 'bool', 'required' => false],
            ],
            'allowed_backgrounds' => ['default', 'light', 'dark', 'brand'],
        ],
        'inner_banner' => [
            'label' => 'Common Inner Page Banner',
            'fields' => [
                'enabled' => ['type' => 'bool', 'required' => false],
                'use_global_defaults' => ['type' => 'bool', 'required' => false],
                'title' => ['type' => 'string', 'required' => false, 'max_length' => 255],
                'description' => ['type' => 'string', 'required' => false, 'max_length' => 500],
                'breadcrumb_label' => ['type' => 'string', 'required' => false, 'max_length' => 120],
                'parent_label' => ['type' => 'string', 'required' => false, 'max_length' => 120],
                'parent_url' => ['type' => 'url', 'required' => false, 'max_length' => 255],
                'image_id' => ['type' => 'int', 'required' => false],
                'image_path' => ['type' => 'url', 'required' => false, 'max_length' => 500],
                'alt_text' => ['type' => 'string', 'required' => false, 'max_length' => 255],
                'focal_position' => ['type' => 'string', 'required' => false, 'max_length' => 20],
                'overlay_strength' => ['type' => 'string', 'required' => false, 'max_length' => 20],
                'height' => ['type' => 'string', 'required' => false, 'max_length' => 20],
                'alignment' => ['type' => 'string', 'required' => false, 'max_length' => 20],
            ],
            'allowed_backgrounds' => ['default', 'dark', 'brand'],
        ],
        'services_grid' => [
            'label' => 'Services Grid',
            'fields' => [
                'title' => ['type' => 'string', 'required' => true, 'max_length' => 255],
                'subtitle' => ['type' => 'string', 'required' => false, 'max_length' => 500],
                'columns' => ['type' => 'int', 'required' => false],
            ],
            'allowed_backgrounds' => ['default', 'light', 'alt'],
        ],
        'features_list' => [
            'label' => 'Features / Strengths List',
            'fields' => [
                'title' => ['type' => 'string', 'required' => true, 'max_length' => 255],
                'items' => ['type' => 'array', 'required' => true],
            ],
            'allowed_backgrounds' => ['default', 'light'],
        ],
        'text_block' => [
            'label' => 'Rich Text Block',
            'fields' => [
                'heading' => ['type' => 'string', 'required' => false, 'max_length' => 255],
                'content' => ['type' => 'richtext', 'required' => true, 'max_length' => 10000],
            ],
            'allowed_backgrounds' => ['default', 'light', 'white'],
        ],
        'contact_cta' => [
            'label' => 'Contact CTA Banner',
            'fields' => [
                'title' => ['type' => 'string', 'required' => true, 'max_length' => 255],
                'button_label' => ['type' => 'string', 'required' => true, 'max_length' => 100],
                'button_url' => ['type' => 'url', 'required' => true, 'max_length' => 255],
            ],
            'allowed_backgrounds' => ['brand', 'dark', 'default'],
        ],
        'faq_accordion' => [
            'label' => 'FAQ Accordion',
            'fields' => [
                'title' => ['type' => 'string', 'required' => true, 'max_length' => 255],
                'faqs' => ['type' => 'array', 'required' => true],
            ],
            'allowed_backgrounds' => ['default', 'light'],
        ],
    ];

    public static function normalizeType(string $componentType): string
    {
        if ($componentType === 'feature_list') {
            return 'features_list';
        }
        return $componentType;
    }

    public static function isSupported(string $componentType): bool
    {
        $normalized = self::normalizeType($componentType);
        return isset(self::COMPONENTS[$normalized]);
    }

    /**
     * @return array{label: string, fields: array<string, array{type: string, required: bool, max_length?: int}>, allowed_backgrounds: list<string>}|null
     */
    public static function getDefinition(string $componentType): ?array
    {
        $normalized = self::normalizeType($componentType);
        return self::COMPONENTS[$normalized] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function getAllTypes(): array
    {
        return array_keys(self::COMPONENTS);
    }

    public static function isAllowedBackground(string $componentType, string $background): bool
    {
        $definition = self::getDefinition($componentType);
        return $definition !== null && in_array($background, $definition['allowed_backgrounds'], true);
    }
}
