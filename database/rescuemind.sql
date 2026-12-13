-- RescueMind database schema
-- Structure reflects the live application database (schema-adaptive app code).
-- Import with:  mysql -u root < database/rescuemind.sql

CREATE DATABASE IF NOT EXISTS rescuemind
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE rescuemind;

SET FOREIGN_KEY_CHECKS = 0;

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `affected_households` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `location_id` int(10) unsigned NOT NULL,
  `household_count` int(10) unsigned NOT NULL DEFAULT 0,
  `vulnerable_count` int(10) unsigned NOT NULL DEFAULT 0,
  `food_needed` int(10) unsigned NOT NULL DEFAULT 0,
  `water_needed` int(10) unsigned NOT NULL DEFAULT 0,
  `medical_needed` int(10) unsigned NOT NULL DEFAULT 0,
  `shelter_needed` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `location_id` (`location_id`),
  CONSTRAINT `affected_households_ibfk_1` FOREIGN KEY (`location_id`) REFERENCES `affected_locations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `affected_locations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `disaster_event_id` int(10) unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  `district` varchar(100) NOT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `affected_people` int(10) unsigned NOT NULL DEFAULT 0,
  `accessibility_status` varchar(30) NOT NULL DEFAULT 'Unknown',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `disaster_event_id` (`disaster_event_id`),
  CONSTRAINT `affected_locations_ibfk_1` FOREIGN KEY (`disaster_event_id`) REFERENCES `disaster_events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(10) unsigned DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_action` (`action`,`created_at`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=74 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `disaster_events` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `disaster_type` varchar(50) NOT NULL,
  `district` varchar(100) NOT NULL,
  `municipality` varchar(100) DEFAULT NULL,
  `start_time` datetime NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'Active',
  `description` text DEFAULT NULL,
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_disaster_event_status` (`status`,`disaster_type`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `emergency_reports` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_reference` varchar(30) NOT NULL,
  `disaster_event_id` int(10) unsigned DEFAULT NULL,
  `submitted_by` int(10) unsigned DEFAULT NULL,
  `contact_name` varchar(150) DEFAULT NULL,
  `contact_phone` varchar(30) DEFAULT NULL,
  `disaster_type` varchar(50) NOT NULL,
  `district` varchar(100) NOT NULL,
  `municipality` varchar(100) DEFAULT NULL,
  `exact_location` varchar(150) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `affected_people` int(10) unsigned NOT NULL DEFAULT 0,
  `injured_people` int(10) unsigned NOT NULL DEFAULT 0,
  `missing_people` int(10) unsigned NOT NULL DEFAULT 0,
  `evacuation_needed` int(10) unsigned NOT NULL DEFAULT 0,
  `food_requirements` int(10) unsigned NOT NULL DEFAULT 0,
  `water_requirements` int(10) unsigned NOT NULL DEFAULT 0,
  `medical_requirements` int(10) unsigned NOT NULL DEFAULT 0,
  `shelter_requirements` int(10) unsigned NOT NULL DEFAULT 0,
  `vulnerable_households` int(10) unsigned NOT NULL DEFAULT 0,
  `road_accessibility` varchar(30) NOT NULL DEFAULT 'Unknown',
  `description` text DEFAULT NULL,
  `help_needed` text DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'Submitted',
  `priority_level` varchar(20) NOT NULL DEFAULT 'Unassessed',
  `priority_score` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `priority_explanation` text DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `report_reference` (`report_reference`),
  KEY `idx_report_status_priority` (`status`,`priority_level`),
  KEY `idx_report_location` (`district`,`municipality`),
  KEY `disaster_event_id` (`disaster_event_id`),
  KEY `submitted_by` (`submitted_by`),
  CONSTRAINT `emergency_reports_ibfk_1` FOREIGN KEY (`disaster_event_id`) REFERENCES `disaster_events` (`id`) ON DELETE SET NULL,
  CONSTRAINT `emergency_reports_ibfk_2` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `environmental_data` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `district` varchar(100) NOT NULL,
  `observed_at` date NOT NULL,
  `rainfall_mm` decimal(8,2) DEFAULT NULL,
  `river_level_m` decimal(8,2) DEFAULT NULL,
  `temperature_c` decimal(5,2) DEFAULT NULL,
  `land_cover` varchar(100) DEFAULT NULL,
  `elevation_m` int(11) DEFAULT NULL,
  `data_source` varchar(150) NOT NULL,
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_environmental_location_date` (`district`,`observed_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `help_facilities` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `facility_type` enum('Hospital','Emergency shelter','Food distribution centre','Drinking water point','Medical supply centre') NOT NULL,
  `address` varchar(255) NOT NULL,
  `district` varchar(100) NOT NULL,
  `contact_phone` varchar(30) DEFAULT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `source_name` varchar(150) DEFAULT NULL,
  `source_url` varchar(500) DEFAULT NULL,
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_help_facilities_visibility` (`is_verified`,`is_simulated`,`facility_type`),
  KEY `idx_help_facilities_district` (`district`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `hospitals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `district` varchar(100) NOT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `available_beds` int(10) unsigned NOT NULL DEFAULT 0,
  `emergency_facilities` varchar(255) DEFAULT NULL,
  `contact_details` varchar(255) DEFAULT NULL,
  `data_status` varchar(30) NOT NULL DEFAULT 'Demonstration',
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `warehouse_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `quantity` decimal(12,2) NOT NULL DEFAULT 0.00,
  `reserved_quantity` decimal(12,2) NOT NULL DEFAULT 0.00,
  `expiry_date` date DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory` (`warehouse_id`,`category_id`),
  KEY `idx_inventory_quantity` (`quantity`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `inventory_ibfk_1` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `resource_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `missing_person_reports` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tracking_code` varchar(40) NOT NULL,
  `reporter_user_id` int(10) unsigned NOT NULL,
  `missing_person_name` varchar(150) NOT NULL,
  `age` tinyint(3) unsigned NOT NULL,
  `gender` varchar(50) DEFAULT NULL,
  `photo_filename` varchar(69) NOT NULL,
  `photo_mime` varchar(30) NOT NULL DEFAULT 'image/jpeg',
  `last_known_location` varchar(500) NOT NULL,
  `date_last_seen` date NOT NULL,
  `physical_description` text NOT NULL,
  `reporter_name` varchar(150) NOT NULL,
  `reporter_phone` varchar(30) NOT NULL,
  `review_status` enum('Pending','Verified','Rejected') NOT NULL DEFAULT 'Pending',
  `case_status` enum('Missing','Found','Closed') NOT NULL DEFAULT 'Missing',
  `public_location` varchar(255) DEFAULT NULL,
  `public_summary` varchar(1200) DEFAULT NULL,
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_missing_person_tracking_code` (`tracking_code`),
  KEY `idx_missing_person_reporter` (`reporter_user_id`,`created_at`),
  KEY `idx_missing_person_public` (`review_status`,`case_status`),
  KEY `fk_missing_person_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_missing_person_reporter` FOREIGN KEY (`reporter_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_missing_person_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_role` int(10) unsigned DEFAULT NULL,
  `recipient_user` int(10) unsigned DEFAULT NULL,
  `title` varchar(150) NOT NULL,
  `message` varchar(500) NOT NULL,
  `notification_type` varchar(30) NOT NULL DEFAULT 'info',
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(10) unsigned DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `recipient_role` (`recipient_role`),
  KEY `idx_notifications_recipient` (`recipient_user`,`is_read`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`recipient_role`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`recipient_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_attachments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` int(10) unsigned NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `stored_path` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` int(10) unsigned NOT NULL,
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `report_id` (`report_id`),
  CONSTRAINT `report_attachments_ibfk_1` FOREIGN KEY (`report_id`) REFERENCES `emergency_reports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rescue_members` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `team_id` int(10) unsigned NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `role` varchar(100) DEFAULT NULL,
  `skills` varchar(255) DEFAULT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `team_id` (`team_id`),
  CONSTRAINT `rescue_members_ibfk_1` FOREIGN KEY (`team_id`) REFERENCES `rescue_teams` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rescue_missions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `team_id` int(10) unsigned NOT NULL,
  `report_id` int(10) unsigned DEFAULT NULL,
  `mission_status` varchar(30) NOT NULL DEFAULT 'Pending',
  `objective` text DEFAULT NULL,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `team_id` (`team_id`),
  KEY `report_id` (`report_id`),
  KEY `assigned_by` (`assigned_by`),
  CONSTRAINT `rescue_missions_ibfk_1` FOREIGN KEY (`team_id`) REFERENCES `rescue_teams` (`id`),
  CONSTRAINT `rescue_missions_ibfk_2` FOREIGN KEY (`report_id`) REFERENCES `emergency_reports` (`id`) ON DELETE SET NULL,
  CONSTRAINT `rescue_missions_ibfk_3` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rescue_teams` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `team_name` varchar(150) NOT NULL,
  `team_type` varchar(80) NOT NULL,
  `skills` varchar(255) DEFAULT NULL,
  `vehicle_capacity` int(10) unsigned NOT NULL DEFAULT 0,
  `availability_status` varchar(30) NOT NULL DEFAULT 'Available',
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `resource_allocations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` int(10) unsigned NOT NULL,
  `warehouse_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `quantity` decimal(12,2) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'Recommended',
  `explanation` text DEFAULT NULL,
  `approved_by` int(10) unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `report_id` (`report_id`),
  KEY `warehouse_id` (`warehouse_id`),
  KEY `category_id` (`category_id`),
  KEY `approved_by` (`approved_by`),
  CONSTRAINT `resource_allocations_ibfk_1` FOREIGN KEY (`report_id`) REFERENCES `emergency_reports` (`id`),
  CONSTRAINT `resource_allocations_ibfk_2` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`),
  CONSTRAINT `resource_allocations_ibfk_3` FOREIGN KEY (`category_id`) REFERENCES `resource_categories` (`id`),
  CONSTRAINT `resource_allocations_ibfk_4` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `resource_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `unit` varchar(30) NOT NULL,
  `is_life_support` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `resource_distributions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `allocation_id` int(10) unsigned NOT NULL,
  `distributed_by` int(10) unsigned DEFAULT NULL,
  `quantity` decimal(12,2) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'Prepared',
  `notes` text DEFAULT NULL,
  `distributed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `allocation_id` (`allocation_id`),
  KEY `distributed_by` (`distributed_by`),
  CONSTRAINT `resource_distributions_ibfk_1` FOREIGN KEY (`allocation_id`) REFERENCES `resource_allocations` (`id`),
  CONSTRAINT `resource_distributions_ibfk_2` FOREIGN KEY (`distributed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `risk_assessments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `district` varchar(100) NOT NULL,
  `hazard_type` varchar(50) NOT NULL,
  `risk_level` varchar(20) NOT NULL,
  `risk_score` tinyint(3) unsigned NOT NULL,
  `explanation` text DEFAULT NULL,
  `assessment_date` date NOT NULL,
  `model_version` varchar(30) NOT NULL DEFAULT 'prototype-v1',
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `shelters` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `district` varchar(100) NOT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `total_capacity` int(10) unsigned NOT NULL DEFAULT 0,
  `current_occupancy` int(10) unsigned NOT NULL DEFAULT 0,
  `facilities` varchar(255) DEFAULT NULL,
  `contact_details` varchar(255) DEFAULT NULL,
  `data_status` varchar(30) NOT NULL DEFAULT 'Demonstration',
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_activity` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `activity_type` varchar(50) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user_activity` (`user_id`,`created_at`),
  CONSTRAINT `user_activity_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` int(10) unsigned NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(190) NOT NULL,
  `username` varchar(100) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `role_id` (`role_id`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `volunteer_applications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(150) NOT NULL,
  `mobile_number` varchar(30) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `location` varchar(255) NOT NULL,
  `help_type` varchar(100) NOT NULL,
  `availability` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_volunteer_applications_status` (`status`),
  KEY `idx_volunteer_applications_created` (`created_at`),
  KEY `fk_volunteer_applications_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_volunteer_applications_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `volunteer_assignments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `volunteer_id` int(10) unsigned NOT NULL,
  `report_id` int(10) unsigned NOT NULL,
  `assigned_by` int(10) unsigned NOT NULL,
  `status` enum('Assigned','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Assigned',
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_volunteer_assignments_volunteer_status` (`volunteer_id`,`status`),
  KEY `idx_volunteer_assignments_report_status` (`report_id`,`status`),
  KEY `fk_volunteer_assignments_assigner` (`assigned_by`),
  CONSTRAINT `fk_volunteer_assignments_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_volunteer_assignments_volunteer` FOREIGN KEY (`volunteer_id`) REFERENCES `volunteer_applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `warehouses` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `district` varchar(100) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `capacity_score` int(10) unsigned NOT NULL DEFAULT 100,
  `status` varchar(30) NOT NULL DEFAULT 'Operational',
  `is_simulated` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

SET FOREIGN_KEY_CHECKS = 1;

-- Reference data required by the application (role names and resource categories).

INSERT INTO `roles` (`id`, `name`, `description`) VALUES
    (1, 'Administrator', 'Full system administration'),
    (2, 'Emergency Coordinator', 'Verifies reports and coordinates response'),
    (3, 'Field Responder', 'Submits reports and updates field missions'),
    (4, 'Relief Warehouse Manager', 'Manages inventory and distributions'),
    (9, 'Citizen', 'Citizens can submit and track disaster reports'),
    (10, 'Rescue Team', 'Rescue teams receive assignments and update response status');

INSERT INTO `resource_categories` (`id`, `name`, `unit`, `is_life_support`) VALUES
    (1, 'Food packages', 'packages', 1),
    (2, 'Drinking-water kits', 'kits', 1),
    (3, 'Medical kits', 'kits', 1),
    (4, 'Blankets', 'pieces', 0),
    (5, 'Temporary shelter materials', 'sets', 0),
    (6, 'Rescue equipment', 'sets', 0),
    (7, 'Fuel', 'litres', 1),
    (8, 'Emergency vehicles', 'vehicles', 0);
