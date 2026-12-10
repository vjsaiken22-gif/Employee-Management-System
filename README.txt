# Employee Attendance Management System

**Technology:** PHP, MySQL, HTML, CSS, JavaScript\
**Local development:** XAMPP and phpMyAdmin\
**Production hosting:** Railway

## Table of Contents

1.  Project Overview
2.  Requirements
3.  Local Installation and Startup
4.  Database Setup
5.  Configuration
6.  First-Time HR Account Setup
7.  Login and Account Roles
8.  Employee User Guide
9.  HR/Admin User Guide
10. Security Features
11. Do's and Don'ts
12. Backup and Recovery
13. Railway Deployment Notes
14. Troubleshooting
15. Project Structure
16. Security Reminders

------------------------------------------------------------------------

## 1. Project Overview

The Employee Attendance Management System is a PHP and MySQL web
application for recording and managing employee attendance. It provides
separate access for employees and HR/Admin users.

Its main functions include: - User authentication and role-based
access. - Employee account and profile management. - Time-in and
time-out records. - Attendance history. - Attendance correction
requests. - HR review, approval, and rejection of correction requests. -
HR dashboard summaries. - Audit logging of selected system activities. -
Security alerts for selected suspicious login activity. - Password
hashing and verification. - PDO prepared statements. - CSRF protection
for applicable state-changing requests. - Session security and
login-attempt lockout. - Encryption of submitted GPS coordinates in
relevant attendance-verification records.

**Feature note:** The presence of QR or location-related database tables
does not, by itself, prove that every QR-scanning or geofence workflow
is enabled. Confirm the current deployed version before demonstrating or
relying on those workflows.

## 2. Requirements

### Local development

-   Windows 10 or Windows 11.
-   XAMPP with Apache, PHP, and MySQL/MariaDB.
-   A modern browser.
-   phpMyAdmin (included with XAMPP).
-   An IDE or code editor for development.

### Hosted version

-   Internet access.
-   The deployed application URL.
-   An account created by HR/Admin.

For local development, use the MySQL service managed by XAMPP. Avoid
running multiple MySQL servers on the same port unless their
configurations are intentionally separated.

## 3. Local Installation and Startup

### Step 1: Place the project

1.  Back up the existing project folder.
2.  Place or extract the project inside `C:\xampp\htdocs\`.
3.  The folder may be named `EmployeeAttendanceSystem_PHP_Test`, for
    example.
4.  Confirm that the project files and folders are present.

### Step 2: Start XAMPP

1.  Open the XAMPP Control Panel.
2.  Start **Apache**.
3.  Start **MySQL**.
4.  Confirm that both services are running.

### Step 3: Open phpMyAdmin

Open `http://localhost/phpmyadmin`.

### Step 4: Configure the local database

Open `backend/config.php` and confirm that its local fallback settings
match your XAMPP installation. A typical setup uses: - Host:
`localhost` - Port: `3306` - Username: `root` - Password: empty, if the
local root account has no password - Database: `employee_attendance`

### Step 5: Open the application

For a folder named `EmployeeAttendanceSystem_PHP_Test`, open:

`http://localhost/EmployeeAttendanceSystem_PHP_Test/`

If the folder has a different name, use that name in the URL.

## 4. Database Setup

The application requires its MySQL database before it can operate.

### Fresh installation

1.  Open phpMyAdmin.
2.  Use the SQL tab to run the project's `database/schema.sql`.
3.  Confirm that the expected tables were created.
4.  Confirm that `backend/config.php` points to the correct database.

**Caution:** Review SQL files before running them against a database
containing data. Do not assume every schema or migration file is safe to
run repeatedly. Some scripts may alter existing tables or records.

### Restoring an existing backup

1.  Create a separate, empty test database if you are testing recovery.
2.  Select that database in phpMyAdmin or MySQL Workbench.
3.  Import the `.sql` backup.
4.  Confirm that the import completed.
5.  Check that the expected tables and records are present.
6.  Test the application against the restored database.
7.  Confirm that test changes affect only the restored database.

Never test a restore by importing over the only copy of the live
database.

### Database contents

The schema includes tables for users, employees, workplaces, attendance,
correction requests, audit logs, security alerts, and
QR/location-verification-related records. Exact table names and columns
should be checked against the current schema and migration files.

## 5. Configuration

### Local configuration

Local XAMPP settings are read from `backend/config.php`. Keep local
settings appropriate for your computer. Do not commit passwords,
encryption keys, or other secrets to a public Git repository.

### Railway configuration

The deployed application uses Railway environment variables for its
database connection, including: - `MYSQLHOST` - `MYSQLPORT` -
`MYSQLDATABASE` - `MYSQLUSER` - `MYSQLPASSWORD`

The application also uses `APP_ENCRYPTION_KEY`, a Base64-encoded 32-byte
key for AES-256-GCM encryption functions.

Set these values in the appropriate Railway service environment. Never
put production secrets directly in PHP source files, Git commits,
screenshots, chat messages, or public documentation.

### Local and production are separate

-   Local XAMPP data and Railway production data are separate.
-   Changing the local database does not update Railway.
-   Changing Railway data does not update the local database.
-   Confirm the active environment before editing records.

## 6. First-Time HR Account Setup

For a fresh installation, use the first-time setup process if
`setup_admin.php` is present.

1.  Start Apache and MySQL.
2.  Confirm the database connection.
3.  Open `http://localhost/PROJECT_FOLDER/setup_admin.php` (replace
    `PROJECT_FOLDER` with the actual folder name).
4.  Create the initial HR account.
5.  Confirm that the account can log in.
6.  **Delete `setup_admin.php` from the web-accessible project folder
    immediately after creating the account.**

Do not leave the setup page accessible after installation. Do not use it
as a regular account-creation tool. Existing installations should use
their existing HR account.

## 7. Login and Account Roles

1.  Open the application URL.
2.  Enter the email and password assigned to your account.
3.  Log in.
4.  The application should direct you to the dashboard appropriate to
    your role.

### Employee

Employees use employee-facing functions and work with their own
attendance information and correction requests. They must not access
HR-only management functions.

### HR/Admin

HR/Admin users manage employee accounts, review attendance and
correction requests, and access administrative monitoring functions such
as audit logs and security alerts where available.

A user's role is assigned by the system. Do not try to change it by
editing browser data, URLs, or page scripts. Protected functions must be
authorized by the backend.

## 8. Employee User Guide

### 8.1 Log in

1.  Open the application.
2.  Enter your assigned email and password.
3.  Log in and confirm that the employee dashboard appears.

**Do:** Use your own account, keep your password private, and log out on
shared computers.\
**Don't:** Use another employee's credentials, share your password, or
attempt to access HR-only pages.

### 8.2 Time-in

1.  Open the attendance function.
2.  Follow the on-screen instructions for recording time-in.
3.  Wait for confirmation.
4.  Check the attendance information to confirm that the record was
    saved.

**Do:** Record your own time-in when you actually begin work, following
company policy.\
**Don't:** Record attendance for another employee, manipulate the time,
or repeatedly submit the action without checking whether the first
request succeeded.

### 8.3 Time-out

1.  Open the attendance function.
2.  Follow the on-screen instructions for recording time-out.
3.  Wait for confirmation.
4.  Review the attendance record if history or status is displayed.

**Do:** Record your own time-out when you finish work, following company
policy.\
**Don't:** Record time-out for another person or repeatedly submit the
action without checking its result.

### 8.4 View attendance history

Open the attendance history or records section and review the displayed
dates and attendance information. If a record is missing or incorrect,
contact HR or submit a correction request. Do not edit the database
yourself.

### 8.5 Submit a correction request

1.  Open the correction request section.
2.  Select or identify the attendance record, if requested.
3.  Enter the information requested by the form.
4.  Provide a clear and truthful explanation.
5.  Submit the request.
6.  Check its status later.

Submitting a request does **not** mean the attendance record has already
been changed. HR must review it.

**Do:** Provide accurate details, explain the issue clearly, and wait
for HR's decision.\
**Don't:** Submit false information, create duplicate requests
unnecessarily, or assume a pending request has been approved.

### 8.6 Log out

Use the application's logout function, especially on a shared computer.
Do not leave an authenticated session open.

## 9. HR/Admin User Guide

### 9.1 Open the HR dashboard

Log in using an HR/Admin account and confirm that the administrative
dashboard and navigation are available. Knowing an HR page URL does not
grant permission to use it; the backend checks the user's role.

### 9.2 Employee management

HR/Admin can create employee accounts, update employee information, and
deactivate accounts where authorized.

**Create an employee:** 1. Open Employee Management. 2. Select the
create/add employee function. 3. Enter the required information
accurately. 4. Set the account credentials according to company policy.
5. Save and confirm that the employee appears in the list.

**Update an employee:** 1. Locate and verify the correct employee. 2.
Make only authorized changes. 3. Save the changes. 4. Confirm that the
information is correct.

**Deactivate an employee:** 1. Verify the employee's identity. 2.
Confirm that deactivation is authorized. 3. Change the account status
through the application. 4. Verify the updated status.

Deactivation prevents an account from being used as an active account;
it should not be treated as a reason to erase historical attendance
data.

**Do:** Verify employee details, use the correct account, and follow the
business's approval process.\
**Don't:** Create duplicate accounts without checking, deactivate the
wrong employee, share passwords, or delete attendance/audit history to
hide an error.

### 9.3 Attendance monitoring

Use the dashboard and attendance functions to review employee
attendance, identify missing or unusual records, and follow up on
reported problems. Follow company policy when handling exceptions. Do
not change records without authorization and supporting information.

### 9.4 Review correction requests

1.  Open the correction request management page.
2.  Review the employee's explanation and relevant attendance
    information.
3.  Decide based on the available information and company policy.
4.  Approve or reject the request.
5.  Confirm that the request status changed.
6.  Check the audit history where appropriate.

**Do:** Review each request, make consistent decisions, and keep the
process documented.\
**Don't:** Approve without review, reject for personal reasons, or use
another HR account to conceal who performed an action.

### 9.5 Audit logs

The Audit Logs page records selected system activities, such as
authentication events and administrative actions.

Use audit logs to review recorded actions, identify when events
occurred, and investigate unusual activity.

**Don't:** Alter or delete audit records to conceal activity. Remember
that filters and display limits may affect which records are currently
visible.

### 9.6 Security alerts

The Security Alerts page displays selected suspicious activity detected
by the application. Examples include repeated failed login attempts,
account lockout activity, and repeated access attempts against a locked
account.

Alert statuses: - **OPEN** --- not yet reviewed. - **ACKNOWLEDGED** ---
reviewed or acknowledged by HR/Admin. - **RESOLVED** --- handled or
closed according to the organization's process.

Recommended process: 1. Open Security Alerts. 2. Review the alert type,
severity, description, time, and available details. 3. Decide whether
follow-up is needed. 4. Acknowledge the alert after reviewing it. 5.
Mark it resolved only after it has been handled. 6. Check the audit log
for the related administrative action when appropriate.

**Do:** Review high-severity alerts promptly, investigate repeated
activity, and keep details confidential.\
**Don't:** Resolve an alert without reviewing it, ignore repeated
suspicious activity, or assume every alert proves malicious intent.

### 9.7 Log out

Use the application's logout function when finished, especially on a
shared HR workstation.

## 10. Security Features

### Password hashing

The application uses PHP's `password_hash()` to create password hashes
and `password_verify()` to verify submitted passwords. Passwords should
not be stored as readable plain text.

### Role-based access control

The backend checks roles before allowing access to protected pages and
endpoints. Hiding a navigation link is not sufficient security by
itself.

### PDO prepared statements

Variable values are passed separately from SQL statements. For example:

``` php
$stmt = $pdo->prepare(
    "SELECT * FROM users WHERE email = ?"
);
$stmt->execute([$email]);
```

This helps prevent user input from changing the structure of the SQL
command. Do not concatenate untrusted input into SQL statements.

### CSRF protection

The application uses CSRF tokens for applicable state-changing requests.
Do not remove CSRF checks to work around a request error; investigate
the token and request flow.

### Session security

The application includes session protections such as session ID
regeneration after successful authentication and secure cookie settings
where supported by the environment. Log out after using shared devices.

### Login attempt limits and lockout

The current implementation is configured for: - Five failed login
attempts before lockout. - A 15-minute lockout period.

Follow the authorized account recovery process. Do not attempt to bypass
the lockout.

### Audit logs and security alerts

Selected authentication and administrative actions are recorded.
Selected suspicious login patterns generate security alerts for HR/Admin
review.

### GPS coordinate encryption

The application uses AES-256-GCM encryption functions for submitted GPS
latitude and longitude values in relevant attendance-verification
records. The key is supplied through `APP_ENCRYPTION_KEY`.

Keep a secure copy of the encryption key. A database backup alone may
not be sufficient to recover encrypted values if the corresponding key
is lost.

## 11. Do's and Don'ts

### All users

  -----------------------------------------------------------------------
  Do                                  Don't
  ----------------------------------- -----------------------------------
  Use your own assigned account.      Share accounts or passwords.

  Log out on shared computers.        Leave an authenticated session
                                      unattended.

  Report incorrect records to HR.     Modify database records yourself.

  Use the system for legitimate work. Attempt to bypass access controls.

  Keep employee information private.  Share personal data publicly.
  -----------------------------------------------------------------------

### Employees

  -----------------------------------------------------------------------
  Do                                  Don't
  ----------------------------------- -----------------------------------
  Record your own time-in and         Record attendance for another
  time-out.                           person.

  Check your attendance history.      Assume a correction request is
                                      approved.

  Give truthful correction details.   Submit false or misleading
                                      corrections.

  Contact HR about attendance issues. Edit attendance through phpMyAdmin.

  Keep credentials private.           Use another employee's account.
  -----------------------------------------------------------------------

### HR/Admin

  -----------------------------------------------------------------------
  Do                                  Don't
  ----------------------------------- -----------------------------------
  Verify employee details before      Create inaccurate or duplicate
  saving.                             accounts.

  Review correction requests before   Approve or reject without review.
  deciding.                           

  Investigate security alerts.        Ignore repeated suspicious
                                      activity.

  Use audit logs for accountability.  Alter logs to conceal activity.

  Deactivate accounts only when       Deactivate the wrong employee.
  authorized.                         

  Back up the database regularly.     Test a restore over the only
                                      production copy.
  -----------------------------------------------------------------------

### Developers and maintainers

  -----------------------------------------------------------------------
  Do                                  Don't
  ----------------------------------- -----------------------------------
  Back up files and data before       Edit production without a rollback
  changes.                            plan.

  Test migrations on a separate       Run unfamiliar SQL on production.
  database.                           

  Keep secrets in environment         Commit passwords or encryption
  variables.                          keys.

  Use prepared statements.            Concatenate untrusted input into
                                      SQL.

  Remove temporary diagnostic         Leave test scripts publicly
  scripts.                            accessible.

  Test locally before deploying.      Assume local changes update Railway
                                      automatically.
  -----------------------------------------------------------------------

## 12. Database Backup and Recovery

A backup is useful only if it can be restored. Keep regular backups and
test them periodically.

### Local backup

Use phpMyAdmin's Export function or `mysqldump` to export the
`employee_attendance` database. Save the `.sql` file in a secure folder
outside the web project directory.

### Restore test

1.  Create a separate test database, such as
    `employee_attendance_restore_test`.
2.  Import the backup into that database.
3.  Confirm that expected tables exist.
4.  Compare important record counts.
5.  Point a local test copy of the application to the restored database.
6.  Test basic application functions.
7.  Confirm that test changes affect only the restored database.
8.  Restore the normal local configuration after testing.

Do not accidentally leave the application pointed at the restore-test
database.

### Production backup

Production backups must be handled separately from local XAMPP backups.
Use the backup/export method supported by the current Railway database
setup. Verify that the export completed, the file exists and is
non-empty, expected tables and data are present, and a separate restore
test succeeds.

Keep `APP_ENCRYPTION_KEY` secure and separate from the SQL backup. Do
not publish or share it.

## 13. Railway Deployment Notes

The hosted application uses a Railway application service and Railway
MySQL service. The PHP application must use the Railway environment
variables for its database connection and encryption key.

### Railway MySQL Workbench tunnel

When using Railway CLI to connect MySQL Workbench to the production
database: 1. Open PowerShell in the project directory. 2. Start the
Railway MySQL tunnel using the configured Railway CLI command. 3. Read
the host and port printed by the CLI. 4. Enter the current host and port
in MySQL Workbench. 5. Keep the terminal window running while Workbench
is connected. 6. If the tunnel closes, start a new one and update
Workbench with the newly displayed port.

The local tunnel port may change whenever a new tunnel is opened. Do not
rely on an old port. The tunnel is for database administration; ordinary
users do not need it to access the website.

### Production safety

-   Confirm the active database before making changes.
-   Do not experiment on production records.
-   Back up before schema changes or migrations.
-   Never share credentials or tunnel output.
-   Do not expose phpMyAdmin publicly.
-   Test code changes locally before deployment.

## 14. Troubleshooting

### Website does not open

-   Confirm Apache is running.
-   Confirm the project is inside `C:\xampp\htdocs\`.
-   Check the project folder name in the URL.
-   Check for an Apache port conflict.

### Database connection failed

-   Confirm MySQL is running.
-   Confirm the database exists.
-   Check the local database name and credentials in
    `backend/config.php`.
-   For Railway, confirm the service environment variables.
-   Never share database passwords or encryption keys when requesting
    help.

### Login fails

-   Check the email and password.
-   Confirm the account exists and is active.
-   Check whether the account is currently locked after repeated failed
    attempts.
-   Follow the authorized recovery process; do not bypass
    authentication.

### Employee cannot open an HR page

This is expected when an employee account lacks the HR/Admin role.
Protected pages and endpoints require the correct role.

### Correction request is pending

Submitting a correction request does not automatically approve it.
HR/Admin must review it.

### Security alerts do not appear

-   Confirm the `security_alerts` table exists in the database used by
    the application.
-   Confirm the relevant backend code is deployed.
-   Confirm that you are signed in as HR/Admin.
-   Check whether the current filters hide the record.

### Railway Workbench connection stops

The Railway tunnel is temporary. Start a new tunnel, use its current
host and port, and keep the tunnel process running while using
Workbench.

### Changes do not appear after deployment

-   Confirm that the correct files were committed and deployed.
-   Confirm that the Railway deployment completed.
-   Refresh the browser and consider cached files.
-   Confirm that the application is connected to the intended database.

## 15. Project Structure

The project is organized into frontend pages, backend endpoints, shared
assets, and database files. Exact filenames may vary by revision.

  -----------------------------------------------------------------------
  Folder or file                      Purpose
  ----------------------------------- -----------------------------------
  `backend/`                          PHP endpoints and shared
                                      server-side logic.

  `backend/config.php`                Database connection and
                                      encryption-key configuration.

  `backend/bootstrap.php`             Shared initialization and
                                      security/helper functions.

  `backend/auth.php`                  Authentication and login handling.

  `backend/employees.php`             Employee-related backend
                                      operations.

  `backend/attendance.php`            Attendance-related backend
                                      operations.

  `backend/corrections.php`           Correction request operations.

  `backend/audit_logs.php`            HR audit-log retrieval.

  `backend/security_alerts.php`       HR security-alert retrieval and
                                      status updates.

  `database/`                         Database schema and SQL scripts.

  `pages/`                            Application pages, including
                                      role-specific pages.

  `js/`                               Frontend JavaScript.

  `css/`                              Stylesheets.

  `scripts/`                          Maintenance and migration scripts,
                                      where included.
  -----------------------------------------------------------------------

Before running a migration script, read it and confirm which environment
and records it affects. Do not run a script solely because its filename
sounds relevant.

## 16. Security Reminders

1.  Never publish passwords, database credentials, Railway tunnel
    output, or `APP_ENCRYPTION_KEY`.
2.  Never commit secrets to GitHub.
3.  Delete `setup_admin.php` after creating the initial HR account.
4.  Remove temporary diagnostic scripts from the public project
    directory.
5.  Do not expose phpMyAdmin publicly.
6.  Do not run experimental SQL commands on production.
7.  Back up before schema changes and migrations.
8.  Test restores in a separate database.
9.  Keep the encryption key safe and available for authorized recovery.
10. Use HTTPS for the hosted application.
11. Use authorized accounts only.
12. Report suspected account compromise or suspicious activity to the
    responsible HR/Admin or system maintainer.

------------------------------------------------------------------------

## Final Note

This README is an operational guide for the current Employee Attendance
Management System. The exact buttons, pages, and workflows depend on the
version deployed. If a feature is not visible in the application, do not
assume it is enabled merely because a related database table or source
file exists.

For development and maintenance, verify the current code and database
schema before changing behavior. Employees should use employee-facing
functions. HR/Admin should handle account management, attendance review,
correction decisions, audit logs, and security alerts.
