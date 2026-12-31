# Raju IPTV Manager System

A complete, self-hosted, full-stack personal IPTV management platform built with **PHP 8+**, **MySQL / MariaDB**, **Bootstrap 5**, and **HLS.js**.

Manage your authorized IPTV channels, categories, live HLS previews, stream availability checks, dynamic M3U playlists, JSON API feeds, settings, and SQL backups from a clean dark admin dashboard.

---

## Key Features

- **Modern Dark Admin Dashboard**: Live database KPIs (Total, Active, Inactive channels, Online/Offline streams, Total Categories), recently added channels, and recent administrative activity logs. Fully responsive for desktop, tablet, and mobile.
- **Secure Admin Authentication**: `password_hash()` / `password_verify()`, HttpOnly/SameSite sessions, session ID regeneration on login, CSRF tokens on all forms/AJAX calls, database-backed login rate limiting, and a self-locking first-admin setup wizard (`admin/setup.php`).
- **Full Channel Management (CRUD)**: Add, edit, delete (with confirmation), search, filter by category/active/stream status, sort, paginate, toggle active status inline, and run bulk activate/deactivate/delete operations.
- **Category Management**: Create, edit, sort, and safely delete categories with mandatory reassignment/uncategorization/removal confirmation when a category contains channels.
- **Live Channel Preview (HLS.js)**: Dedicated responsive player with HLS.js + native HLS fallback, play/pause, volume/mute, fullscreen, loading overlay, diagnostic error messages, retry button, admin-only stream URL copy, and automatic playback verification tracking.
- **SSRF-Protected Stream Checker**: Checks individual channels or all active channels with strict SSRF protection (blocks localhost, `.local`/`.internal`, private/loopback/reserved IPv4/IPv6 ranges, DNS rebinding, and unsafe redirects), bounded 64 KB response reads, configurable timeouts, and check history logs. Clearly distinguishes **URL Reachable**, **HLS Manifest (`#EXTM3U`) Accessible**, and **Video Playback Verified**.
- **Dynamic M3U & JSON API Generators**: Both `/api/playlist.php` and `/api/channels.json.php` read directly from MySQL in real time (no manual regeneration), exclude inactive channels, support optional `?category=<slug>` filtering, and support optional secret access token protection.
- **Dynamic Base URL Support**: Automatically adapts to local XAMPP (`http://localhost/...`), production root domain (`https://rajudemo.free.je`), or subfolder installations using `APP_URL` and symlink-safe path detection.
- **Settings, Backup & Restore**: Configurable app name, defaults, timeouts, pagination, playlist token, admin password change, plus pure-PHP PDO SQL backup generation, private storage (`storage/backups/`), authenticated download, and password + `RESTORE`-phrase confirmed restore.

---

## Local Development Setup (XAMPP)

1. Place the project folder at `C:\xampp\htdocs\raju-iptv-manager`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Copy `.env.example` to `.env` and adjust for local XAMPP:
   ```ini
   APP_ENV=development
   APP_DEBUG=true
   APP_URL=
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=raju_iptv_manager
   DB_USER=root
   DB_PASS=
   ```
4. Open `http://localhost/raju-iptv-manager/` in your browser:
   - `admin/setup.php` will automatically create the database/tables and let you register your first administrator account.
   - Once an administrator exists, `admin/setup.php` locks itself automatically.

---

## Dual-Environment Architecture (One Codebase for XAMPP & InfinityFree)

This application automatically detects whether it is running on **Localhost (XAMPP)** or **Production Hosting (InfinityFree)** using the server hostname — **no PHP code edits and no manual `APP_URL` switching are required when deploying updates**:

- **On Localhost (`localhost` / `127.0.0.1`)**:
  - Automatically runs in `development` mode and loads `.env.local` or `.env`.
  - Automatically generates localhost playlist URLs (`http://localhost/raju-iptv-manager/api/playlist.php` and `.../api/channels.json.php`).
- **On Production (e.g. `https://rajudemo.free.je`)**:
  - Automatically runs in `production` mode (`display_errors=0`) and loads credentials from `../.raju-iptv-env` (outside webroot if supported), `.env.production`, or `config/production.php`.
  - **Never** falls back to local XAMPP database credentials and **never** displays `localhost` URLs.
  - Automatically generates live production playlist URLs (`https://rajudemo.free.je/api/playlist.php` and `https://rajudemo.free.je/api/channels.json.php`).
- **Safe Code Updates**:
  - Because `.env`, `.env.local`, `.env.production`, and `config/production.php` are excluded from Git and from `raju-iptv-manager-deploy.zip`, uploading new code to InfinityFree later will **never overwrite** your live database credentials or existing database records.
  - If a future update adds new columns or tables, apply only additive SQL (`ALTER TABLE` / `CREATE TABLE IF NOT EXISTS`) via phpMyAdmin after creating a backup in **Admin → Backup & Restore**.

---

## Deploying to InfinityFree (`https://rajudemo.free.je`)

> **No Composer, no SSH, and no cron jobs required.** Everything runs on standard InfinityFree PHP 8+ and MySQL.

### Step 1: Create the MySQL Database in InfinityFree
1. Log in to the **InfinityFree Client Area** and open your hosting account for `rajudemo.free.je`.
2. Open **MySQL Databases** (or **Control Panel → MySQL Databases**).
3. Create a new database (e.g., `if0_XXXXXXXX_iptv`).
4. Note your exact InfinityFree MySQL credentials:
   - **MySQL Hostname** (e.g., `sqlXXX.infinityfree.com` — **never** `localhost` on InfinityFree)
   - **MySQL Database Name** (`if0_XXXXXXXX_iptv`)
   - **MySQL Username** (`if0_XXXXXXXX`)
   - **MySQL Password** (your hosting account / vPanel password)

### Step 2: Import the Database Schema
1. In InfinityFree **MySQL Databases**, click **phpMyAdmin** next to your new database.
2. Open the **Import** tab.
3. Select `database/schema.sql` from this project and click **Import / Go**.
4. Verify all 7 tables are created: `admins`, `categories`, `channels`, `settings`, `activity_logs`, `stream_check_logs`, `login_attempts`.
   *(Alternatively, you can skip phpMyAdmin import and click "Initialize Database Schema" on `admin/setup.php` after uploading `.env`, because `setup.php` now imports directly into your existing InfinityFree database without requiring `CREATE DATABASE` privileges.)*

### Step 3: Upload the Project Files to `htdocs/`
1. Open **Online File Manager** (or connect via FTP using FileZilla) and navigate to your domain's `htdocs/` directory.
2. Upload the deployment ZIP (`raju-iptv-manager-deploy.zip`) and extract it into `htdocs/` (or upload the extracted files via FTP so `index.php`, `.htaccess`, `admin/`, `api/`, etc. sit directly inside `htdocs/`).
3. Confirm that **`.env`**, **`.git/`**, local logs, and local backups were **not** uploaded.

### Step 4: Create `.env` on InfinityFree
1. In `htdocs/`, copy `.env.example` to `.env`.
2. Edit `.env` and fill in your actual InfinityFree values:
   ```ini
   APP_NAME="Raju IPTV Manager"
   APP_ENV=production
   APP_DEBUG=false
   APP_TIMEZONE=Asia/Dhaka
   APP_URL=https://rajudemo.free.je

   DB_HOST=sqlXXX.infinityfree.com
   DB_PORT=3306
   DB_NAME=if0_XXXXXXXX_iptv
   DB_USER=if0_XXXXXXXX
   DB_PASS=your_actual_infinityfree_password
   DB_CHARSET=utf8mb4

   APP_KEY=generate-a-unique-random-64-character-hex-string
   SESSION_NAME=raju_iptv_session
   SESSION_LIFETIME=7200
   ```

### Step 5: Enable SSL & Create Your Production Admin Account
1. Enable a free SSL certificate for `rajudemo.free.je` in the InfinityFree Client Area (**Free SSL Certificates**).
2. Visit `https://rajudemo.free.je/admin/setup.php` in your browser.
3. Register your production administrator account. The setup wizard locks permanently afterward.
4. Sign in at `https://rajudemo.free.je/admin/login.php` and verify **Playlists & API** shows:
   - M3U: `https://rajudemo.free.je/api/playlist.php`
   - JSON: `https://rajudemo.free.je/api/channels.json.php`

---

## InfinityFree Hosting Limitations & Compatible Alternatives

InfinityFree is a free shared hosting platform with specific platform-level limits to keep in mind:

1. **Browser Anti-Bot JS Challenge (`aes.js` / `__test` cookie)**:
   - InfinityFree places a JavaScript security check in front of free subdomains (`*.free.je`, `*.epizy.com`, etc.). Web browsers pass it automatically, so the **Admin Panel, Live Preview, and browser downloads work normally**.
   - However, non-browser external clients (such as **VLC, TiviMate, Kodi, or `curl`**) may receive an HTML JS-challenge page instead of raw M3U/JSON when polling `https://rajudemo.free.je/api/playlist.php` directly.
   - **Compatible Alternatives**:
     - Use the **Download M3U** / **Download JSON** buttons in the Admin Panel from your browser and open the downloaded file in VLC/IPTV players.
     - Or, if you need direct automated M3U/JSON polling by external IPTV apps, host the app on a custom domain behind Cloudflare or standard PHP hosting that does not inject a JS anti-bot challenge.
2. **File Upload Limit (10 MB) & Execution Timeout (~30s)**:
   - In-app SQL restore enforces a 10 MB limit. For larger backups, use **phpMyAdmin** in InfinityFree Control Panel.
   - The Stream Checker UI checks channels sequentially via AJAX (`check_one`) specifically to stay well within InfinityFree's PHP execution time limit.
3. **Outbound Stream Checker Connections**:
   - Some free hosting servers restrict outbound connections on non-standard ports (ports other than 80/443). Standard HTTP/HTTPS streams on ports 80/443 are recommended.

---

## Security Notes

- Never commit `.env`, database credentials, playlist tokens, logs, or SQL backups to GitHub.
- `.htaccess` blocks direct web access to `.env`, `.git/`, `config/`, `database/`, `includes/`, `storage/`, and `.sql`/`.log`/`.zip` files.
- All SQL queries use PDO prepared statements; all HTML output is escaped via `htmlspecialchars()`.
