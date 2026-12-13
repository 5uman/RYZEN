ALTER TABLE emergency_reports
    ADD COLUMN IF NOT EXISTS contact_name VARCHAR(150) NULL AFTER submitted_by,
    ADD COLUMN IF NOT EXISTS contact_phone VARCHAR(30) NULL AFTER contact_name,
    ADD COLUMN IF NOT EXISTS help_needed TEXT NULL AFTER description;
