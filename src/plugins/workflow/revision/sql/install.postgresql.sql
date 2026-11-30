--
-- Workflow - Revision: which item is a revision (draft copy) of which original.
--
-- One revision per original at a time (primary key), and a copy belongs to one original.
--
CREATE TABLE IF NOT EXISTS "#__workflow_revisions" (
  "context" varchar(100) DEFAULT 'com_content.article' NOT NULL,
  "original_id" bigint DEFAULT 0 NOT NULL,
  "copy_id" bigint DEFAULT 0 NOT NULL,
  "created_by" bigint DEFAULT 0 NOT NULL,
  "created" timestamp without time zone NOT NULL,
  "original_stage_id" bigint DEFAULT 0 NOT NULL,
  "original_modified" timestamp without time zone,
  "conflict_seen" timestamp without time zone,
  PRIMARY KEY ("context", "original_id"),
  CONSTRAINT "#__workflow_revisions_idx_copy" UNIQUE ("context", "copy_id")
);

CREATE INDEX IF NOT EXISTS "#__workflow_revisions_idx_created_by" ON "#__workflow_revisions" ("created_by");
