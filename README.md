# Alaraz Dynamic Portfolio

A native PHP 8+, MySQL/MariaDB, PDO, HTML, CSS, and JavaScript portfolio with a private admin dashboard.

## XAMPP installation

The project directory must remain at:

`C:\xampp\htdocs\appdevalaraz\alaraz`

Open the XAMPP Control Panel and start **Apache** and **MySQL**.

### Database setup

The dedicated database is named:

`alaraz_portfolio_db`

Default XAMPP settings:

- Host: `localhost`
- Port: `3306`
- Username: `root`
- Password: empty

To import with phpMyAdmin:

1. Open `http://localhost/phpmyadmin/`.
2. Choose **Import**.
3. Select `C:\xampp\htdocs\appdevalaraz\alaraz\database\portfolio_db.sql`.
4. Run the import.

The SQL creates only `alaraz_portfolio_db` and creates or preserves these tables:
`personal_info`, `skills`, `projects`, `experience`, and `users`.
It does not drop tables or reset existing profile, content, or administrator passwords. Re-importing does not duplicate the `admin` account or starter profile.

The PHP defaults are configured in `config/database.php`. Optional environment overrides are:
`PORTFOLIO_DB_HOST`, `PORTFOLIO_DB_PORT`, `PORTFOLIO_DB_NAME`,
`PORTFOLIO_DB_USER`, `PORTFOLIO_DB_PASSWORD`, and `PORTFOLIO_DB_SSL_CA`.

Do not change `PORTFOLIO_DB_NAME` to an unrelated database.

## Render deployment with Docker

The project includes a `Dockerfile` based on PHP 8.3 with Apache. It installs
`pdo_mysql`, `mbstring`, `fileinfo`, and CA certificates; enables Apache
`mod_rewrite` and `.htaccess` overrides; and listens on port `10000`. Upload
directories are included in the image and writable by Apache. `.dockerignore`
excludes local environment files and development-only files, not uploads or
database migrations.

To build and run the image locally:

```sh
docker build -t alaraz-portfolio .
docker run --rm -p 10000:10000 \
  -e PORTFOLIO_DB_HOST=your-database-host \
  -e PORTFOLIO_DB_PORT=3306 \
  -e PORTFOLIO_DB_NAME=alaraz_portfolio_db \
  -e PORTFOLIO_DB_USER=your-database-user \
  -e PORTFOLIO_DB_PASSWORD=your-database-password \
  -e PORTFOLIO_DB_SSL_CA=/path/to/database-ca.pem \
  alaraz-portfolio
```

In Render, create a **Web Service** from this repository and select **Docker**
as the runtime. Set the database variables in the service's Environment settings;
do not commit credentials. Set `PORTFOLIO_DB_SSL_CA` to the CA certificate path
when the MySQL provider requires TLS. When that variable is set, PDO uses the
CA and verifies the database server certificate. Leave it unset for local
development or database providers that do not require TLS. The XAMPP defaults
remain `localhost:3306`, database `alaraz_portfolio_db`, user `root`, and an
empty password.

The Docker image contains the existing `uploads` and `private_uploads` data and
allows Apache to write new files to both directories. Render's container
filesystem is ephemeral; use persistent storage if files uploaded after
deployment must survive instance replacement or redeployment.

### Fresh installation versus upgrades

A fresh installation should import `database/portfolio_db.sql` first. It already contains the `section` and `professional_interests` columns. Then import `database/migrate_add_contact_comments.sql` to enable public contact and feedback.

The migration files add schema updates without dropping tables:

- `database/migrate_add_personal_section.sql` safely adds `section` only if missing.
- `database/migrate_add_professional_interests.sql` safely adds `professional_interests` only if missing.
- `database/migrate_add_project_attachments.sql` safely adds project attachment metadata columns without changing existing projects.
- `database/migrate_add_contact_comments.sql` creates the contact message and visitor comment tables without changing existing records.

These migrations select `alaraz_portfolio_db` and may be re-run safely. Do not run migrations against any older or unrelated database.

### Contact messages and visitor comments

Import `database/migrate_add_contact_comments.sql` through phpMyAdmin before enabling the public contact and comment forms:

1. Open `http://localhost/phpmyadmin/` and select the `alaraz_portfolio_db` database.
2. Choose **Import**.
3. Select `C:\xampp\htdocs\appdevalaraz\alaraz\database\migrate_add_contact_comments.sql`.
4. Choose **Go** to create the two new tables. The migration uses `CREATE TABLE IF NOT EXISTS`, so it is safe to run again.

The public contact form saves private messages to `contact_messages` with an unread status. Visitor feedback is saved to `portfolio_comments` as pending; only comments approved from **Messages & Comments** in the admin dashboard appear publicly. Message and comment records can be moderated or deleted from that protected page.

## URLs

- Public portfolio: `http://localhost/appdevalaraz/alaraz/`
- Admin login: `http://localhost/appdevalaraz/alaraz/admin/login.php`
- Admin dashboard: `http://localhost/appdevalaraz/alaraz/admin/dashboard.php`
- phpMyAdmin: `http://localhost/phpmyadmin/`

## Administrator login

The SQL inserts one initial account only when no `admin` username exists:

- Username: `admin`
- Password: `Admin@123`

After signing in, open **Account Settings** and change the credentials. Your current password is required. New passwords must be 12–72 bytes.

## Required PHP extensions

Enable these in `C:\xampp\php\php.ini` if missing:

```ini
extension=pdo_mysql
extension=fileinfo
extension=mbstring
```

Restart Apache after changing `php.ini`. Verify through `C:\xampp\php\php.exe -m`.

## Upload limits and supported project files

The default per-file limit is 100 MiB. To change it, set `PORTFOLIO_MAX_UPLOAD_BYTES` to a positive byte count in the PHP environment (or change the fallback in `config/upload.php`). The PHP server limits must be raised to at least that value as well. Project forms can submit one image and one attachment together, so `post_max_size` is set to 210M for the default.

The project-root `.htaccess` sets `upload_max_filesize=100M`, `post_max_size=210M`, `max_execution_time=300`, and `max_input_time=300` for XAMPP's standard Apache PHP module. If Apache returns HTTP 500 after adding these directives, remove the `php_value` lines and set the same values in `C:\xampp\php\php.ini` instead; this is required when PHP runs as CGI/FastCGI. Restart Apache after editing `php.ini`:

```ini
upload_max_filesize = 100M
post_max_size = 210M
max_execution_time = 300
max_input_time = 300
```

For a larger per-file limit, increase `PORTFOLIO_MAX_UPLOAD_BYTES` and set `upload_max_filesize` to that amount; set `post_max_size` high enough for both an image and attachment plus form data.

Profile and project thumbnail images accept JPG, JPEG, PNG, GIF, and WEBP. Project attachments accept those image formats plus SVG, PDF, DOC/DOCX, TXT, RTF, XLS/XLSX/CSV, PPT/PPTX, Markdown, OpenDocument (ODT/ODS/ODP), ZIP, RAR, 7Z, TAR, and GZ. Server-side extension and file-content MIME checks are applied; browser-provided MIME is not trusted. Filenames are randomized. Attachments are stored outside the public document tree and downloaded through `download_project.php` as attachment-only responses. Apache access to the private storage directory is denied.

After updating an existing database, import `database/migrate_add_project_attachments.sql` once (it is safe to rerun) via phpMyAdmin before using Projects Management.

## Managing content

Use the admin dashboard to manage personal information, skills, projects, experience, and administrator credentials. In Projects Management, choose a thumbnail and/or one project attachment; existing attachments can be replaced by selecting another file or removed with **Delete attachment**. Public project cards show a download link when an attachment exists.

### Upload verification

After applying the database migration and PHP settings, sign in and use Projects Management to verify:

1. Select an image and a project attachment separately; the form shows each selected filename and size.
2. Upload files below 5 MB and a valid file larger than 5 MB (up to 100 MiB); confirm the thumbnail and attachment are saved.
3. Test a ZIP, PDF, and DOC/DOCX attachment, then open the public portfolio and download each through its project link.
4. Try an unsupported or renamed executable file and a file above the configured limit; confirm the form reports an error and does not save it.
5. Replace and delete an existing attachment, and confirm the project record and other project fields remain intact.

If PHP rejects a request before the form can process it, confirm both `upload_max_filesize` and `post_max_size` in the active PHP configuration and restart Apache.

## Interactive navigation and themes

The public header and all admin navigation surfaces include the E logo pull-cord:

- On public pages, pulling or activating the cord opens the existing admin login page.
- On admin pages, pulling or activating the cord returns to the public portfolio.
- The pull-cord never bypasses authentication.

The upper-right theme switch preserves the cream and espresso light theme or enables the dark brown and maroon theme. The same preference is stored in browser `localStorage` across public and admin pages.

## Troubleshooting

- **Database connection failed:** Start MySQL, verify the import, and confirm `config/database.php` has database `alaraz_portfolio_db`, host `localhost`, port `3306`, user `root`, and an empty password.
- **Unknown database:** Import `database/portfolio_db.sql` through phpMyAdmin.
- **PDO MySQL driver missing:** Enable `pdo_mysql`, restart Apache, and verify PHP is running XAMPP's PHP.
- **Page 404:** Confirm the directory is exactly `C:\xampp\htdocs\appdevalaraz\alaraz` and use the nested URLs above.
- **Upload rejected:** Use a supported format within the configured maximum and ensure `uploads` and `private_uploads` are writable. Confirm PHP upload limits are configured and Apache restarted.
- **Login fails:** Confirm the initial password, or change it through Account Settings after a successful login. Re-importing never resets an existing `admin` password.
- **Blank page or HTTP 500:** Check `C:\xampp\apache\logs\error.log`. Technical details are logged and are not displayed to public visitors.
- **Port conflict:** Leave XAMPP defaults unchanged unless necessary; if MySQL port changes, update `PORTFOLIO_DB_PORT` or `config/database.php` consistently.

## Database backup

In phpMyAdmin:

1. Select `alaraz_portfolio_db`.
2. Choose **Export**.
3. Use Quick export and SQL format.
4. Save the backup outside the XAMPP database directory.

Do not alter or import into `lecture_room_reservation`, MySQL system databases, or any other existing school database.
