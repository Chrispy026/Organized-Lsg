
# Organized-Lsg — Local Student Government Management System

A centralized web-based management system designed for the College of Education Local Student Government (LSG) as a project. It brings scattered documents, requests, and records into one platform, so officers spend less time searching, following up, and doing paperwork by hand. The system supports document archiving, student request tracking, officer task and deadline monitoring, financial and attendance records, and automated report generation. Role-based access keeps sensitive files, such as finance papers, limited to the right committees. It can be used on both desktop and mobile.

---

## 📋 Problem & Purpose

Previously, LSG operations relied on manual record-keeping and scattered communication channels, making files hard to locate, student requests difficult to follow up on, and report preparation repetitive. **Organized-Lsg** centralizes these processes into one accessible system so officers and students can collaborate seamlessly.(lora)

---

## ✨ Key Features

●Authentication & Role-Based Access: Separate student and staff/officer logins, admin account management, and audit logs for accountability.
●Centralized Document Repository: Upload, view, and download official LSG files in one place.
●Student Request Tracking: Online submission with live status updates, eliminating repeated follow-ups.
●Activity, Calendar & Attendance Management: Event scheduling, activity records, and attendance monitoring.
●Officer Task Management: Task assignment and progress tracking to keep deadlines on schedule.
●Financial Tracking & Reporting: Transaction recording and automated report generation.
●Real-Time Notifications: Alerts for request updates, tasks, and announcements.

---

## 🛠️ Tech Stack

* **Backend:** PHP (83.1%)
* **Database:** MySQL / MariaDB (`database.sql`)
* **Frontend:** HTML(HTML5), CSS(CSS3) (`style.css`, `theme.css`, `style_additions_only.css`) — 13.9%
* **Scripting:** JavaScript (`script.js`) — 3.0%(lora)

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
