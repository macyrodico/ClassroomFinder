CREATE DATABASE IF NOT EXISTS classroom_finder
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE classroom_finder;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    role ENUM('student_leader', 'faculty', 'admin') NOT NULL,
    id_photo_path VARCHAR(255) DEFAULT NULL,
    dpa_accepted TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_code VARCHAR(30) NOT NULL UNIQUE,
    floor_number INT NOT NULL,
    capacity INT NOT NULL DEFAULT 40,
    status ENUM('Scheduled', 'Reserved', 'Checked-In', 'Vacant') NOT NULL DEFAULT 'Vacant',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    schedule_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    title VARCHAR(150) NOT NULL,
    source_type ENUM('csv_seed', 'reservation') NOT NULL DEFAULT 'csv_seed',
    approval_doc_path VARCHAR(255) DEFAULT NULL,
    requested_by INT DEFAULT NULL,
    status ENUM('Scheduled', 'Reserved', 'Checked-In') NOT NULL DEFAULT 'Scheduled',
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE equipment_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(100) NOT NULL,
    borrower_name VARCHAR(120) NOT NULL,
    room_code VARCHAR(30) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    borrowed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    returned_at TIMESTAMP NULL DEFAULT NULL,
    state ENUM('Checked-Out', 'Returned') NOT NULL DEFAULT 'Checked-Out'
);

INSERT INTO rooms (room_code, floor_number, capacity, status) VALUES
('101', 1, 40, 'Vacant'),
('201', 2, 45, 'Scheduled'),
('301', 3, 45, 'Reserved'),
('401', 4, 40, 'Checked-In');