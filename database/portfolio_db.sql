CREATE DATABASE IF NOT EXISTS alaraz_portfolio_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE alaraz_portfolio_db;

CREATE TABLE IF NOT EXISTS personal_info (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    professional_title VARCHAR(180) NOT NULL,
    about_me TEXT NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    address VARCHAR(255) DEFAULT NULL,
    profile_image VARCHAR(255) DEFAULT NULL,
    course VARCHAR(180) DEFAULT NULL,
    section VARCHAR(80) DEFAULT NULL,
    professional_interests TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS skills (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    skill_name VARCHAR(120) NOT NULL,
    category VARCHAR(100) NOT NULL,
    proficiency TINYINT UNSIGNED NOT NULL,
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_skill_proficiency CHECK (proficiency BETWEEN 1 AND 100)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS projects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_title VARCHAR(180) NOT NULL,
    project_description TEXT NOT NULL,
    project_category VARCHAR(100) NOT NULL,
    technologies VARCHAR(255) DEFAULT NULL,
    project_image VARCHAR(255) DEFAULT NULL,
    project_url VARCHAR(500) DEFAULT NULL,
    project_attachment_path VARCHAR(255) DEFAULT NULL,
    project_attachment_name VARCHAR(255) DEFAULT NULL,
    project_attachment_mime VARCHAR(127) DEFAULT NULL,
    project_attachment_size BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS experience (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    organization VARCHAR(180) NOT NULL,
    description TEXT DEFAULT NULL,
    start_date DATE NOT NULL,
    end_date DATE DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS portfolio_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    storage_key CHAR(32) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(127) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    visibility ENUM('public', 'private') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_portfolio_files_storage_key (storage_key),
    UNIQUE KEY uq_portfolio_files_content_visibility (sha256, visibility)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS portfolio_file_chunks (
    storage_key CHAR(32) NOT NULL,
    chunk_index SMALLINT UNSIGNED NOT NULL,
    chunk_size INT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    PRIMARY KEY (storage_key, chunk_index),
    CONSTRAINT fk_portfolio_file_chunks_storage
        FOREIGN KEY (storage_key)
        REFERENCES portfolio_files(storage_key)
        ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO users (username, password)
SELECT 'admin', '$2y$10$rN/4odRRqJvAyMVB/RI3z.IJQPgWzFSqjHRJmeAKmRaacroBbf8ri'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'admin');

INSERT INTO personal_info (full_name, professional_title, about_me, email, phone, address, course, section, professional_interests)
SELECT 'Earl Crismar B. Alaraz', 'Information Technology Student | Aspiring Web Developer',
       '', '', NULL, NULL, 'Bachelor of Science in Information Technology', 'BSIT-3D', NULL
WHERE NOT EXISTS (SELECT 1 FROM personal_info);
