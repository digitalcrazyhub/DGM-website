-- Migration 007: Create activity_logs security & operational audit table

CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `action_type` VARCHAR(50) NOT NULL,
    `entity_type` VARCHAR(40) NULL DEFAULT NULL,
    `entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `details_json` JSON NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_activity_created` (`created_at` DESC),
    KEY `idx_activity_admin` (`admin_user_id`, `created_at` DESC),
    KEY `idx_activity_entity` (`entity_type`, `entity_id`),
    CONSTRAINT `fk_activity_admin_user`
        FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
