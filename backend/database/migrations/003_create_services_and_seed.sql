-- Migration 003: Create services master catalogue table and idempotently seed strictly the 9 approved services
-- Note: Maintenance Contracts is a separate business offering (enquiries.enquiry_type = 'maintenance_contract').
-- Note: General Enquiry is an enquiry option (enquiries.service_id IS NULL / enquiry_type = 'general_enquiry').

CREATE TABLE IF NOT EXISTS `services` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(60) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_services_slug` (`slug`),
    KEY `idx_services_active_order` (`is_active`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `services` (`id`, `slug`, `name`, `display_order`, `is_active`)
VALUES
    (1, 'electrical-services', 'Electrical Services', 1, 1),
    (2, 'plumbing-services', 'Plumbing Services', 2, 1),
    (3, 'ac-services', 'AC Services', 3, 1),
    (4, 'deep-cleaning', 'Deep Cleaning', 4, 1),
    (5, 'pest-control-services', 'Pest Control Services', 5, 1),
    (6, 'painting-services', 'Painting Services', 6, 1),
    (7, 'carpentry-services', 'Carpentry Services', 7, 1),
    (8, 'structural-repairs', 'Structural Repairs', 8, 1),
    (9, 'waterproofing-services', 'Waterproofing Services', 9, 1)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `display_order` = VALUES(`display_order`),
    `is_active` = VALUES(`is_active`);
