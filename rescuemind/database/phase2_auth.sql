USE rescuemind;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS username VARCHAR(100) NULL AFTER email;

CREATE UNIQUE INDEX IF NOT EXISTS uq_users_username ON users (username);

INSERT INTO roles (name, description)
SELECT 'Citizen', 'Citizens can submit and track disaster reports'
WHERE EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'roles')
  AND NOT EXISTS (SELECT 1 FROM roles WHERE name = 'Citizen');

INSERT INTO roles (name, description)
SELECT 'Rescue Team', 'Rescue teams receive assignments and update response status'
WHERE EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'roles')
  AND NOT EXISTS (SELECT 1 FROM roles WHERE name = 'Rescue Team');
