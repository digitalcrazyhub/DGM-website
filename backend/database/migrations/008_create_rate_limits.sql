-- Migration 008: Create rate_limits sliding-window throttling table

CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope_key` CHAR(64) NOT NULL,
    `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `window_started_at` DATETIME NOT NULL,
    `blocked_until` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rate_limits_scope_key` (`scope_key`),
    KEY `idx_rate_window` (`window_started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
