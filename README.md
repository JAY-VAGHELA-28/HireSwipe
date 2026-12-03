# HireSwipe — Efficient Recruitment Processes

HireSwipe is a full-stack swipe-style job matching and recruitment platform built with **PHP 8 (PDO)**, **MySQL / MariaDB**, **Bootstrap 5**, **AJAX**, **Leaflet + OpenStreetMap**, and **Jitsi Meet**. A single account supports both **Employer** and **Job Seeker** profiles with one-click role switching.

## Core Features
- **Authentication & Dual-Role Architecture:** Registration, Phase 1 Test OTP verification, Forgot Password, `password_hash()` security, CSRF tokens, and single-account role switching without logout.
- **Guided Profile Wizards:** 8-step Employer Setup Wizard and 12-step Job Seeker Setup Wizard with Leaflet OpenStreetMap pin coordinates, client/server image compression (max 1 MB), up to 5 certificates with optional PDFs, and 5 MB PDF CV uploads.
- **Tinder-Style Swipe Discovery:** Drag-to-swipe physics and button actions for Jobs (Job Seeker Home) and Candidates (Employer Home) backed by AJAX + MySQL persistence. Rejected items never reappear.
- **Apply & Search Hubs:** Job Seeker Apply Hub (`Invited`, `Applied`, `More Jobs For You` with search and 10-per-page pagination) and Employer Search Hub (`People`, `Job`, `Invited`, `Applied` with candidate filters and duplicate-proof invitations).
- **Two-Sided Matching & Jitsi Interviews:** Mutual interest or accepted invitations automatically create a Match and a unique shared Jitsi Meet interview room accessible to both roles.
- **Notifications & Subscriptions:** In-app notification center with read/unread states, MySQL-persisted toggle switches, 14-day free trial auto-provisioning, and Monthly/Quarterly/Yearly plans.

## Local Installation (XAMPP)
1. Clone or copy this repository into `C:\xampp\htdocs\HireSwipe`.
2. Ensure `extension=gd` and `extension=fileinfo` are enabled in `C:\xampp\php\php.ini`.
3. Start **Apache** and **MySQL** in the XAMPP Control Panel.
4. Open `http://localhost/phpmyadmin`, click **Import**, and import `database/hireswipe.sql`.
5. Verify database credentials in `config/database.php` (defaults: `127.0.0.1`, user `root`, blank password, database `hireswipe`).
6. Open `http://localhost/HireSwipe/` in your browser.

## Sample Login Credentials
Password for all seeded accounts: **`password`**

| Role | Email | Notes |
|---|---|---|
| Employer | `employer@hireswipe.test` | Completed company profile (`Apex Cloud Systems`) with sample jobs |
| Job Seeker | `seeker@hireswipe.test` | Completed seeker profile (`Aarav Patel`) with industries & certificate |
| Dual-Role | `both@hireswipe.test` | Both Employer and Job Seeker profiles active for instant role switching |

## End-to-End Verification Checklist
1. Register a new account, verify using the displayed Phase 1 Test OTP, and select a role.
2. Complete the 8-step Employer Wizard (map pin + logo) and 12-step Job Seeker Wizard (map pin + certificates + age greater than experience validation + compressed photo + PDF CV).
3. Create, edit, and soft-delete a job in `employer/post-job.php`; confirm soft-deleted jobs disappear from all Job Seeker views.
4. Swipe left (Pass) and right (Interested) in both dashboards; refresh to verify rejected records never reappear.
5. Invite a candidate from `employer/search.php` (confirm duplicate invite prevention), then accept the invitation in `jobseeker/apply.php`.
6. Open `employer/interviews.php` and `jobseeker/interviews.php` in two sessions and confirm both show the identical Jitsi Meet room URL.
7. Toggle notification preferences in Profile, mark notifications read, and test **Switch User** without logging out.
8. Open `subscription.php`, verify 14-day trial dates, and activate Monthly, Quarterly, or Yearly plans.