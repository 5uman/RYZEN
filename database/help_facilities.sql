CREATE TABLE IF NOT EXISTS help_facilities (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    facility_type ENUM(
        'Hospital',
        'Emergency shelter',
        'Food distribution centre',
        'Drinking water point',
        'Medical supply centre'
    ) NOT NULL,
    address VARCHAR(255) NOT NULL,
    district VARCHAR(100) NOT NULL,
    contact_phone VARCHAR(30) NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    source_name VARCHAR(150) NULL,
    source_url VARCHAR(500) NULL,
    is_verified TINYINT(1) NOT NULL DEFAULT 0,
    is_simulated TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_help_facilities_visibility (is_verified, is_simulated, facility_type),
    INDEX idx_help_facilities_district (district)
) ENGINE=InnoDB;

INSERT INTO help_facilities
    (name, facility_type, address, district, latitude, longitude, source_name, is_verified, is_simulated)
SELECT 'SIMULATED Hospital - Kathmandu', 'Hospital', 'SIMULATED map point only - not a real facility', 'Kathmandu', 27.7172000, 85.3240000, 'RescueMind demo data', 0, 1
WHERE NOT EXISTS (SELECT 1 FROM help_facilities WHERE name = 'SIMULATED Hospital - Kathmandu' AND is_simulated = 1);

INSERT INTO help_facilities
    (name, facility_type, address, district, latitude, longitude, source_name, is_verified, is_simulated)
SELECT 'SIMULATED Emergency Shelter - Kathmandu', 'Emergency shelter', 'SIMULATED map point only - not a real facility', 'Kathmandu', 27.7088000, 85.3206000, 'RescueMind demo data', 0, 1
WHERE NOT EXISTS (SELECT 1 FROM help_facilities WHERE name = 'SIMULATED Emergency Shelter - Kathmandu' AND is_simulated = 1);

INSERT INTO help_facilities
    (name, facility_type, address, district, latitude, longitude, source_name, is_verified, is_simulated)
SELECT 'SIMULATED Food Distribution Centre - Sunsari', 'Food distribution centre', 'SIMULATED map point only - not a real facility', 'Sunsari', 26.6630000, 87.2740000, 'RescueMind demo data', 0, 1
WHERE NOT EXISTS (SELECT 1 FROM help_facilities WHERE name = 'SIMULATED Food Distribution Centre - Sunsari' AND is_simulated = 1);

INSERT INTO help_facilities
    (name, facility_type, address, district, latitude, longitude, source_name, is_verified, is_simulated)
SELECT 'SIMULATED Drinking Water Point - Kathmandu', 'Drinking water point', 'SIMULATED map point only - not a real facility', 'Kathmandu', 27.6840000, 85.3180000, 'RescueMind demo data', 0, 1
WHERE NOT EXISTS (SELECT 1 FROM help_facilities WHERE name = 'SIMULATED Drinking Water Point - Kathmandu' AND is_simulated = 1);

INSERT INTO help_facilities
    (name, facility_type, address, district, latitude, longitude, source_name, is_verified, is_simulated)
SELECT 'SIMULATED Medical Supply Centre - Kathmandu', 'Medical supply centre', 'SIMULATED map point only - not a real facility', 'Kathmandu', 27.7240000, 85.3360000, 'RescueMind demo data', 0, 1
WHERE NOT EXISTS (SELECT 1 FROM help_facilities WHERE name = 'SIMULATED Medical Supply Centre - Kathmandu' AND is_simulated = 1);
