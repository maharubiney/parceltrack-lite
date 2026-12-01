-- ParcelTrack Lite - Module 3 database script (MySQL / MariaDB)
-- Run AFTER Member 1's users/audit_logs tables and Member 2's m2_schema.sql.
-- m2_schema.sql already creates `parcels` and `status_history` with every column
-- Module 3 needs, so Module 3 creates no tables.
--
-- Both statements are OPTIONAL. Run once. A "Duplicate column / key name" error
-- means it is already there and can be ignored.

-- Lets the audit log keep a short detail text (logging still works without it)
ALTER TABLE audit_logs ADD COLUMN details VARCHAR(255) NULL;

-- Speeds up the dashboard counts
CREATE INDEX idx_parcels_status ON parcels (current_status);
