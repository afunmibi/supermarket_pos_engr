T-O GLAMOUR POS - PRODUCTION PACKAGE
=====================================

This package contains two folders:

  supermarket_pos_engr/   -> the Laravel application
  public_html/            -> the public web files for the domain root

Recommended cPanel layout
-------------------------
Upload the contents of this package as follows:

  1. Upload the whole "supermarket_pos_engr" folder into public_html/.
     Final path: /home/USER/public_html/supermarket_pos_engr/

  2. Upload the CONTENTS of "public_html" into the existing public_html/.
     Final paths include:
       /home/USER/public_html/index.php
       /home/USER/public_html/.htaccess
       /home/USER/public_html/build/
       /home/USER/public_html/storage/

Do not upload the .env file into public_html. The .env file belongs in
public_html/supermarket_pos_engr/.env.

The public_html/index.php is already configured for the app folder above.
It also supports the app being placed beside public_html instead of inside it.

Before uploading
----------------
Back up the production database and the existing public_html files first.

Production .env
---------------
Create public_html/supermarket_pos_engr/.env from
.env.production.example and fill in:

  APP_KEY=                 (generate it, see below)
  DB_PASSWORD=             (the real cPanel database password)
  APP_URL=https://toglamourmultidynamiccompany.com

Never enable APP_DEBUG in production.

Upload / permissions
--------------------
Make these folders writable by PHP:

  supermarket_pos_engr/storage/
  supermarket_pos_engr/storage/framework/
  supermarket_pos_engr/storage/framework/cache/
  supermarket_pos_engr/storage/framework/sessions/
  supermarket_pos_engr/storage/framework/views/
  supermarket_pos_engr/storage/logs/
  supermarket_pos_engr/bootstrap/cache/

Commands (cPanel Terminal or SSH, run from the app folder)
-----------------------------------------------------------
  cd ~/public_html/supermarket_pos_engr

  php artisan key:generate --force
  php artisan migrate --force
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache

If the application is already installed and you only need to clear old caches:

  php artisan optimize:clear
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache

Public storage / uploaded logos
-------------------------------
The public_html/storage folder is a snapshot of the existing public files so
the current logos and favicons work immediately.

For future uploads to appear automatically, replace that folder with a
symlink to the app storage:

  cd ~/public_html
  rm -rf storage
  ln -s supermarket_pos_engr/storage/app/public storage

If your host does not allow symlinks, ask cPanel support to create that
symlink, or keep the snapshot and re-copy new uploads manually.

Important
---------
- The .htaccess inside supermarket_pos_engr blocks direct web access to the
  application, .env, vendor, storage and database files. Do not delete it.
- The supermarket_pos_engr/public folder is kept only because Laravel reads
  the Vite manifest from there. The live public site files are in public_html.
- This package does not contain .env, local SQL dumps, node_modules, tests,
  temporary audit files, import spreadsheets, generated report PDFs, or
  AI/dev tooling packages.
- vendor/ was installed with --no-dev, so it contains production packages only.
- The built frontend assets are already included in public_html/build/.
- After the first login, smoke-test: dashboard, products, POS, receipts,
  transfers, reports and branch switching.
