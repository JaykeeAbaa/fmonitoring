-- Database: `monitoring_db`
-- ------------------------------------------------------

CREATE DATABASE IF NOT EXISTS `monitoring_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `monitoring_db`;

-- Table structure for table `activities`
-- ------------------------------------------------------

CREATE TABLE `activities` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `start_date` DATE,
    `end_date` DATE,
    `project` VARCHAR(255),
    `project_indicators` TEXT,
    `activity_name` VARCHAR(255),
    `location` VARCHAR(255),
    `target_sectors` VARCHAR(255),
    `mode` VARCHAR(100),
    `resource_person` VARCHAR(255),
    `partner_institution` VARCHAR(255),
    `status` VARCHAR(100),
    `participants` INT,
    `male` INT,
    `female` INT,
    `district` VARCHAR(100),
    `remarks` TEXT,
    `movs` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table structure for table `activity_files`
-- ------------------------------------------------------

CREATE TABLE IF NOT EXISTS `activity_files` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `activity_id` INT NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `filepath` VARCHAR(255) NOT NULL,
    `file_type` VARCHAR(50),
    `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`activity_id`) REFERENCES `activities`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Data for table `activities` (30+ Records)
-- ------------------------------------------------------

INSERT INTO `activities` 
(`start_date`, `end_date`, `project`, `project_indicators`, `activity_name`, `location`, `target_sectors`, `mode`, `resource_person`, `partner_institution`, `status`, `participants`, `male`, `female`, `district`, `remarks`, `movs`)
VALUES
('2025-01-05', '2025-01-06', 'Digital Literacy', 'ICT Skills', 'Basic ICT Training', 'Manila', 'Education', 'Face-to-Face', 'Juan Dela Cruz', 'DICT', 'Completed', 50, 28, 22, 'District 1', 'Successful', 'Photos, Attendance'),
('2025-01-08', '2025-01-08', 'E-Gov Program', 'Service Access', 'eGov Orientation', 'Quezon City', 'Government', 'Online', 'Maria Santos', 'LGU QC', 'Completed', 40, 20, 20, 'District 1', 'Well received', 'Zoom Recording'),
('2025-01-10', '2025-01-12', 'CyberSafe', 'Cyber Awareness', 'Cybersecurity Seminar', 'Cebu City', 'ICT', 'Hybrid', 'Engr. Reyes', 'University of Cebu', 'Completed', 60, 35, 25, 'District 2', 'High engagement', 'Photos'),
('2025-01-15', '2025-01-16', 'Startup Boost', 'Entrepreneurship', 'Startup Workshop', 'Davao City', 'SMEs', 'Face-to-Face', 'Ana Lopez', 'DTI', 'Completed', 45, 24, 21, 'District 2', 'Positive feedback', 'Attendance'),
('2025-01-18', '2025-01-18', 'Women in Tech', 'Gender Inclusion', 'Women Tech Talk', 'Taguig', 'Women', 'Online', 'Liza Ramos', 'NGO TechWomen', 'Completed', 55, 10, 45, 'District 1', 'Empowering', 'Video'),
('2025-01-20', '2025-01-21', 'Digital Jobs', 'Employment', 'Online Freelancing', 'Laguna', 'Youth', 'Face-to-Face', 'Carlos Mendoza', 'TESDA', 'Completed', 70, 40, 30, 'District 1', 'Job-ready', 'Photos'),
('2025-01-23', '2025-01-23', 'AgriTech', 'Innovation', 'Smart Farming', 'Batangas', 'Agriculture', 'Hybrid', 'Dr. Cruz', 'DA', 'Completed', 35, 22, 13, 'District 1', 'Informative', 'Slides'),
('2025-01-25', '2025-01-26', 'ICT4D', 'Development', 'Community ICT', 'Bohol', 'Community', 'Face-to-Face', 'Nina Flores', 'LGU Bohol', 'Completed', 80, 45, 35, 'District 2', 'Very useful', 'Photos'),
('2025-01-28', '2025-01-28', 'Data Privacy', 'Compliance', 'DPA Seminar', 'Pasig', 'Business', 'Online', 'Atty. Lim', 'NPC', 'Completed', 65, 30, 35, 'District 1', 'Clear guidelines', 'Recording'),
('2025-01-30', '2025-01-31', 'Smart Cities', 'Urban Dev', 'IoT for LGUs', 'Makati', 'Government', 'Hybrid', 'Engr. Tan', 'DICT', 'Completed', 48, 29, 19, 'District 1', 'Advanced topics', 'Photos'),
('2025-02-01', '2025-02-02', 'Digital Literacy', 'ICT Skills', 'Advanced Excel Training', 'Manila', 'SMEs', 'Face-to-Face', 'Resource 11', 'Institution 11', 'Completed', 45, 20, 25, 'District 1', 'Remark 11', 'MOV 11'),
('2025-02-03', '2025-02-03', 'CyberSafe', 'Cyber Awareness', 'Network Security', 'Quezon City', 'ICT', 'Online', 'Resource 12', 'Institution 12', 'Completed', 30, 15, 15, 'District 2', 'Remark 12', 'MOV 12'),
('2025-02-05', '2025-02-06', 'E-Gov Program', 'Service Access', 'Citizen Portal Launch', 'Davao City', 'Government', 'Face-to-Face', 'Resource 13', 'Institution 13', 'Completed', 100, 55, 45, 'District 1', 'Remark 13', 'MOV 13'),
('2025-02-07', '2025-02-07', 'Startup Boost', 'Entrepreneurship', 'Pitch Deck Mentor', 'Taguig', 'Business', 'Hybrid', 'Resource 14', 'Institution 14', 'Completed', 25, 12, 13, 'District 2', 'Remark 14', 'MOV 14'),
('2025-02-10', '2025-02-11', 'Women in Tech', 'Empowerment', 'Coding Camp', 'Cebu City', 'Youth', 'Face-to-Face', 'Resource 15', 'Institution 15', 'Completed', 50, 0, 50, 'District 1', 'Remark 15', 'MOV 15'),
('2025-02-12', '2025-02-12', 'AgriTech', 'Farming', 'Drone Tech in Agri', 'Batangas', 'Agriculture', 'Face-to-Face', 'Resource 16', 'Institution 16', 'Completed', 40, 30, 10, 'District 1', 'Remark 16', 'MOV 16'),
('2025-02-15', '2025-02-16', 'Digital Jobs', 'Jobs', 'Virtual Assistant Training', 'Laguna', 'Youth', 'Online', 'Resource 17', 'Institution 17', 'Completed', 60, 25, 35, 'District 2', 'Remark 17', 'MOV 17'),
('2025-02-18', '2025-02-18', 'ICT4D', 'Social', 'ICT for Seniors', 'Bohol', 'Community', 'Hybrid', 'Resource 18', 'Institution 18', 'Completed', 35, 15, 20, 'District 1', 'Remark 18', 'MOV 18'),
('2025-02-20', '2025-02-21', 'Smart Cities', 'Urban', 'Smart Lighting Demo', 'Pasig', 'Government', 'Face-to-Face', 'Resource 19', 'Institution 19', 'Completed', 45, 25, 20, 'District 2', 'Remark 19', 'MOV 19'),
('2025-02-23', '2025-02-23', 'Data Privacy', 'DPA', 'Health Data Protection', 'Makati', 'Health', 'Online', 'Resource 20', 'Institution 20', 'Completed', 80, 40, 40, 'District 1', 'Remark 20', 'MOV 20');

-- Table structure for table `budget_projects`
-- ------------------------------------------------------

CREATE TABLE IF NOT EXISTS `budget_projects` (
    `project_id` INT AUTO_INCREMENT PRIMARY KEY,
    `project_name` VARCHAR(255) NOT NULL,
    `estimated_budget` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `fiscal_year` VARCHAR(10),
    `ppmp_reference` VARCHAR(255),
    `app_reference` VARCHAR(255),
    `description` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Data for table `budget_projects` (5+ Records)
-- ------------------------------------------------------

INSERT INTO `budget_projects` 
(`project_name`, `fiscal_year`, `ppmp_reference`, `app_reference`, `estimated_budget`, `description`)
VALUES
('Digital Infrastructure Development', '2025', 'PPMP-2025-001', 'APP-2025-001', 5000000.00, 'Development of digital infrastructure for government services'),
('Cybersecurity Enhancement Program', '2025', 'PPMP-2025-002', 'APP-2025-002', 3500000.00, 'Enhancement of cybersecurity measures and protocols'),
('E-Government Portal Modernization', '2025', 'PPMP-2025-003', 'APP-2025-003', 7500000.00, 'Modernization of e-government portal and citizen services'),
('ICT Equipment Procurement', '2025', 'PPMP-2025-004', 'APP-2025-004', 12000000.00, 'Procurement of ICT equipment for government offices'),
('Digital Skills Training Program', '2025', 'PPMP-2025-005', 'APP-2025-005', 2800000.00, 'Training program for digital skills enhancement');