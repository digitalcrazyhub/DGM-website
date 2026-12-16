-- Migration 012: Create cms_sections table for page section components

CREATE TABLE IF NOT EXISTS `cms_sections` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `page_id` INT UNSIGNED NOT NULL,
    `component_type` VARCHAR(60) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `background_style` VARCHAR(40) NOT NULL DEFAULT 'light',
    `content_json` JSON NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sections_page_order` (`page_id`, `display_order`),
    CONSTRAINT `fk_sections_page`
        FOREIGN KEY (`page_id`) REFERENCES `cms_pages` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
