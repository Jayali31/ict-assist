ICT ASSIST - XAMPP SETUP

New installation
1. Copy this folder to C:\xampp\htdocs\ict-assist.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. In phpMyAdmin, create an empty database named ict_assist.
4. Import database\ict_assist.sql into that empty database. The script creates the application tables and standard ICT ticket categories; it does not add demo accounts or tickets.
5. In phpMyAdmin, select ict_assist and import database\migrations\2026_12_08_announcements_table.sql.
6. From PowerShell, run: cd C:\xampp\htdocs\ict-assist; C:\xampp\php\php.exe create_coordinator.php
7. Follow the prompts to create the first coordinator account, then sign in at http://localhost/ict-assist/staff-login.php.
8. Open http://localhost/ict-assist/ to register employee accounts.

Existing installation
Do not re-import the schema file into a database containing tables or records. Back up the database before applying a migration. The profile-image migration is database\migrations\2026_10_15_profile_images.sql. The announcements migration is database\migrations\2026_12_08_announcements_table.sql.

For local XAMPP, the application defaults to MySQL on localhost as root with no password. Configure ICT_ASSIST_DB_HOST, ICT_ASSIST_DB_NAME, ICT_ASSIST_DB_USER, and ICT_ASSIST_DB_PASSWORD in the PHP/Apache environment to use deployment credentials. Use a restricted database user before deployment.
