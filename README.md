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

### Secure local TiDB credentials

For local Windows use, run `powershell -NoProfile -ExecutionPolicy Bypass -File scripts\setup_local_tidb_credentials.ps1`. It prompts for the connection fields, accepts the password as hidden input, validates the CA PEM, and saves the values in `.portfolio-db.local.json` with ACL access limited to your Windows account and SYSTEM. The file is excluded by both `.gitignore` and `.dockerignore`.

The application and read-only verifier load that file only when none of the six `PORTFOLIO_DB_*` process variables are present. If any process variable is present, the local file is ignored; the six values must then be supplied by that environment. Render therefore continues to use its service environment and never reads the local file. No connection is made by the setup script.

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
  -e PORTFOLIO_DB_PORT=4000 \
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

### TiDB TLS certificate

TiDB Cloud Starter public endpoints require TLS and the server uses a
Let's Encrypt / ISRG Root X1 certificate chain. The bundled
`certs/ca.pem` exactly matches the official ISRG Root X1 PEM from
`https://letsencrypt.org/certs/isrgrootx1.pem`. Keep
`PORTFOLIO_DB_SSL_CA` pointed to the verified CA PEM in Render. Never disable
PDO server-certificate verification. TiDB Cloud Starter uses MySQL port `4000`
by default; confirm the displayed port in the actual TiDB Cloud Connect dialog
and set `PORTFOLIO_DB_PORT` exactly to that value. XAMPP remains on port `3306`.

The Docker image contains the existing `uploads` and `private_uploads` data and
allows Apache to write new files to both directories. Render's container
filesystem is ephemeral. Public images and private project
attachments are therefore stored in the `portfolio_files` MEDIUMBLOB table in
TiDB; this database-backed architecture survives Render container replacement
and redeployment. Legacy `uploads/` and `private_uploads/` paths remain
readable, and the CLI migration copies them into the database without deleting
the original local files.

The verified TiDB Cloud free tier for MySQL-compatible Starter instances is
5 GiB of row-based storage and 50 million RUs per month per instance for the
first five instances in an organization. TiDB documents that no credit card is
required to start. Confirm the live quota and spending limit in the TiDB Cloud
console before production use. Usage beyond the free setup can be throttled or
chargeable. This application uses MEDIUMBLOB and a 16 MiB per-file limit to
stay compatible with normal MySQL packet and transaction behavior.

### Fresh installation versus upgrades

A fresh installation should import `database/portfolio_db.sql` first. It already contains the `section` and `professional_interests` columns. Then import `database/migrate_add_contact_comments.sql` to enable public contact and feedback.

The migration files add schema updates without dropping tables:

- `database/migrate_add_personal_section.sql` safely adds `section` only if missing.
- `database/migrate_add_professional_interests.sql` safely adds `professional_interests` only if missing.
- `database/migrate_add_project_attachments.sql` safely adds project attachment metadata columns without changing existing projects.
- `database/migrate_add_portfolio_files.sql` safely creates the permanent database-backed file table without changing existing records.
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

The database-backed per-file limit is 16 MiB minus one byte (`16,777,215` bytes), matching the maximum MEDIUMBLOB value. Files are split into 4 MiB database chunks so no individual row exceeds a conservative TiDB row-size limit. `PORTFOLIO_MAX_UPLOAD_BYTES` is capped at this exact value in `config/upload.php`; PHP `upload_max_filesize` remains `16M` while application validation rejects the one-byte-over case. Project forms can submit one image and one attachment together, so `post_max_size` is set to 34M.

The project-root `.htaccess` sets `upload_max_filesize=16M`, `post_max_size=34M`, `max_execution_time=300`, and `max_input_time=300` for XAMPP's standard Apache PHP module. If Apache returns HTTP 500 after adding these directives, remove the `php_value` lines and set the same values in `C:\xampp\php\php.ini` instead; this is required when PHP runs as CGI/FastCGI. Restart Apache after editing `php.ini`:

```ini
upload_max_filesize = 16M
post_max_size = 34M
max_execution_time = 300
max_input_time = 300
```

For a larger per-file limit, increase `PORTFOLIO_MAX_UPLOAD_BYTES` and set `upload_max_filesize` to that amount; set `post_max_size` high enough for both an image and attachment plus form data.

Profile and project thumbnail images accept JPG, JPEG, PNG, GIF, and WEBP. Project attachments accept those image formats plus SVG, PDF, DOC/DOCX, TXT, RTF, XLS/XLSX/CSV, PPT/PPTX, Markdown, OpenDocument (ODT/ODS/ODP), ZIP, RAR, 7Z, TAR, and GZ. Server-side extension and file-content MIME checks are applied; browser-provided MIME is not trusted. Filenames are randomized. Attachments are stored outside the public document tree and downloaded through `download_project.php` as attachment-only responses. Apache access to the private storage directory is denied.

After updating an existing database, import `database/migrate_add_project_attachments.sql` and `database/migrate_add_portfolio_files.sql` once (they are safe to rerun) via phpMyAdmin before using Projects Management.

### Existing database import and rollback

For an existing production database, do not import `database/portfolio_db.sql` as a full reset.
The complete dump is not required because existing portfolio tables, IDs, and relationships must be preserved.

First inspect the live schema with `scripts\verify_tidb_readonly.php`. Then apply migrations only where the corresponding objects are missing, in this order:

1. `database/migrate_add_personal_section.sql` — unnecessary if `personal_info.section` already exists.
2. `database/migrate_add_professional_interests.sql` — unnecessary if `personal_info.professional_interests` already exists.
3. `database/migrate_add_project_attachments.sql` — unnecessary if all four project attachment columns already exist.
4. `database/migrate_add_portfolio_files.sql` — unnecessary if both `portfolio_files` and `portfolio_file_chunks` already exist with the required columns and indexes.
5. `database/migrate_add_contact_comments.sql` — unnecessary if both `contact_messages` and `portfolio_comments` already exist.

Before importing, select `alaraz_portfolio_db`, export it as a SQL backup, and verify that the export contains the existing data. The migrations use `IF NOT EXISTS` checks and do not delete portfolio records or replace existing IDs.

The file-storage rollback leaves existing database rows and metadata unchanged; do not drop `portfolio_files` or `portfolio_file_chunks` while live code still serves `stored/...` paths. Roll back application code and retain the database backup until every original file and database record is verified.

### Production migration command

Run only after database backup, TiDB console approval, schema migration, and explicit authorization:

```powershell
Set-Location C:\xampp\htdocs\appdevalaraz\alaraz

$env:PORTFOLIO_DB_HOST='YOUR-TIDB-HOST'
$env:PORTFOLIO_DB_PORT='4000'
$env:PORTFOLIO_DB_NAME='alaraz_portfolio_db'
$env:PORTFOLIO_DB_USER='YOUR-TIDB-USER'
$env:PORTFOLIO_DB_SSL_CA='C:\xampp\htdocs\appdevalaraz\alaraz\certs\ca.pem'

$securePassword=Read-Host 'TiDB password' -AsSecureString
$passwordBytes=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
$env:PORTFOLIO_DB_PASSWORD=[Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordBytes)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordBytes)

C:\xampp\php\php.exe scripts\verify_tidb_readonly.php
C:\xampp\php\php.exe scripts\migrate_uploaded_files.php
C:\xampp\php\php.exe scripts\verify_storage.php
```

The read-only script must report `CONNECTION=SUCCESS`, `TLS_ACTIVE=TRUE`, and both storage tables before running the migration. The migration is resumable and leaves local upload files untouched. Re-run it after a partial failure; rerunning valid files must report no overwrite or duplicate records.

### Render and backup procedure

- Set `PORTFOLIO_DB_HOST`, `PORTFOLIO_DB_PORT=4000`, `PORTFOLIO_DB_NAME=alaraz_portfolio_db`, `PORTFOLIO_DB_USER`, and `PORTFOLIO_DB_PASSWORD` in the Render Web Service Environment settings only after approval and confirmation against the TiDB Cloud Connect dialog.
- Set `PORTFOLIO_DB_SSL_CA=/var/www/html/certs/ca.pem`.
- Do not expose secret values in service logs or repository files.
- Before migration, export `alaraz_portfolio_db` from the production database and download the export outside the repository.
- Deployment rollback: restore the previous Docker image or Git revision, then restore the database backup only if schema or data rollback is confirmed necessary.
- Do not delete or recreate `portfolio_files`, `portfolio_file_chunks`, or original local upload directories during rollback.

Existing local files can then be migrated without deleting originals:

```powershell
Set-Location C:\xampp\htdocs\appdevalaraz\alaraz
C:\xampp\php\php.exe scripts\migrate_uploaded_files.php
```

The migration is resumable and uses SHA-256 to avoid duplicate records. It does not overwrite a valid row or delete local upload files. Files above 16 MiB or unreadable/missing files are reported in the console. Verify the reported hashes and downloaded files after migration.

Each 4 MiB file chunk is committed in its own short transaction; a complete file
is never held in one database transaction. Existing chunk rows are verified
against the original source file, and missing rows are restored individually
without replacing valid rows. Downloads first reconstruct and verify the file
against both chunk hashes and the complete SHA-256 hash before sending it.

## Managing content

Use the admin dashboard to manage personal information, skills, projects, experience, and administrator credentials. In Projects Management, choose a thumbnail and/or one project attachment; existing attachments can be replaced by selecting another file or removed with **Delete attachment**. Public project cards show a download link when an attachment exists.

### Upload verification

After applying the database migration and PHP settings, sign in and use Projects Management to verify:

1. Select an image and a project attachment separately; the form shows each selected filename and size.
2. Upload files below 5 MB and a valid file larger than 5 MB (up to 16 MiB); confirm the thumbnail and attachment are saved in the database.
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
- **Upload rejected:** Use a supported format within the 16 MiB database limit. Confirm PHP upload limits and the `portfolio_files` migration are configured, and confirm TiDB is reachable. Legacy local upload directories are no longer required for new files.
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
