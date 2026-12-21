# Business CRM — Phase 7 (final)

## Requirements
PHP 8.1+ (pdo_mysql, mbstring, zip for Excel files), MySQL 5.7+/MariaDB 10.3+, Apache (XAMPP/WAMP/cPanel).

## Installation (XAMPP)
1. Copy the `crm` folder into `C:\xampp\htdocs\`.
2. Start Apache and MySQL.
3. phpMyAdmin > Import > `database/crm.sql` (creates database `business_crm`).
4. Check DB user/password in `config/config.php` (XAMPP default: root, empty).
5. Open http://localhost/crm/

## Local administrator
Email: admin@crm.local
Password: Admin@12345  (you must change it at first login)

## Forgot password on localhost
With `env => local` no email is sent; the reset link is written to `storage/mail.log`.

## Before going live
- Set `env` to `production` and `app_url` to your https address.
- Use a dedicated MySQL user, not root.
- Change the administrator email and password.
- Apache needs `AllowOverride All` so the .htaccess protections work. On Nginx, deny
  /config, /includes, /database, /storage and PHP execution in /assets/uploads.
- Email uses PHP mail(); set the sender name and address under Settings > Email.
- Delete `database/crm.sql` from the server after importing it (or keep the folder blocked).
- Serve over HTTPS only (session cookie becomes `Secure` automatically).
- Turn off `display_errors` and set `expose_php = Off` in php.ini.
- Back up the database and `assets/uploads` regularly.

## Security checklist (reviewed in Phase 7)
- PDO prepared statements everywhere; the few interpolated SQL fragments are constants or ints.
- CSRF token on every POST, including logout and AJAX; GET requests never change data.
- Output escaped with `e()`; strict CSP (no inline scripts); frame, sniffing and referrer headers.
- Passwords hashed (bcrypt), login lockout, session ID rotated at login, idle timeout, forced password change.
- Role permissions checked on every page; non-admin users only see their own records (IDOR-tested).
- Uploads: type, size and dimension checks, random file names, PHP execution blocked in uploads.

## Phases
1. Structure, database, login, roles, dashboard  (done)
2. Lead management (with lead status, import/export)  (done)
3. Customers, follow-ups, tasks  (done)
4. Employees, deals and Kanban pipeline  (done)
5. Quotations, invoices, payments  (done)
6. Reports, notifications, settings  (done)
7. Full testing and security review  (done)

## Upgrading from an earlier phase
No database change up to Phase 7. Copy the new files over the old ones but keep your own `config/config.php`.

## PDF files
Quotations and invoices can be printed (browser "Save as PDF" gives a full-colour copy) or downloaded as PDF.
The downloadable PDF uses the free FPDF library (in `includes/fpdf`) and writes the rupee sign as "Rs.".
Company address, phone, email and GST number printed on documents come from the Settings module (Phase 6).
