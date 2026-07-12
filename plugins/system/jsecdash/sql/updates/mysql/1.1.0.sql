-- Schema update for plg_system_jsecdash 1.1.0
-- Adds the per-username brute-force lockout table.

CREATE TABLE IF NOT EXISTS `#__jsecdash_user_lockouts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(255) NOT NULL,
    `reason` VARCHAR(255) NOT NULL DEFAULT '',
    `created` DATETIME NOT NULL,
    `expires` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_jsecdash_user_lockouts_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
