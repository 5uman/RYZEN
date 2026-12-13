ALTER TABLE disaster_reports
    ADD COLUMN IF NOT EXISTS contact_name VARCHAR(150) NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS contact_phone VARCHAR(30) NULL AFTER contact_name,
    ADD COLUMN IF NOT EXISTS affected_people INT UNSIGNED NOT NULL DEFAULT 0 AFTER longitude,
    ADD COLUMN IF NOT EXISTS help_needed TEXT NULL AFTER affected_people;
