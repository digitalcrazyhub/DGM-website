-- Migration 014: Create cms_page_revisions table for snapshot history and rollbacks

CREATE TABLE IF NOT EXISTS `cms_page_revisions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `page_id` INT UNSIGNED NOT NULL,
    `snapshot_json` JSON NOT NULL,
    `published_by` INT UNSIGNED NULL DEFAULT NULL,
    `published_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_revisions_page` (`page_id`, `published_at` DESC),
    CONSTRAINT `fk_revisions_page`
        FOREIGN KEY (`page_id`) REFERENCES `cms_pages` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_revisions_publisher`
        FOREIGN KEY (`published_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
