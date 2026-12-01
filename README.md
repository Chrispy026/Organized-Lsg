
# Organized-Lsg — Local Student Government Management System

A centralized web-based management system designed for the College of Education Local Student Government (LSG) as a project. It brings scattered documents, requests, and records into one platform, so officers spend less time searching, following up, and doing paperwork by hand. The system supports document archiving, student request tracking, officer task and deadline monitoring, financial and attendance records, and automated report generation. Role-based access keeps sensitive files, such as finance papers, limited to the right committees. It can be used on both desktop and mobile.

---

## 📋 Problem & Purpose

Previously, LSG operations relied on manual record-keeping and scattered communication channels, making files hard to locate, student requests difficult to follow up on, and report preparation repetitive. **Organized-Lsg** centralizes these processes into one accessible system so officers and students can collaborate seamlessly.

---

## ✨ Key Features

* **Authentication & Role-Based Access:** Separate login portals for students and staff/officers (`login.php`, `staff_login.php`, `register.php`), plus admin account management (`admin_accounts.php`) and activity audit logs (`admin_log.php`).
* **Centralized Document Repository:** Upload, view, and download official LSG files and records in one place (`documents.php`, `document_upload.php`, `document_view.php`, `document_download.php`).
* **Student Request Tracking:** Digital submission and status monitoring for student requests, eliminating repeated manual follow-ups (`requests.php`, `request_form.php`, `request_status.php`, `request_view.php`).
* **Activity, Calendar & Attendance Management:** Schedule events, log activities, and track student/officer attendance (`calendar.php`, `activity_form.php`, `attendance.php`).
* **Officer Task Management:** Assign and monitor tasks across LSG officers to keep deadlines on track (`tasks.php`).
* **Financial Tracking & Reporting:** Record financial transactions and compile automated system reports (`finance.php`, `reports.php`).
* **Real-Time Notifications:** Stay updated on request statuses, assigned tasks, and announcements (`notifications.php`, `notification_open.php`).

---

## 🛠️ Tech Stack

* **Backend:** PHP (83.1%)
* **Database:** MySQL / MariaDB (`database.sql`)
* **Frontend:** HTML(HTML5), CSS(CSS3) (`style.css`, `theme.css`, `style_additions_only.css`) — 13.9%
* **Scripting:** JavaScript (`script.js`) — 3.0%

---

## 📁 Project Structure

```text
Organized-Lsg/
├── docs/                  # Project documentation
├── includes/              # Shared PHP components (DB connection, headers, helpers)
├── organized/             # Core organized system modules
├── uploads/               # Directory for uploaded documents and attachments
├── database.sql           # MySQL database schema and initial tables
├── index.php              # Main landing page
├── dashboard.php          # User/Officer overview dashboard
├── setup_admin.php        # Initial administrator setup script
└── ...                    # Feature modules (requests, documents, finance, tasks, etc.)
