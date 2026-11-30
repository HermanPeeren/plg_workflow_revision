--
-- Workflow - Revision: which item is a revision (draft copy) of which original.
--
-- One revision per original at a time (primary key), and a copy belongs to one original.
--
CREATE TABLE IF NOT EXISTS `#__workflow_revisions` (
  `context` varchar(100) NOT NULL DEFAULT 'com_content.article',
  `original_id` int unsigned NOT NULL DEFAULT 0,
  `copy_id` int unsigned NOT NULL DEFAULT 0,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `created` datetime NOT NULL,
  `original_stage_id` int unsigned NOT NULL DEFAULT 0,
  `original_modified` datetime NULL DEFAULT NULL,
  `conflict_seen` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`context`, `original_id`),
  UNIQUE KEY `idx_copy` (`context`, `copy_id`),
  KEY `idx_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
