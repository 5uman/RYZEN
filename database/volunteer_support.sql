CREATE TABLE IF NOT EXISTS volunteer_applications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    mobile_number VARCHAR(30) NOT NULL,
    email VARCHAR(190) NULL,
    location VARCHAR(255) NOT NULL,
    help_type VARCHAR(100) NOT NULL,
    availability VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT UNSIGNED NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_volunteer_applications_status (status),
    INDEX idx_volunteer_applications_created (created_at),
    CONSTRAINT fk_volunteer_applications_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS volunteer_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    volunteer_id INT UNSIGNED NOT NULL,
    report_id INT UNSIGNED NOT NULL,
    assigned_by INT UNSIGNED NOT NULL,
    status ENUM('Assigned', 'In Progress', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Assigned',
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_volunteer_assignments_volunteer_status (volunteer_id, status),
    INDEX idx_volunteer_assignments_report_status (report_id, status),
    CONSTRAINT fk_volunteer_assignments_volunteer
        FOREIGN KEY (volunteer_id) REFERENCES volunteer_applications(id) ON DELETE CASCADE,
    CONSTRAINT fk_volunteer_assignments_assigner
        FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
