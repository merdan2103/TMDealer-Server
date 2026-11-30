-- Add a server-side attempt counter for email-change verification codes.
-- Safe to run repeatedly on MariaDB.
ALTER TABLE email_change_verifications
    ADD COLUMN IF NOT EXISTS attempt_count INT UNSIGNED NOT NULL DEFAULT 0;
