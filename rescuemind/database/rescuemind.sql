CREATE DATABASE IF NOT EXISTS rescuemind
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE rescuemind;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    username VARCHAR(100) NOT NULL,
    phone VARCHAR(30) NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('Citizen', 'Coordinator', 'Rescue Team', 'Admin') NOT NULL DEFAULT 'Citizen',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_username (username),
    INDEX idx_users_role (role)
) ENGINE=InnoDB;

CREATE TABLE disaster_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_code VARCHAR(30) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    disaster_type ENUM('Flood', 'Landslide', 'Earthquake', 'Fire', 'Storm', 'Other') NOT NULL,
    location VARCHAR(255) NOT NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    description TEXT NOT NULL,
    severity ENUM('Critical', 'High', 'Medium', 'Low') NOT NULL DEFAULT 'Medium',
    confirmed_priority ENUM('Critical', 'High', 'Medium', 'Low') NULL,
    image_path VARCHAR(255) NULL,
    status ENUM('Pending', 'Verified', 'In Progress', 'Resolved', 'Rejected') NOT NULL DEFAULT 'Pending',
    internal_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reports_code (report_code),
    INDEX idx_reports_type_status (disaster_type, status),
    INDEX idx_reports_priority (confirmed_priority),
    INDEX idx_reports_location (location),
    INDEX idx_reports_created (created_at),
    CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE rescue_teams (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    team_name VARCHAR(150) NOT NULL,
    team_leader VARCHAR(150) NOT NULL,
    contact_number VARCHAR(30) NOT NULL,
    location VARCHAR(255) NOT NULL,
    specialization VARCHAR(150) NOT NULL,
    member_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('Available', 'Assigned', 'Busy', 'Offline') NOT NULL DEFAULT 'Available',
    user_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_teams_status (status),
    CONSTRAINT fk_teams_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE team_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    response_status ENUM('Assigned', 'Acknowledged', 'On the Way', 'At Location', 'Completed') NOT NULL DEFAULT 'Assigned',
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    notes TEXT NULL,
    INDEX idx_assignments_report_status (report_id, response_status),
    UNIQUE KEY uq_active_assignment (report_id, team_id),
    CONSTRAINT fk_assignments_report FOREIGN KEY (report_id) REFERENCES disaster_reports(id) ON DELETE CASCADE,
    CONSTRAINT fk_assignments_team FOREIGN KEY (team_id) REFERENCES rescue_teams(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE resources (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    category ENUM('Food', 'Drinking water', 'Medicine', 'First-aid kits', 'Blankets', 'Tents', 'Rescue equipment') NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 0,
    unit VARCHAR(40) NOT NULL,
    storage_location VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_resources_category (category),
    INDEX idx_resources_quantity (quantity)
) ENGINE=InnoDB;

CREATE TABLE resource_transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id INT UNSIGNED NOT NULL,
    report_id INT UNSIGNED NULL,
    user_id INT UNSIGNED NOT NULL,
    transaction_type ENUM('Distribution', 'Restock', 'Adjustment') NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_transactions_resource (resource_id),
    INDEX idx_transactions_report (report_id),
    CONSTRAINT fk_transactions_resource FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
    CONSTRAINT fk_transactions_report FOREIGN KEY (report_id) REFERENCES disaster_reports(id) ON DELETE SET NULL,
    CONSTRAINT fk_transactions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ai_analyses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id INT UNSIGNED NOT NULL,
    model_name VARCHAR(100) NULL,
    disaster_type VARCHAR(100) NULL,
    situation_summary TEXT NULL,
    suggested_priority ENUM('Critical', 'High', 'Medium', 'Low') NULL,
    potential_risks JSON NULL,
    missing_information JSON NULL,
    suggested_response JSON NULL,
    resource_requirements JSON NULL,
    safety_recommendations JSON NULL,
    raw_response JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ai_report (report_id),
    CONSTRAINT fk_ai_report FOREIGN KEY (report_id) REFERENCES disaster_reports(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(500) NOT NULL,
    link VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notifications_user_read (user_id, is_read),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    report_id INT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_logs_user (user_id),
    INDEX idx_logs_report (report_id),
    INDEX idx_logs_created (created_at),
    CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_logs_report FOREIGN KEY (report_id) REFERENCES disaster_reports(id) ON DELETE SET NULL
) ENGINE=InnoDB;
