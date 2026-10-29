EMPLOYEE TIME-IN AND TIME-OUT MANAGEMENT SYSTEM
PHP + MySQL / XAMPP starter implementation

INSTALLATION
1. Back up your current project folder.
2. Extract this folder into C:\xampp\htdocs\
   Result: C:\xampp\htdocs\EmployeeAttendanceSystem_PHP
3. In phpMyAdmin, select the SQL tab and run database/schema.sql.
   IMPORTANT: This creates/uses a database named employee_attendance.
   It does NOT drop existing tables or existing data.
4. Open backend/config.php and confirm the local MySQL credentials.
   Default XAMPP credentials are host=localhost, user=root, password empty.
5. Open http://localhost/EmployeeAttendanceSystem_PHP/setup_admin.php
   Create the first HR account. Then DELETE setup_admin.php.
6. Open http://localhost/EmployeeAttendanceSystem_PHP/
7. Log in using the HR account created in step 5.
8. HR can create employee accounts from Employee Management. Employee login
   uses the email/password set when the account is created.

FEATURES INCLUDED
- PHP session authentication with password_hash/password_verify
- Server-side role checks on protected pages and API endpoints
- Employee account/profile creation, update, and deactivation
- Time-in and time-out records stored in MySQL
- Employee attendance history
- Attendance correction requests and HR approval/rejection
- HR dashboard summary
- PDO prepared statements and basic CSRF protection for state-changing requests
- Database tables for workplaces, QR tokens, and location verification

IMPORTANT LIMITATIONS
- QR token generation/scanning and geofence validation are not implemented yet.
  The related database tables are reserved for a later phase.
- This is a local development/academic starter, not a production deployment.
- Use HTTPS, secure cookies, a least-privilege database user, CSRF review,
  audit logging, backups, and proper server configuration before deployment.
- Do not leave setup_admin.php accessible after creating the initial HR user.
- Do not expose phpMyAdmin publicly.
- This project uses the existing employee_attendance schema design. If your
  current database has been altered, compare it with database/schema.sql first.
