-- Migration 010: Create cms_media library table

CREATE TABLE IF NOT EXISTS `cms_media` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `filename` VARCHAR(190) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL,
    `width` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `height` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `alt_text` VARCHAR(255) NULL DEFAULT NULL,
    `folder` VARCHAR(60) NOT NULL DEFAULT 'uploads',
    `uploaded_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cms_media_filename` (`filename`),
    KEY `idx_media_folder` (`folder`),
    KEY `idx_media_created` (`created_at` DESC),
    CONSTRAINT `fk_media_uploaded_by`
        FOREIGN KEY (`uploaded_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
