-- =====================================================================
-- database.sql  –  run this ONCE in phpMyAdmin (Import tab) to build the database.
--
-- A database is like an Excel file; each TABLE is a sheet; each ROW is one record.
-- This script creates 3 tables:
--   committees    -> the list of LSG committees (Secretariat, Fiscal, ...)
--   users         -> one row per account (FR-001, FR-002)
--   activity_log  -> who did what and when (FR-027)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS organized_lsg
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE organized_lsg;

-- ---------- committees ----------
-- AD-002 in your SRS says the real committee list is still unconfirmed.
-- Add or rename rows here (or in phpMyAdmin) once the client confirms.
CREATE TABLE IF NOT EXISTS committees (
    id   INT AUTO_INCREMENT PRIMARY KEY,          -- unique number, MySQL fills it in
    name VARCHAR(100) NOT NULL UNIQUE             -- UNIQUE = no two committees with same name
) ENGINE=InnoDB;

-- ---------- users ----------
CREATE TABLE IF NOT EXISTS users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,   -- UNIQUE = one account per email
    password_hash VARCHAR(255) NOT NULL,          -- NEVER the real password (NFR-002)
    committee_id  INT NULL,                       -- which committee (NULL = none yet / admin)
    role          ENUM('admin','officer') NULL,   -- NULL until an admin approves the account
    status        ENUM('pending','active','rejected','deactivated') NOT NULL DEFAULT 'pending',
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (committee_id) REFERENCES committees(id)
) ENGINE=InnoDB;

-- ---------- activity_log ----------
CREATE TABLE IF NOT EXISTS activity_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NULL,                          -- NULL when nobody is logged in (failed login)
    action     VARCHAR(50)  NOT NULL,             -- e.g. LOGIN, LOGIN_FAILED, APPROVE
    detail     VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- starter data ----------
INSERT IGNORE INTO committees (name) VALUES ('Secretariat'), ('Fiscal');
