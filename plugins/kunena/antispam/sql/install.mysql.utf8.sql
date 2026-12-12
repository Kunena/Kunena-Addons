CREATE TABLE IF NOT EXISTS `#__kunena_antispam_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `created` datetime NOT NULL,
  `user_id` int unsigned NOT NULL DEFAULT 0,
  `username` varchar(150) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `category_id` int unsigned NOT NULL DEFAULT 0,
  `topic_id` int unsigned NOT NULL DEFAULT 0,
  `subject` varchar(255) NOT NULL DEFAULT '',
  `action` varchar(10) NOT NULL DEFAULT '',
  `reasons` varchar(255) NOT NULL DEFAULT '',
  `flagged` tinyint unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_antispam_sfs` (
  `lookup` char(64) NOT NULL,
  `confidence` decimal(5,2) NOT NULL DEFAULT 0,
  `checked` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`lookup`),
  KEY `idx_checked` (`checked`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
