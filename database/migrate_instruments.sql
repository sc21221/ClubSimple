CREATE TABLE IF NOT EXISTS `instruments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `manufacture_year` int(11) DEFAULT NULL,
  `condition` text DEFAULT NULL,
  `ownership_type` varchar(20) NOT NULL CHECK (`ownership_type` IN ('club', 'loan')),
  `member_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_instruments_member_id` (`member_id`),
  CONSTRAINT `fk_instruments_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `instrument_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `instrument_id` int(11) NOT NULL,
  `type` varchar(20) NOT NULL CHECK (`type` IN ('loan_contract', 'insurance', 'maintenance', 'repair')),
  `title` varchar(255) NOT NULL,
  `document_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `storage_key` varchar(64) DEFAULT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `mime_type` varchar(255) DEFAULT NULL,
  `file_size` bigint DEFAULT NULL,
  CHECK ((`storage_key` IS NULL AND `file_name` IS NULL AND `mime_type` IS NULL AND `file_size` IS NULL) OR
         (`storage_key` IS NOT NULL AND `file_name` IS NOT NULL AND `mime_type` IS NOT NULL AND `file_size` IS NOT NULL AND `file_size` >= 0)),
  PRIMARY KEY (`id`),
  KEY `idx_instrument_documents_instrument_id` (`instrument_id`),
  CONSTRAINT `fk_instrument_documents_instrument` FOREIGN KEY (`instrument_id`) REFERENCES `instruments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;