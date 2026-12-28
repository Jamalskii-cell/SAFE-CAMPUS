# SafeCampus

SafeCampus is a local-development website concept for reporting campus
harassment or bullying, checking report progress, and reviewing reports in a
staff portal. The front end uses HTML, CSS, and browser JavaScript. PHP serves
the JSON API and stores data in MySQL/MariaDB through XAMPP.

## What the website does

### Student pages

- **Home (`index.html`)** introduces the service and links to reporting and
  support.
- **Report (`report.html`)** collects incident type, date, optional location,
  and details. Students can choose anonymous reporting or provide optional
  contact details.
- **Track (`track.html`)** shows a report's current status and its status
  history, without revealing report details or contact information.
- **Support (`support.html`)** describes support options. University-specific
  contact details are placeholders and must be verified before use.

### Staff pages

- **Staff portal (`staff.html`)** supports first-admin setup, staff sign-in,
  report search, status filters, report details, and status updates.
- **Staff profile (`staff-profile.html`)** shows the signed-in account and
  provides a staff-only student lookup by matric/registration number. Staff
  can create or update a student's full name, department, email, and phone,
  and admins can create additional staff accounts.

Students do not need an account to submit or track a report. A named reporter
who provides an email address can receive the report receipt and later status
updates. Anonymous reports are not linked to contact details and do not send
email.

On the first visit to the staff portal with a new database, create an admin
account. Usernames must be 3–40 letters, numbers, dots, underscores, or hyphens;
passwords must be 12–200 characters. Passwords are stored as password hashes.

## Run with XAMPP on Windows

1. Start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Copy the project files into `C:\xampp\htdocs\SafeCampus`. Do not copy the
   `data` folder; it contains the old SQLite database, which is not used by the
   PHP app.
3. Open `http://localhost/phpmyadmin`, select **Import**, choose
   `schema.sql`, and run the import. This creates the `safecampus` database
   and its tables.
4. If your local MariaDB root account has a password, update `config.php` or
   set `SAFE_CAMPUS_DB_PASSWORD` in Apache's environment. The default XAMPP
   installation uses the local `root` account with an empty password.
5. Open `http://localhost/SafeCampus/`. On the first visit to **Staff portal**,
   create the first admin account.

`config.php` reads these optional environment variables:
`SAFE_CAMPUS_DB_HOST`, `SAFE_CAMPUS_DB_PORT`, `SAFE_CAMPUS_DB_NAME`,
`SAFE_CAMPUS_DB_USER`, `SAFE_CAMPUS_DB_PASSWORD`, and
`SAFE_CAMPUS_MAIL_FROM`. Defaults are for a local XAMPP installation only.
The PHP API is `api.php`; the browser calls it relative to the project folder,
so the folder can be renamed.

Email delivery requires a working SMTP/mail transport configured for the PHP
installation. Reports and status changes are still saved if mail delivery
fails; the page displays a warning and the Apache error log records the
failure. `emailSent` means the configured mail transport accepted the message,
not that the recipient's inbox received it.

The included `.htaccess` restricts this project to connections from this
computer. Do not remove that restriction or expose XAMPP to the network.

## Admin account maintenance

To list local admin usernames or reset a forgotten password, run
`.\reset-admin.ps1` in PowerShell from the project directory. It asks for the
new password without displaying it. The XAMPP database must be running, and
the PHP CLI must be available at `C:\xampp\php\php.exe`.

## Project files

- `app.js` connects the browser pages to the PHP API.
- `api.php` validates requests, manages staff sessions, and reads/writes
  MySQL/MariaDB.
- `schema.sql` creates the database tables.
- `config.php` reads database connection settings.
- `.htaccess` disables directory listings and blocks access to configuration
  and SQLite files.
- `manage-admin.php` and `reset-admin.ps1` support local admin maintenance.

## Existing SQLite data

The old `data\safecampus.sqlite` file is retained as a private backup and is
not read by the new app. Reports and accounts in that file are not
automatically imported into MySQL. Keep the backup somewhere private until any
needed records have been migrated; the old Node.js admin password hashes are
not compatible with PHP password hashes, so create a new admin using the
first-admin setup.

## Privacy and deployment limitations

This is a local-development prototype, not an approved university reporting
system. It stores report and student profile contents in a local database
without encryption. It does not provide university identity management,
audit logging, backups, retention controls, or an approved safeguarding
process. Use test information only; do not use it to handle real student
records or reports.

Do not expose the XAMPP development server to the internet. Public deployment
needs a separately hosted backend and university-approved authentication,
privacy, security, retention, support contacts, and safeguarding procedures.
