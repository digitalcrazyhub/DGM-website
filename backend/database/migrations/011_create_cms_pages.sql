-- Migration 011: Create cms_pages table representing website pages

CREATE TABLE IF NOT EXISTS `cms_pages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(160) NOT NULL,
    `slug` VARCHAR(160) NOT NULL,
    `template` VARCHAR(60) NOT NULL DEFAULT 'default',
    `nav_visible` TINYINT(1) NOT NULL DEFAULT 1,
    `nav_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'published',
    `seo_title` VARCHAR(160) NULL DEFAULT NULL,
    `seo_description` VARCHAR(300) NULL DEFAULT NULL,
    `og_image_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cms_pages_slug` (`slug`),
    KEY `idx_pages_status_nav` (`status`, `nav_visible`, `nav_order`),
    CONSTRAINT `fk_pages_og_image`
        FOREIGN KEY (`og_image_id`) REFERENCES `cms_media` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `fk_pages_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `fk_pages_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
