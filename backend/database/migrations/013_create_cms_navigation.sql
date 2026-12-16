-- Migration 013: Create cms_navigation and footer configuration tables

CREATE TABLE IF NOT EXISTS `cms_navigation_menus` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(60) NOT NULL,
    `slug` VARCHAR(60) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_nav_menu_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_navigation_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `menu_id` TINYINT UNSIGNED NOT NULL,
    `parent_id` INT UNSIGNED NULL DEFAULT NULL,
    `label` VARCHAR(80) NOT NULL,
    `url` VARCHAR(255) NOT NULL,
    `page_id` INT UNSIGNED NULL DEFAULT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `target_blank` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_nav_menu_order` (`menu_id`, `parent_id`, `display_order`),
    CONSTRAINT `fk_nav_menu`
        FOREIGN KEY (`menu_id`) REFERENCES `cms_navigation_menus` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_nav_parent`
        FOREIGN KEY (`parent_id`) REFERENCES `cms_navigation_items` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_nav_page`
        FOREIGN KEY (`page_id`) REFERENCES `cms_pages` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_footer_columns` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(80) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_footer_col_order` (`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_footer_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `column_id` TINYINT UNSIGNED NOT NULL,
    `label` VARCHAR(80) NOT NULL,
    `url` VARCHAR(255) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_footer_link_order` (`column_id`, `display_order`),
    CONSTRAINT `fk_footer_column`
        FOREIGN KEY (`column_id`) REFERENCES `cms_footer_columns` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
