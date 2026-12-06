CREATE DATABASE IF NOT EXISTS classroom_finder
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE classroom_finder;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS equipment_logs, schedules, rooms, users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student_leader', 'class_officer', 'faculty', 'admin') NOT NULL,
    id_photo_path VARCHAR(255) DEFAULT NULL,
    dpa_accepted TINYINT(1) NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Room status is NOT stored. It is calculated from `schedules` on every request.
CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_code VARCHAR(30) NOT NULL UNIQUE,
    floor_number INT NOT NULL,
    capacity INT NOT NULL DEFAULT 40
);

CREATE TABLE schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    schedule_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    title VARCHAR(150) NOT NULL,
    source_type ENUM('csv_seed', 'reservation') NOT NULL DEFAULT 'csv_seed',
    purpose ENUM('org_meeting', 'class_use') DEFAULT NULL,
    approval_doc_path VARCHAR(255) DEFAULT NULL,
    requested_by INT DEFAULT NULL,
    status ENUM('Scheduled', 'Reserved', 'Checked-In') NOT NULL DEFAULT 'Scheduled',
    INDEX idx_room_date (room_id, schedule_date),
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE equipment_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(100) NOT NULL,
    borrower_name VARCHAR(120) NOT NULL,
    user_id INT DEFAULT NULL,
    room_code VARCHAR(30) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    borrowed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    returned_at TIMESTAMP NULL DEFAULT NULL,
    state ENUM('Checked-Out', 'Returned') NOT NULL DEFAULT 'Checked-Out',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO rooms (room_code, floor_number, capacity) VALUES
('101', 1, 40),
('201', 2, 45),
('301', 3, 45),
('401', 4, 40);

-- Default admin: admin@pup.edu.ph / Admin@12345  (CHANGE THIS PASSWORD after first login)
INSERT INTO users (full_name, email, password_hash, role, dpa_accepted, is_active) VALUES
('System Admin', 'admin@pup.edu.ph', '$2y$10$6VnNQg2dO73EG8JoundkreP2uW0hBKlqdZgYtWnPqEFpYyfPC09re', 'admin', 1, 1);
