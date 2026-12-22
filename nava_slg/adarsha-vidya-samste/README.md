# Adarsha Vidya Samste — PHP website

A responsive institutional website for Sri Mallikarjuna Educational Trust (R.), Navachethana Convent and SLG PU College. The frontend uses HTML5, CSS3 and vanilla JavaScript. The backend is PHP 8.1+ with PDO MySQL.

## Requirements

- PHP 8.1 or later
- PHP PDO MySQL extension
- PHP GD extension
- Apache with `mod_rewrite`, or an equivalent PHP router
- MySQL 8.0+

## Database setup

Create/select the target database first, then run the schema and seed data while connected to that database. The SQL files intentionally do not create or select a database, so they also work with cPanel's prefixed database names:

```sql
CREATE DATABASE adarsha_vidya CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE adarsha_vidya;
SOURCE /absolute/path/to/adarsha-vidya-samste/database/schema.sql;
SOURCE /absolute/path/to/adarsha-vidya-samste/database/data.sql;
```

For existing databases, select the application database first, then run the migrations in `database/migrations/` that have not already been applied.

Create a dedicated application account and keep credentials in server-side environment variables:

```sql
CREATE USER 'adarsha_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_LONG_RANDOM_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON adarsha_vidya.* TO 'adarsha_app'@'localhost';
FLUSH PRIVILEGES;
```

Configure:

- `ADARSHA_DB_HOST=127.0.0.1`
- `ADARSHA_DB_PORT=3306`
- `ADARSHA_DB_NAME=adarsha_vidya`
- `ADARSHA_DB_USER=adarsha_app`
- `ADARSHA_DB_PASSWORD=...`
- Optional `ADARSHA_DB_DSN=mysql:host=127.0.0.1;port=3306;dbname=adarsha_vidya;charset=utf8mb4`
- Optional `ADARSHA_DB_URL=jdbc:mysql://127.0.0.1:3306/adarsha_vidya`
- Optional `ADARSHA_UPLOAD_DIR=/secure/path/adarsha-uploads`
- `ADARSHA_MAIL_FROM=verified-sender@example.org` for administrator password recovery
- Optional `ADARSHA_ADMIN_RECOVERY_EMAIL=slgpucollege2023@gmail.com` (defaults to this address)

Do not commit credentials. The upload directory must be writable by PHP-FPM/Apache and outside the web root.
The recovery endpoint uses PHP's standard `mail()` function. Configure the sender address and the mail transport for each environment. Test delivery after deployment; a successful `mail()` return means only that the local transport accepted the message.

### Local XAMPP Gmail SMTP

For local Windows testing, configure `C:\xampp\sendmail\sendmail.ini` with `smtp_server=smtp.gmail.com`, `smtp_port=587`, `smtp_ssl=auto`, and the Gmail sender address in `auth_username` and `force_sender`. Enter a Google App Password in `auth_password` locally; do not commit or share it. In `C:\xampp\php\php.ini`, set `sendmail_path = "\"C:\xampp\sendmail\sendmail.exe\" -t"` and ensure `extension=gd` is enabled (not commented out) for photo uploads. Set the Windows user environment variable `ADARSHA_MAIL_FROM` to the sender address, then restart the PHP server. Google requires 2-Step Verification and an App Password for this SMTP setup.

### GoDaddy cPanel hosting

The application does not depend on XAMPP. On GoDaddy, PHP's `mail()` uses the hosting account's configured mail transport:

1. In cPanel **MySQL Databases**, create a database and database user, then add that user to the database with the required privileges. Open **phpMyAdmin** and select the new prefixed database in the left sidebar. Import `database/schema.sql` followed by `database/data.sql`. For an existing database, import only the migrations that have not already been applied, including the recovery migration. The SQL files do not issue `CREATE DATABASE` or `USE`, so they stay in the selected cPanel database.
2. Configure the database and mail environment variables for the PHP site. If your cPanel/PHP setup does not provide an environment-variable UI, add `SetEnv` directives to the site's root `.htaccess` (do not commit that file):

   ```apache
   SetEnv ADARSHA_DB_HOST "localhost"
   SetEnv ADARSHA_DB_PORT "3306"
   SetEnv ADARSHA_DB_NAME "CPANEL_DATABASE_NAME"
   SetEnv ADARSHA_DB_USER "CPANEL_DATABASE_USER"
   SetEnv ADARSHA_DB_PASSWORD "LONG_RANDOM_DATABASE_PASSWORD"
   SetEnv ADARSHA_MAIL_FROM "no-reply@YOUR_DOMAIN"
   SetEnv ADARSHA_ADMIN_RECOVERY_EMAIL "slgpucollege2023@gmail.com"
   ```

   Replace the database values with the exact values shown in cPanel; GoDaddy commonly prefixes database and user names. Use a sender mailbox authorized for your domain and hosted/configured with GoDaddy. Do not use Gmail as the sender unless the mail transport explicitly authorizes it.
3. In cPanel, create/verify the sender mailbox and check **Email Deliverability** so SPF and DKIM are configured. GoDaddy must permit PHP `mail()` for the account. If the host disables it or requires authenticated SMTP instead, use a supported SMTP mailer/provider; the XAMPP `sendmail.ini` configuration is local-only and is not read by GoDaddy.
4. Upload the site to the domain's document root, keep `api/.htaccess`, and configure HTTPS. Apply any required migration using a database administrator (not the restricted web application user). Create the administrator from a trusted PHP CLI/hosting terminal as described below.
5. Test **Forgot password?** on the hosted `/admin/` page and confirm the message arrives at the recovery inbox. A local SMTP test does not verify GoDaddy delivery.

## Create the first administrator

After configuring the database environment variables, run this command from the project directory on a trusted terminal:

```bash
php database/create_admin.php
```

Enter a unique username and a password of at least 12 characters when prompted. This CLI-only command creates the first administrator account in `admin_users`; it refuses to run if an admin account already exists. Passwords are stored as salted PBKDF2-HMAC-SHA256 hashes using 210,000 iterations. Do not expose the setup script through a web server or commit database credentials.

The admin login page includes password recovery. Apply `database/migrations/20261219_add_admin_password_recovery.sql` to an existing database (new databases get the table from `schema.sql`). A one-time six-digit code is sent to the configured recovery email, expires after 10 minutes, is limited to five attempts, and can be requested at most once per minute per admin. Reset passwords must be at least 12 characters. The code is keyed with the configured server-side `ADARSHA_DB_PASSWORD`; keep that value private.

## Deploy

Place the project directory inside the Apache document root and serve it with PHP:

```bash
php -S 127.0.0.1:8080 router.php
```

For Apache, keep `api/.htaccess` and enable `AllowOverride FileInfo` for the project directory. The API is available at `/api/...`.

### VS Code Live Server (local development only)

Live Server serves static files; it does not execute PHP. To use it for the pages, run the PHP backend separately with XAMPP:

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8081 -t 'D:\path\to\adarsha-vidya-samste' 'D:\path\to\adarsha-vidya-samste\router.php'
```

Then open the Live Server URL on port `5500` (for example `http://127.0.0.1:5500/adarsha-vidya-samste/`). The frontend detects that local development origin and sends API requests to port `8081`; the PHP API allows credentialed CORS only from `localhost:5500` and `127.0.0.1:5500`. Keep both servers running. Production requests use same-origin API URLs and do not require this local CORS allowance.

## API endpoints

- `POST /api/admissions`
- `POST /api/login`
- `POST /api/password-reset/request`
- `POST /api/password-reset/confirm`
- `POST /api/logout`
- `GET/PATCH /api/admin/enquiries`
- `GET /api/admin/enquiries?format=csv`
- `GET/POST /api/announcements`
- `GET/POST /api/gallery`
- `DELETE /api/gallery/{campus|activities}/{id}`
- `GET /api/gallery/image/{campus|activities}/{id}`
- `GET/POST /api/management`
- `DELETE /api/management/{id}`
- `GET /api/management/image/{id}`
- `GET/PUT /api/contact`

Protected endpoints require the authenticated PHP session.

## Security checklist

- Use HTTPS and secure session cookies.
- Add CSRF protection before production use.
- Add login rate limiting and account/password rotation.
- Restrict MySQL credentials and upload permissions.
- Do not publish enquiry records or photos without authorization.
- Configure CSP, HSTS, Referrer-Policy and other security headers.
