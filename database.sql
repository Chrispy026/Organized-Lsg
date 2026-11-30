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
INSERT IGNORE INTO committees (name) VALUES ('Secretariat'), ('Fiscal'), ('PRO');

-- =====================================================================
-- DOCUMENT MODULE (FR-003 to FR-009)
-- This whole file is safe to import again: "IF NOT EXISTS" means existing data is kept.
-- =====================================================================

-- One row per uploaded file. The file itself lives in the uploads/ folder;
-- the database only stores its details (title, owner committee, status ...).
CREATE TABLE IF NOT EXISTS documents (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    title             VARCHAR(150) NOT NULL,
    category          VARCHAR(50)  NOT NULL,                       -- FR-005
    committee_id      INT NOT NULL,                                -- FR-005: owning committee (FR-003 rule)
    status            ENUM('Draft','For Review','Approved','Archived') NOT NULL DEFAULT 'Draft',  -- FR-008
    original_name     VARCHAR(255) NOT NULL,                       -- name the user uploaded, shown on download
    stored_name       VARCHAR(64)  NOT NULL UNIQUE,                -- random name on disk (no extension)
    file_size         INT NOT NULL,
    uploaded_by       INT NOT NULL,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status_changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_doc_committee_status (committee_id, status),         -- makes searching fast (NFR-004)
    INDEX idx_doc_title (title),
    FOREIGN KEY (committee_id) REFERENCES committees(id),
    FOREIGN KEY (uploaded_by)  REFERENCES users(id)
) ENGINE=InnoDB;

-- Every status change is kept as a new row (FR-008: "record the date of each change").
CREATE TABLE IF NOT EXISTS document_status_history (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    document_id INT NOT NULL,
    old_status  VARCHAR(20) NULL,                                  -- NULL for the first entry (upload)
    new_status  VARCHAR(20) NOT NULL,
    changed_by  INT NOT NULL,
    changed_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (document_id) REFERENCES documents(id),
    FOREIGN KEY (changed_by)  REFERENCES users(id)
) ENGINE=InnoDB;

-- =====================================================================
-- STUDENT REQUEST MODULE (FR-011 to FR-016, NFR-011)
-- Safe to import again: existing data is kept.
-- =====================================================================

-- One row per student request. Students have NO account (AD-001), so there is no student id here.
CREATE TABLE IF NOT EXISTS requests (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    reference_no      VARCHAR(20)  NOT NULL UNIQUE,        -- FR-013: duplicates are impossible
    student_name      VARCHAR(100) NOT NULL,               -- personal data: assigned officer/admin only (NFR-011)
    program           VARCHAR(100) NOT NULL,
    year_level        VARCHAR(20)  NOT NULL,
    category          VARCHAR(60)  NOT NULL,               -- FR-012: from a defined list
    details           TEXT NOT NULL,
    status            ENUM('Submitted','In Review','Approved','Declined','Completed') NOT NULL DEFAULT 'Submitted',
    assigned_to       INT NULL,                            -- the officer handling it (NULL = unassigned)
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status_changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_req_status (status),
    INDEX idx_req_assigned (assigned_to),
    FOREIGN KEY (assigned_to) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-015: every status change is a new row. The app has no code that edits or deletes these rows
-- ("history entries cannot be altered by officers").
CREATE TABLE IF NOT EXISTS request_history (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    request_id  INT NOT NULL,
    old_status  VARCHAR(20) NULL,                          -- NULL for the first entry (submission)
    new_status  VARCHAR(20) NOT NULL,
    changed_by  INT NULL,                                  -- NULL = the student's own submission
    changed_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES requests(id),
    FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-016: a notification is a saved message. recipient_user_id NULL = it is for the STUDENT
-- (shown on the status-check page); otherwise it is for that officer (Notifications page).
-- The delivery channel (email/SMS) is still undecided (AD-005).
CREATE TABLE IF NOT EXISTS notifications (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    request_id        INT NOT NULL,
    recipient_user_id INT NULL,
    message           VARCHAR(255) NOT NULL,
    is_read           TINYINT(1) NOT NULL DEFAULT 0,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user (recipient_user_id, is_read),
    FOREIGN KEY (request_id)        REFERENCES requests(id),
    FOREIGN KEY (recipient_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- =====================================================================
-- NOV 25 UPDATE
-- (a) President / Vice President role ("executive", view-only)
-- (b) Calendar, tasks, attendance, finance
-- Safe to import again. NOTE: "ADD COLUMN IF NOT EXISTS" works on MariaDB (the one in XAMPP).
-- =====================================================================
ALTER TABLE users MODIFY role ENUM('admin','officer','executive') NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS position VARCHAR(40) NULL;       -- 'President' or 'Vice President'

-- FR-017, FR-018: activities (shown on the calendar) with their planning record
CREATE TABLE IF NOT EXISTS activities (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(150) NOT NULL,
    objectives    TEXT NOT NULL,
    activity_date DATE NOT NULL,
    start_time    TIME NULL,
    venue         VARCHAR(150) NOT NULL DEFAULT '',
    committee_id  INT NOT NULL,                              -- committee in charge
    budget        DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_by    INT NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_act_date (activity_date),
    FOREIGN KEY (committee_id) REFERENCES committees(id),
    FOREIGN KEY (created_by)   REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-019, FR-020: tasks assigned to officers
CREATE TABLE IF NOT EXISTS tasks (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    title             VARCHAR(150) NOT NULL,
    description       TEXT NOT NULL,
    due_date          DATE NOT NULL,
    assigned_to       INT NOT NULL,
    assigned_by       INT NOT NULL,
    status            ENUM('Not Started','In Progress','Done') NOT NULL DEFAULT 'Not Started',
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status_changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_task_assignee (assigned_to, status),
    INDEX idx_task_due (due_date),
    FOREIGN KEY (assigned_to) REFERENCES users(id),
    FOREIGN KEY (assigned_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-023: attendance per activity or meeting
CREATE TABLE IF NOT EXISTS attendance_records (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    activity_id   INT NULL,                                  -- an activity from the calendar ...
    meeting_title VARCHAR(150) NOT NULL DEFAULT '',          -- ... or a meeting typed by hand
    record_date   DATE NOT NULL,
    committee_id  INT NULL,
    recorded_by   INT NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (activity_id)  REFERENCES activities(id),
    FOREIGN KEY (committee_id) REFERENCES committees(id),
    FOREIGN KEY (recorded_by)  REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_entries (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    record_id INT NOT NULL,
    user_id   INT NOT NULL,
    FOREIGN KEY (record_id) REFERENCES attendance_records(id),
    FOREIGN KEY (user_id)   REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-024: income and expenses (records only, BR-004). Visible to the Fiscal committee (and executives, view-only).
CREATE TABLE IF NOT EXISTS financial_records (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    entry_type   ENUM('Income','Expense') NOT NULL,
    amount       DECIMAL(12,2) NOT NULL,
    entry_date   DATE NOT NULL,
    description  VARCHAR(200) NOT NULL DEFAULT '',
    committee_id INT NOT NULL,
    recorded_by  INT NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_fin_date (entry_date),
    FOREIGN KEY (committee_id) REFERENCES committees(id),
    FOREIGN KEY (recorded_by)  REFERENCES users(id)
) ENGINE=InnoDB;


-- =====================================================================
-- Nov 29 update (client review): request priority + PRO committee
-- Safe to import again.
-- =====================================================================
ALTER TABLE requests ADD COLUMN IF NOT EXISTS priority ENUM('Low','Normal','High','Urgent') NOT NULL DEFAULT 'Normal';
INSERT IGNORE INTO committees (name) VALUES ('PRO');
