# Raju IPTV Manager

A complete, self-hosted, full-stack personal IPTV management platform built with **PHP 8+**, **MySQL / MariaDB**, **Bootstrap 5**, and **HLS.js**.

Manage your authorized IPTV channels, categories, live HLS previews, stream availability checks, dynamic M3U playlists, JSON API feeds, settings, and SQL backups from a clean dark admin dashboard.

---

## Key Features

- **Modern Dark Admin Dashboard**: Live database KPIs (Total, Active, Inactive channels, Online/Offline streams, Categories), recently added channels, and recent administrative activity logs. Fully responsive for desktop, tablet, and mobile.
- **Secure Admin Authentication**: `password_hash()` / `password_verify()`, HttpOnly/SameSite sessions, session ID regeneration on login, CSRF tokens on all forms/AJAX calls, database-backed login rate limiting, and a self-locking first-admin setup wizard (`admin/setup.php`).
- **Full Channel Management (CRUD)**: Add, edit, delete (with confirmation), search, filter by category/active/stream status, sort, paginate, toggle active status inline, and run bulk activate/deactivate/delete operations.
- **Category Management**: Create, edit, sort, and safely delete categories with mandatory reassignment/uncategorization/removal confirmation when a category contains channels.
- **Live Channel Preview (HLS.js)**: Dedicated responsive player with HLS.js + native HLS fallback, play/pause, volume/mute, fullscreen, loading overlay, diagnostic error messages, retry button, admin-only stream URL copy, and automatic playback verification tracking.
- **SSRF-Protected Stream Checker**: Checks individual channels or all active channels with strict SSRF protection (blocks localhost, `.local`/`.internal`, private/loopback/reserved IPv4/IPv6 ranges, DNS rebinding, and unsafe redirects), bounded 64 KB response reads, configurable timeouts, and check history logs. Clearly distinguishes **URL Reachable**, **HLS Manifest (`#EXTM3U`) Accessible**, and **Video Playback Verified**.
- **Dynamic M3U & JSON API Generators**: Both `/api/playlist.php` and `/api/channels.json.php` read directly from MySQL in real time (no manual regeneration), exclude inactive channels, support optional `?category=` filtering, and support optional secret access token protection.
- **Settings, Backup & Restore**: Configurable app name, defaults, timeouts, pagination, playlist token, admin password change, plus pure-PHP PDO SQL backup generation, private storage (`storage/backups/`), authenticated download, and password + `RESTORE`-phrase confirmed restore.

---

## Project Structure

```text
raju-iptv-manager/
├── admin/                  # Authenticated admin panel pages
│   ├── setup.php           # Self-locking first-admin setup wizard
│   ├── login.php           # Admin sign-in
│   ├── logout.php          # CSRF-protected POST sign-out
│   ├── dashboard.php       # Live KPI dashboard
│   ├── channels.php        # Channel list, filters, search, bulk actions
│   ├── add-channel.php     # Create channel
│   ├── edit-channel.php    # Edit channel
│   ├── categories.php      # Category CRUD & safe deletion
│   ├── preview.php         # HLS.js live video preview
│   ├── stream-checker.php  # Stream health checker & history
│   ├── playlists.php       # M3U / JSON URLs, downloads, token management
│   ├── settings.php        # App settings & password change
│   └── backup.php          # SQL backup & restore
├── api/
│   ├── playlist.php        # Dynamic M3U playlist endpoint
│   ├── channels.json.php   # Dynamic JSON API endpoint
│   ├── channels.php        # Admin AJAX endpoint (toggle active, playback verify)
│   └── stream-check.php    # Admin AJAX SSRF-safe stream checker
├── assets/
│   ├── css/style.css       # Dark theme stylesheet
│   ├── js/app.js           # Shared admin JS
│   ├── js/player.js        # HLS.js preview controller
│   └── images/default-logo.svg
├── config/
│   ├── app.php             # Env loader, base URL, error handling
│   └── database.php        # PDO MySQL connection
├── database/
│   └── schema.sql          # MySQL / MariaDB UTF-8mb4 schema
├── includes/               # Auth, security, helpers, shared layout
├── storage/
│   ├── logs/               # Private app/PHP logs (.htaccess protected)
│   └── backups/            # Private SQL backups (.htaccess protected)
├── .env.example            # Safe environment template
├── .gitignore              # Excludes .env, logs, backups, secrets
├── .htaccess               # Apache security rules & headers
└── index.php               # Entry router
```

---

## Local Setup (XAMPP)

1. Place the project folder at `C:\xampp\htdocs\raju-iptv-manager`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Copy `.env.example` to `.env` and update your database credentials:
   ```ini
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=raju_iptv_manager
   DB_USER=root
   DB_PASS=
   ```
4. Open `http://localhost/raju-iptv-manager/` in your browser:
   - If the database is not yet initialized, the **Initial Setup Wizard** (`admin/setup.php`) will import `database/schema.sql` and let you create your first administrator account.
   - Once created, `admin/setup.php` locks automatically.
   - Alternatively, import `database/schema.sql` manually in phpMyAdmin into database `raju_iptv_manager`.

---

## Playlist Endpoints

- **M3U Playlist**: `/api/playlist.php` (optional `&category=<slug>`, `&download=1`, `&token=<secret>`)
- **JSON API**: `/api/channels.json.php` (optional `&category=<slug>`, `&download=1`, `&token=<secret>`)

When token protection is enabled in **Playlists & API** or **Settings**, requests without a valid `?token=...` (or `X-Playlist-Token` header) receive HTTP `401 Unauthorized`.

---

## Deploying to PHP Hosting (cPanel / Shared Hosting / VPS)

> **Note:** GitHub Pages only serves static files and cannot run PHP or MySQL. Deploy to your PHP 8+ / MySQL hosting account.

1. **Create a MySQL Database & User** in your hosting control panel (e.g., cPanel MySQL Databases).
2. **Import `database/schema.sql`** via phpMyAdmin into the new database.
3. **Upload Project Files** to `public_html/` (or a subdirectory such as `public_html/iptv/`) — **do not upload your local `.env` or `storage/backups/*.sql`**.
4. **Create Production `.env`** on the server (based on `.env.example`):
   - Set `APP_ENV=production` and `APP_DEBUG=false`.
   - Set `APP_URL=https://yourdomain.com` (or leave blank for auto-detection).
   - Set a fresh random 64-character `APP_KEY`.
   - Set your production `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`.
5. **Verify Permissions & HTTPS**:
   - Ensure `storage/logs/` and `storage/backups/` are writable by PHP (e.g., `750` or `755`) and `.htaccess` is active so `.env`, `config/`, `database/`, and `storage/` are blocked from public access.
   - Enable SSL/HTTPS on your domain (sessions automatically set the `Secure` cookie flag and `HSTS` header over HTTPS).
6. **Complete First-Admin Setup**: Visit `https://yourdomain.com/admin/setup.php` once to register your production admin account (it locks immediately after).

---

## Security Notes

- Never commit `.env`, database credentials, playlist tokens, logs, or SQL backups to GitHub.
- Only add authorized stream URLs that you have the right to access.
- All database queries use PDO prepared statements; all HTML output is escaped via `htmlspecialchars()`.
