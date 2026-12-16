<?php declare(strict_types=1);

namespace App\Config;

/**
 * Authoritative DGM Facility Services Domain Catalogue.
 *
 * Strictly enforces the 9 confirmed services.
 * Maintenance Contracts is a distinct business offering (never a 10th service).
 * General Enquiry is a contact form routing selection (never a service category).
 */
final class DomainCatalog
{
    /**
     * Exact nine approved DGM property maintenance services.
     *
     * @var array<string, string>
     */
    public const APPROVED_SERVICES = [
        'electrical-services' => 'Electrical Services',
        'plumbing-services' => 'Plumbing Services',
        'ac-services' => 'AC Services',
        'deep-cleaning' => 'Deep Cleaning',
        'pest-control-services' => 'Pest Control Services',
        'painting-services' => 'Painting Services',
        'carpentry-services' => 'Carpentry Services',
        'structural-repairs' => 'Structural Repairs',
        'waterproofing-services' => 'Waterproofing Services',
    ];

    /**
     * Approved presentation metadata for the 9 canonical service catalogue items.
     *
     * @var array<string, array{name: string, icon: string, image: string, alt: string, desc: string, url: string}>
     */
    public const APPROVED_SERVICE_META = [
        'electrical-services' => [
            'name' => 'Electrical Services',
            'icon' => 'icon-zap',
            'image' => '/assets/images/services/dgm-electrical-service.png',
            'alt' => 'Illustrative architectural diagram for Electrical Services showing circuit panel inspection and distribution lines',
            'desc' => 'Everyday electrical upkeep keeps homes safe and commercial workspaces running smoothly. Our technicians handle wiring inspections, switchboard and distribution panel checks, lighting fixtures, and electrical fault troubleshooting.',
            'url' => 'electrical-services.html',
        ],
        'plumbing-services' => [
            'name' => 'Plumbing Services',
            'icon' => 'icon-droplets',
            'image' => '/assets/images/services/dgm-plumbing-service.png',
            'alt' => 'Illustrative architectural diagram for Plumbing Services showing supply pipes, control valves, and pressure checks',
            'desc' => 'Timely plumbing care prevents water wastage and interior wall dampness. We cover tap, valve, and sanitary fixture maintenance, concealed or exposed leak rectification, drain clearing, and overhead tank supply line upkeep.',
            'url' => 'plumbing-services.html',
        ],
        'ac-services' => [
            'name' => 'AC Services',
            'icon' => 'icon-wind',
            'image' => '/assets/images/services/dgm-ac-service.png',
            'alt' => 'Illustrative architectural diagram for AC Services showing split air conditioner servicing and airflow upkeep',
            'desc' => "In Chennai's warm coastal climate, air conditioners work hard across most months of the year. Our servicing covers filter and coil cleaning, condensate drain maintenance, and cooling checks to support steady indoor comfort.",
            'url' => 'ac-services.html',
        ],
        'deep-cleaning' => [
            'name' => 'Deep Cleaning',
            'icon' => 'icon-sparkles',
            'image' => '/assets/images/services/dgm-deep-cleaning-service.png',
            'alt' => 'Illustrative architectural diagram for Deep Cleaning showing surface scrubbing and interior sanitization',
            'desc' => 'Going well beyond daily sweeping, deep cleaning removes built-up grime in hard-to-reach zones. Scope includes kitchen and washroom descaling, floor scrubbing, glass and surface cleaning, and post-repair tidy-up.',
            'url' => 'deep-cleaning.html',
        ],
        'pest-control-services' => [
            'name' => 'Pest Control Services',
            'icon' => 'icon-bug',
            'image' => '/assets/images/services/dgm-pest-control-service.png',
            'alt' => 'Illustrative architectural diagram for Pest Control Services showing perimeter inspection and indoor protection',
            'desc' => 'Warm temperatures and urban moisture make planned pest management important for hygiene and woodwork protection. We coordinate indoor and perimeter inspections alongside targeted treatments for residential and commercial spaces.',
            'url' => 'pest-control-services.html',
        ],
        'painting-services' => [
            'name' => 'Painting Services',
            'icon' => 'icon-paintbrush',
            'image' => '/assets/images/services/dgm-painting-service.png',
            'alt' => 'Illustrative architectural diagram for Painting Services showing surface preparation, primer layers, and wall finishing',
            'desc' => 'Clean wall coatings protect plasterwork while keeping living and working spaces presentable. Our work covers surface sanding, putty preparation, interior and exterior repainting, touch-ups, and common-area refreshes.',
            'url' => 'painting-services.html',
        ],
        'carpentry-services' => [
            'name' => 'Carpentry Services',
            'icon' => 'icon-hammer',
            'image' => '/assets/images/services/dgm-carpentry-service.png',
            'alt' => 'Illustrative architectural diagram for Carpentry Services showing door alignment, hinges, and lock hardware',
            'desc' => 'Coastal humidity often causes wooden doors, drawers, and fittings to swell or lose alignment. We carry out door planing, lock and hinge replacements, door-closer adjustments, cabinet hardware repairs, and general woodwork upkeep.',
            'url' => 'carpentry-services.html',
        ],
        'structural-repairs' => [
            'name' => 'Structural Repairs',
            'icon' => 'icon-hard-hat',
            'image' => '/assets/images/services/dgm-structural-repair-service.png',
            'alt' => 'Illustrative architectural diagram for Structural Repairs showing masonry restoration and concrete spalling repair',
            'desc' => 'Salt-laden coastal air and moisture can accelerate plaster cracking and concrete spalling over time. We address masonry crack rectification, damaged concrete patches, balcony and staircase surface restoration, and civil upkeep.',
            'url' => 'structural-repairs.html',
        ],
        'waterproofing-services' => [
            'name' => 'Waterproofing Services',
            'icon' => 'icon-umbrella',
            'image' => '/assets/images/services/dgm-water-proofing-service.png',
            'alt' => 'Illustrative architectural diagram for Waterproofing Services showing terrace moisture barrier and concrete slab protection',
            'desc' => 'Heavy monsoon rain and wet-area seepage quickly damage interior paint and concrete slabs if left untreated. We handle terrace and roof sealing, bathroom and sunken-slab waterproofing, and external wall dampness control.',
            'url' => 'waterproofing-services.html',
        ],
    ];

    /**
     * Separate business offering (NOT a 10th service).
     *
     * @var array{slug: string, name: string}
     */
    public const MAINTENANCE_CONTRACTS_OFFERING = [
        'slug' => 'maintenance-contract',
        'name' => 'Maintenance Contracts',
    ];

    /**
     * Contact form routing option when enquiry spans multiple trades or general questions
     * (NOT a service category).
     *
     * @var array{slug: string, name: string}
     */
    public const GENERAL_ENQUIRY_OPTION = [
        'slug' => 'general-enquiry',
        'name' => 'General Enquiry',
    ];

    /**
     * Exact Property Type selections from approved contact.html.
     *
     * @var array<string, string>
     */
    public const PROPERTY_TYPES = [
        'independent_house' => 'Independent House',
        'apartment' => 'Apartment',
        'residential_association' => 'Residential Association',
        'office' => 'Office',
        'commercial_building' => 'Commercial Building',
        'other' => 'Other',
    ];

    /**
     * Exact Enquiry Type selections from approved contact.html.
     *
     * @var array<string, string>
     */
    public const ENQUIRY_TYPES = [
        'residential_maintenance' => 'Residential Maintenance',
        'commercial_maintenance' => 'Commercial Maintenance',
        'maintenance_contract' => 'Maintenance Contract',
        'individual_service' => 'Individual Service Enquiry',
        'general_enquiry' => 'General Enquiry',
    ];

    /**
     * Authoritative three admin roles matching 002_create_admin_users.sql.
     *
     * @var list<string>
     */
    public const ADMIN_ROLES = [
        'super_admin',
        'manager',
        'staff',
    ];

    /**
     * Approved RBAC capability matrix (deny-by-default for any unlisted capability or role).
     *
     * @var array<string, list<string>>
     */
    public const ROLE_CAPABILITIES = [
        'staff' => [
            'enquiries.view',
            'enquiries.update_status',
            'enquiries.add_note',
            'notifications.manage_own',
        ],
        'manager' => [
            'enquiries.view',
            'enquiries.update_status',
            'enquiries.add_note',
            'notifications.manage_own',
            'enquiries.assign',
            'enquiries.retry_mail',
            'activity.view',
            'cms.pages.manage',
            'cms.content.manage',
            'cms.design.manage',
            'cms.settings.manage',
            'cms.media.view',
            'cms.media.upload',
            'cms.media.update',
            'cms.media.delete',
            'cms.navigation.view',
            'cms.navigation.manage',
            'cms.footer.view',
            'cms.footer.manage',
            'cms.seo.view',
            'cms.seo.manage',
            'cms.seo.validate',
        ],
        'super_admin' => [
            'enquiries.view',
            'enquiries.update_status',
            'enquiries.add_note',
            'notifications.manage_own',
            'enquiries.assign',
            'enquiries.retry_mail',
            'activity.view',
            'admins.manage',
            'cms.pages.manage',
            'cms.content.manage',
            'cms.design.manage',
            'cms.settings.manage',
            'cms.media.view',
            'cms.media.upload',
            'cms.media.update',
            'cms.media.delete',
            'cms.navigation.view',
            'cms.navigation.manage',
            'cms.footer.view',
            'cms.footer.manage',
            'cms.seo.view',
            'cms.seo.manage',
            'cms.seo.validate',
        ],
    ];

    /**
     * Return all nine approved services keyed by canonical slug.
     *
     * @return array<string, string>
     */
    public static function services(): array
    {
        return self::APPROVED_SERVICES;
    }

    /**
     * Return the nine canonical service slugs.
     *
     * @return list<string>
     */
    public static function serviceSlugs(): array
    {
        return array_keys(self::APPROVED_SERVICES);
    }

    /**
     * Verify whether a slug belongs strictly to the nine approved services.
     * Returns false for 'maintenance-contract' and 'general-enquiry'.
     */
    public static function isApprovedServiceSlug(string $slug): bool
    {
        return array_key_exists($slug, self::APPROVED_SERVICES);
    }

    public static function isValidRole(string $role): bool
    {
        return in_array($role, self::ADMIN_ROLES, true);
    }

    /**
     * Return approved capability list for a valid role, or [] for unknown roles.
     *
     * @return list<string>
     */
    public static function capabilitiesForRole(string $role): array
    {
        return self::ROLE_CAPABILITIES[$role] ?? [];
    }
}
