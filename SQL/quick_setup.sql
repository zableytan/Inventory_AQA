-- Quick Setup for AQA File Management System
-- Run this in phpMyAdmin if you're having issues

-- Create database if it doesn't exist
CREATE DATABASE IF NOT EXISTS aqa_db;
USE aqa_db;

-- Create users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100),
    full_name VARCHAR(100),
    role ENUM('admin', 'user') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Create folders table
CREATE TABLE IF NOT EXISTS folders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folder_name VARCHAR(255) NOT NULL,
    parent_folder_id INT DEFAULT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_folder_id) REFERENCES folders(id) ON DELETE CASCADE
);

-- Create files table
CREATE TABLE IF NOT EXISTS files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    file_name VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size BIGINT NOT NULL,
    file_type VARCHAR(100),
    folder_id INT DEFAULT 0,
    uploaded_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
);

-- Insert admin user (password: admin123)
-- First, delete any existing admin user to avoid conflicts
DELETE FROM users WHERE username = 'admin';

-- Insert the admin user with ID 1
INSERT INTO users (id, username, password, email, full_name, role) VALUES 
(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@aqa.com', 'System Administrator', 'admin');

-- Create some default folders (root folders have parent_folder_id = NULL)
INSERT IGNORE INTO folders (id, folder_name, parent_folder_id, created_by) VALUES 
(1, 'Documents', NULL, 1),
(2, 'Images', NULL, 1),
(3, 'Videos', NULL, 1),
(4, 'Archives', NULL, 1);

-- Create subfolders
INSERT IGNORE INTO folders (folder_name, parent_folder_id, created_by) VALUES 
('Reports', 1, 1),
('Contracts', 1, 1),
('Presentations', 1, 1),
('Photos', 2, 1),
('Logos', 2, 1),
('Screenshots', 2, 1);
