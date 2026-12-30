-- =========================================================
-- FixMyCity - Smart City Complaint System
-- Database Schema (MySQL 8)
-- =========================================================

DROP DATABASE IF EXISTS fixmycity;
CREATE DATABASE fixmycity CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fixmycity;

-- ---------------------------------------------------------
-- Departments (e.g. Roads, Water Supply, Electricity, Sanitation)
-- ---------------------------------------------------------
CREATE TABLE departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------
-- Complaint categories, each mapped to a department
-- ---------------------------------------------------------
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    department_id INT NOT NULL,
    icon VARCHAR(50) DEFAULT 'bi-exclamation-circle',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------
-- Users - citizens, officers, admin (single table, role column)
-- ---------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) DEFAULT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('citizen','officer','admin') NOT NULL DEFAULT 'citizen',
    department_id INT DEFAULT NULL,              -- used when role = officer
    is_verified TINYINT(1) NOT NULL DEFAULT 0,    -- email OTP verified
    otp_code VARCHAR(6) DEFAULT NULL,
    otp_expiry DATETIME DEFAULT NULL,
    status ENUM('active','blocked') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- ---------------------------------------------------------
-- Complaints
-- ---------------------------------------------------------
CREATE TABLE complaints (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(20) NOT NULL UNIQUE,        -- e.g. FMC-2026-00001
    citizen_id INT NOT NULL,
    category_id INT NOT NULL,
    department_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    address VARCHAR(255) DEFAULT NULL,
    status ENUM('pending','assigned','in_progress','resolved','rejected') NOT NULL DEFAULT 'pending',
    assigned_officer_id INT DEFAULT NULL,
    priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',

    -- AI verification (on citizen-submitted image)
    ai_label VARCHAR(100) DEFAULT NULL,           -- optional detection label
    ai_confidence DECIMAL(5,2) DEFAULT NULL,       -- 0-100 confidence complaint image matches category
    ai_severity ENUM('low','medium','high','critical') DEFAULT NULL,
    ai_is_suspicious TINYINT(1) DEFAULT 0,         -- flagged as mismatched / fake
    ai_raw_response JSON DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (citizen_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id),
    FOREIGN KEY (department_id) REFERENCES departments(id),
    FOREIGN KEY (assigned_officer_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ---------------------------------------------------------
-- Status change log / audit trail (drives "Track Complaint" timeline)
-- ---------------------------------------------------------
CREATE TABLE complaint_status_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT NOT NULL,
    status ENUM('pending','assigned','in_progress','resolved','rejected') NOT NULL,
    remarks VARCHAR(500) DEFAULT NULL,
    updated_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ---------------------------------------------------------
-- Officer resolution submissions (with AI-verified after photo)
-- ---------------------------------------------------------
CREATE TABLE resolutions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT NOT NULL,
    officer_id INT NOT NULL,
    resolution_image VARCHAR(255) NOT NULL,
    remarks TEXT DEFAULT NULL,

    -- AI verification (on officer resolution image, compared against complaint)
    ai_match_score DECIMAL(5,2) DEFAULT NULL,   -- similarity/confidence that issue is resolved
    ai_verified TINYINT(1) DEFAULT 0,           -- 1 = AI agrees issue looks resolved
    ai_raw_response JSON DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    FOREIGN KEY (officer_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------
-- Citizen feedback after resolution
-- ---------------------------------------------------------
CREATE TABLE feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT NOT NULL,
    citizen_id INT NOT NULL,
    rating TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comments VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    FOREIGN KEY (citizen_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_feedback_per_complaint (complaint_id)
);

-- ---------------------------------------------------------
-- Notifications (in-app + mirrors what was emailed)
-- ---------------------------------------------------------
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    complaint_id INT DEFAULT NULL,
    message VARCHAR(255) NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE
);

-- =========================================================
-- SEED DATA
-- =========================================================

INSERT INTO departments (name, description) VALUES
('Roads & Infrastructure', 'Potholes, broken roads, footpaths, bridges'),
('Water Supply', 'Leakage, contamination, no supply'),
('Electricity', 'Streetlights, exposed wiring, power outages'),
('Sanitation & Waste', 'Garbage collection, overflowing bins, drainage'),
('Public Safety', 'Illegal construction, encroachment, safety hazards');

INSERT INTO categories (name, department_id, icon) VALUES
('Pothole', 1, 'bi-cone-striped'),
('Broken Footpath', 1, 'bi-signpost-split'),
('Water Leakage', 2, 'bi-droplet-half'),
('No Water Supply', 2, 'bi-droplet'),
('Streetlight Not Working', 3, 'bi-lightbulb'),
('Exposed Wiring', 3, 'bi-lightning'),
('Garbage Overflow', 4, 'bi-trash'),
('Blocked Drainage', 4, 'bi-water'),
('Illegal Encroachment', 5, 'bi-exclamation-triangle');

-- Default admin login: admin@fixmycity.local / Admin@123
-- Password hash generated with PHP password_hash() (bcrypt)
INSERT INTO users (name, email, password, role, is_verified) VALUES
('System Admin', 'admin@fixmycity.local', '$2y$10$nsi5hGx8tHBCf8/XHA8an.bbthpegdqjf65DLHKB5Qo.Cx4XGeMfe', 'admin', 1);

-- Sample department officers (password: Officer@123)
INSERT INTO users (name, email, password, role, department_id, is_verified) VALUES
('Ramesh Patel', 'ramesh.roads@fixmycity.local', '$2y$10$N1gfijIk3IUrNveti46lFurV/OMz14V6GcvF3r2OwGuGLQRE/ZeaG', 'officer', 1, 1),
('Sunita Shah', 'sunita.water@fixmycity.local', '$2y$10$N1gfijIk3IUrNveti46lFurV/OMz14V6GcvF3r2OwGuGLQRE/ZeaG', 'officer', 2, 1),
('Kiran Joshi', 'kiran.electricity@fixmycity.local', '$2y$10$N1gfijIk3IUrNveti46lFurV/OMz14V6GcvF3r2OwGuGLQRE/ZeaG', 'officer', 3, 1),
('Meena Desai', 'meena.sanitation@fixmycity.local', '$2y$10$N1gfijIk3IUrNveti46lFurV/OMz14V6GcvF3r2OwGuGLQRE/ZeaG', 'officer', 4, 1);

-- Indexes for performance
CREATE INDEX idx_complaints_status ON complaints(status);
CREATE INDEX idx_complaints_citizen ON complaints(citizen_id);
CREATE INDEX idx_complaints_officer ON complaints(assigned_officer_id);
CREATE INDEX idx_complaints_department ON complaints(department_id);
