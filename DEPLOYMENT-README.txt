T-O GLAMOUR POS - PRODUCTION UPLOAD PACKAGE
==========================================

Package date: 2026-12-08
Application: Laravel 13 + React (Vite) POS

This package contains:

  supermarket_pos_engr/   -> the Laravel application (not web-accessible)
  public_html/            -> the files served by the domain
  database-ready-for-upload.sql  -> optional first-install database dump
  DEPLOYMENT-README.txt   -> this file

WHAT IS NEW IN THIS UPLOAD
--------------------------
- Dashboard: Copy buttons on the Low stock warning / Out of stock cards.
- Dashboard: the 15-second refresh no longer clears an active text selection.
- POS: denser cart rows (about 7 lines visible at 1366x768, 6 at 1280x720).
- POS: customer name/phone moved into the checkout confirmation modal.
- All JavaScript asset filenames are versioned for this release, so browsers
  cannot keep serving an old bundle after the upload. Upload the whole
  public_html/build folder; do not merge only part of it.
- Security: removed the hardcoded setup route and the hardcoded APP_KEY
  fallback; APP_DEBUG is off in the production template.

RECOMMENDED cPANEL LAYOUT
-------------------------
1. Upload the whole supermarket_pos_engr folder into public_html/.
   Final path: /home/USER/public_html/supermarket_pos_engr/

2. Upload the CONTENTS of public_html into the existing public_html/.
   Final paths include:
     /home/USER/public_html/index.php
     /home/USER/public_html/.htaccess
     /home/USER/public_html/build/
     /home/USER/public_html/storage/

Do NOT upload the .env file into public_html. The .env file belongs only in
public_html/supermarket_pos_engr/.env.

The public_html/index.php is already configured for the app folder above.
It also supports the app being placed beside public_html instead of inside it.

UPGRADING AN EXISTING SITE (KEEP THE LIVE DATABASE)
---------------------------------------------------
Back up the production database and public_html before uploading.

1. Upload/replace the application code in
   public_html/supermarket_pos_engr/ but KEEP the live .env file and the live
   uploads in storage/app/public/.

2. Replace the whole public_html/build/ folder with the build folder from this
   package. Old files may remain, but the new index.php will load the new
   versioned assets.

3. Upload public_html/index.php, .htaccess, favicon.ico and robots.txt.

4. Do NOT import database-ready-for-upload.sql on an existing site. It would
   overwrite live sales, stock and users.

5. Run the post-upload commands in the section below (at minimum
   `php artisan migrate --force` and `php artisan optimize:clear`).

6. Delete any old deploy_helper.php from public_html. This package no longer
   includes it; the PIN-protected setup route has been removed from the app.

FIRST-TIME INSTALL (EMPTY DATABASE)
-----------------------------------
1. Create the MySQL database and user in cPanel.

2. Create public_html/supermarket_pos_engr/.env from
   .env.production.example and fill in:
     APP_KEY=            (generate it, see below)
     DB_DATABASE=        (the cPanel database name)
     DB_USERNAME=        (the cPanel database user)
     DB_PASSWORD=        (the real cPanel database password)
     APP_URL=https://your-domain.com

3. Import database-ready-for-upload.sql through phpMyAdmin if you want the
   existing catalogue and users. Otherwise run:
     php artisan migrate --force
     php artisan db:seed --force

4. Generate the application key once:
     php artisan key:generate --force

Never enable APP_DEBUG in production.

PRODUCTION .ENV CHECKLIST
-------------------------
  APP_ENV=production
  APP_DEBUG=false
  APP_URL=https://your-domain.com
  LOG_LEVEL=warning
  SESSION_SECURE_COOKIE=true
  DB_CONNECTION=mysql
  DB_HOST=localhost
  DB_DATABASE=...
  DB_USERNAME=...
  DB_PASSWORD=...

If the site is already live, DO NOT change APP_KEY. It encrypts sessions and
other values; changing it logs everyone out and can break encrypted data.

UPLOAD / PERMISSIONS
--------------------
Make these folders writable by PHP:

  supermarket_pos_engr/storage/
  supermarket_pos_engr/storage/framework/
  supermarket_pos_engr/storage/framework/cache/
  supermarket_pos_engr/storage/framework/sessions/
  supermarket_pos_engr/storage/framework/views/
  supermarket_pos_engr/storage/logs/
  supermarket_pos_engr/bootstrap/cache/

Directories 755, files 644, and the folders above writable by the PHP user.

COMMANDS (cPanel Terminal or SSH)
---------------------------------
  cd ~/public_html/supermarket_pos_engr

  php artisan migrate --force
  php artisan optimize:clear
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache

If the host has no terminal:
- Import the SQL through phpMyAdmin and skip the migrate/cache commands.
- The application still runs without config/route/view caching; it is only
  slightly slower on the first request.
- The storage folder snapshot in this package already contains the bundled
  logos and receipt files.

PUBLIC STORAGE / UPLOADED LOGOS
-------------------------------
public_html/storage is a snapshot of the bundled public files so the current
logos and favicons work immediately. It is NOT the live upload area.

For future uploads to appear automatically, ask cPanel support to create a
symlink, or create it from Terminal:

  cd ~/public_html
  rm -rf storage
  ln -s supermarket_pos_engr/storage/app/public storage

If you remove the snapshot and cannot create a symlink, keep the snapshot and
re-copy new uploads manually.

SERVER REQUIREMENTS
-------------------
- PHP 8.4 or 8.5. Do not use PHP 8.3: the locked Symfony 8.4 components
  require PHP 8.4.1 or newer and the site will return HTTP 500.
  Do not use PHP 8.6: nette/schema and nette/utils are capped at 8.5.
- Extensions: fileinfo, mbstring, openssl, pdo_mysql, dom, libxml, json,
  session, tokenizer, ctype, filter, hash, iconv, pcre.
- MySQL 8.0+ or MariaDB 10.4+.
- Apache with mod_rewrite, mod_headers and mod_deflate (cPanel default).
- HTTPS enabled for the domain.

SECURITY CHECKLIST AFTER UPLOAD
-------------------------------
- APP_DEBUG=false and APP_ENV=production.
- https://your-domain.com/.env must return 403 or 404.
- https://your-domain.com/supermarket_pos_engr/.env must return 403.
- Delete deploy_helper.php, old .zip files and .sql dumps from public_html.
- Change the default admin password after the first login.
- Keep the live .env out of any public folder and out of support tickets.
- Remove database-ready-for-upload.sql from the server after importing it.

SMOKE TEST AFTER UPLOAD
-----------------------
1. Log in as Admin.
2. Dashboard loads and the Low stock warning card has a Copy button.
3. POS: add 8 products; most should fit without scrolling.
4. Open Review & Complete Sale; customer name/phone autocomplete works.
5. Complete a small test sale and print/view a receipt.
6. Check Products, Inventory, Sales, Reports and branch switching.
