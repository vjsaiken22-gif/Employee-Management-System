CREATE DATABASE IF NOT EXISTS employee_attendance
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE employee_attendance;

CREATE TABLE IF NOT EXISTS users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('EMPLOYEE','HR') NOT NULL,
  account_status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS employees (
  employee_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  department VARCHAR(100) NULL,
  position VARCHAR(100) NULL,
  employment_status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_employee_user FOREIGN KEY (user_id)
    REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS workplaces (
  workplace_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  allowed_radius DECIMAL(10,2) NOT NULL DEFAULT 100.00,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS qr_codes (
  qr_id INT AUTO_INCREMENT PRIMARY KEY,
  workplace_id INT NOT NULL,
  token_hash VARCHAR(255) NOT NULL UNIQUE,
  generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  CONSTRAINT fk_qr_workplace FOREIGN KEY (workplace_id)
    REFERENCES workplaces(workplace_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_records (
  record_id INT AUTO_INCREMENT PRIMARY KEY,
  employee_id INT NOT NULL,
  workplace_id INT NULL,
  attendance_date DATE NOT NULL,
  time_in DATETIME NULL,
  time_out DATETIME NULL,
  status ENUM('PRESENT','LATE','ABSENT','INCOMPLETE') NOT NULL DEFAULT 'PRESENT',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_attendance_employee FOREIGN KEY (employee_id)
    REFERENCES employees(employee_id),
  CONSTRAINT fk_attendance_workplace FOREIGN KEY (workplace_id)
    REFERENCES workplaces(workplace_id) ON DELETE SET NULL,
  UNIQUE KEY uq_employee_attendance_date (employee_id, attendance_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS correction_requests (
  request_id INT AUTO_INCREMENT PRIMARY KEY,
  employee_id INT NOT NULL,
  record_id INT NULL,
  request_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  reason TEXT NOT NULL,
  requested_time_in DATETIME NULL,
  requested_time_out DATETIME NULL,
  request_status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  review_notes TEXT NULL,
  CONSTRAINT fk_correction_employee FOREIGN KEY (employee_id)
    REFERENCES employees(employee_id),
  CONSTRAINT fk_correction_record FOREIGN KEY (record_id)
    REFERENCES attendance_records(record_id) ON DELETE SET NULL,
  CONSTRAINT fk_correction_reviewer FOREIGN KEY (reviewed_by)
    REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS location_verifications (
  verification_id INT AUTO_INCREMENT PRIMARY KEY,
  record_id INT NOT NULL,
  workplace_id INT NOT NULL,
  qr_id INT NULL,
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  verification_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  verification_status ENUM('VERIFIED','REJECTED') NOT NULL DEFAULT 'REJECTED',
  verification_method ENUM('QR','GEOFENCE','BOTH') NOT NULL DEFAULT 'GEOFENCE',
  CONSTRAINT fk_verification_record FOREIGN KEY (record_id)
    REFERENCES attendance_records(record_id),
  CONSTRAINT fk_verification_workplace FOREIGN KEY (workplace_id)
    REFERENCES workplaces(workplace_id),
  CONSTRAINT fk_verification_qr FOREIGN KEY (qr_id)
    REFERENCES qr_codes(qr_id) ON DELETE SET NULL
) ENGINE=InnoDB;
