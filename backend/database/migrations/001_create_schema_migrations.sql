-- Migration 001: Create schema_migrations tracking table
-- Engine: InnoDB | Charset: utf8mb4 | Timestamps: UTC (connection time_zone = '+00:00')
-- Note: MySQL/MariaDB DDL statements trigger implicit commits and are not transactionally rolled back.

CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration` VARCHAR(140) NOT NULL,
    `checksum` CHAR(64) NOT NULL,
    `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_schema_migrations_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
