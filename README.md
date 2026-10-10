# File Integrity Multi-Site Verification Framework

A PHP monitor that detects unauthorised changes to website files and database tables across many sites, and sends a Telegram alert when something changes.

Each monitored site publishes SHA-256 hashes of the files it wants watched. A central monitor downloads those hashes on a schedule, compares them with a trusted baseline, and reports any mismatch, missing file or unreachable site.

![Dashboard](docs/dashboard.png)

## How it works

```
 Monitored site                         Monitor server
 ┌──────────────────────┐               ┌──────────────────────────────┐
 │ generate_hash.php    │  hash.txt     │ bin/monitor.php (cron)       │
 │  hashes files/tables │ ────────────► │  compares with the baseline  │
 │  writes hash.txt     │ ◄──────────── │  stored in MySQL             │
 └──────────────────────┘  regenerate   └──────────────┬───────────────┘
                                                       │ on mismatch
                                                       ▼
                                                Telegram alert
```

1. **Agent.** `agent/generate_hash.php` is copied to each site. It hashes the files and tables you list and writes `hash.txt`, one line per item: `filename => sha256 @ timestamp`.
2. **Baseline.** In the dashboard you add the site and click **Snapshot**. The current hashes are stored as the expected values.
3. **Monitor.** `bin/monitor.php` runs from cron. It downloads every site's `hash.txt` in parallel and compares each hash with the baseline.
4. **Alert.** Anything that does not match is sent to Telegram in one report.

## Features

- **SHA-256 verification** of files, and of database tables (each table is exported in id order and hashed)
- **Parallel checks** of all sites with `curl_multi`
- **Self-healing:** if a site's `hash.txt` is missing, empty or older than 3 hours, the monitor asks the site to regenerate it and checks again before raising an alert
- **Telegram alerts** for hash mismatches, missing files, unexpected entries and unreachable sites. Long reports are split, or sent as a file
- **Admin dashboard** to add sites, take baseline snapshots, pause or resume a site, and review stored hashes
- **Configuration in `.env`**, with no credentials in the code

## Tech stack

- PHP 7.4 or newer (tested on PHP 8.3) with the `pdo_mysql` and `curl` extensions
- MySQL or MariaDB (tested on MariaDB 10.11)
- [vlucas/phpdotenv](https://github.com/vlucas/phpdotenv) for configuration
- Bootstrap 3, jQuery, DataTables and Tabledit for the dashboard
- Telegram Bot API for alerts

## Project structure

```
├── agent/
│   └── generate_hash.php     # copied to each monitored site
├── bin/
│   ├── monitor.php           # the checker, run from cron
│   └── create_admin.php      # creates a dashboard login
├── admin/
│   ├── index.php             # login
│   ├── dashboard.php         # dashboard shell
│   ├── pages/                # Websites and File Hashes screens
│   ├── actions/              # AJAX endpoints (login required)
│   └── includes/             # session/auth helper and layout
├── database/schema.sql       # tables
├── includes/db.php           # database connection
└── .env.example              # configuration template
```

## Installation

### 1. Set up the monitor server

```bash
git clone https://github.com/Ufoeze-Prince/File-Integrity-Multi-Site-Verification-Framework.git
cd File-Integrity-Multi-Site-Verification-Framework
composer install
cp .env.example .env
```

Fill in `.env` with your database details and Telegram bot token, then create the tables and an admin login:

```bash
mysql -u YOUR_USER -p YOUR_DATABASE < database/schema.sql
php bin/create_admin.php you@example.com
```

Point your web server at the project folder and open `/admin`.

### 2. Add a site

1. Copy `agent/generate_hash.php` to the website you want to monitor.
2. Edit the `CONFIG` block at the top of the file and list the files (and, optionally, database tables) to watch.
3. Open the script once in the browser. It should print the hashes and create `hash.txt` beside it.
4. In the dashboard, click **Add New Website** and enter the site's URL and the full URL of its `generate_hash.php`.
5. Click **Snapshot** on the new row to store the baseline.

Take a new snapshot whenever you deploy a legitimate change to a watched file.

### 3. Schedule the monitor

```cron
0 * * * * php /path/to/bin/monitor.php
```

The monitor refreshes a site's `hash.txt` once it is more than 3 hours old. For faster detection, call the site's `generate_hash.php` from that site's own cron as well.

## Example alert

```
[Example Shop]
Errors:
🔥 HASH MISMATCH:
index.php
Expected: 1d662062a2a6...
Actual:   ff568e0c6c80...
```

## Security notes

- Admin passwords are stored with `password_hash()`. The dashboard actions require a logged-in session and use prepared statements.
- `bin/` scripts refuse to run from the browser, and `.htaccess` blocks direct access to `.env`, `vendor/`, `bin/`, `database/` and include folders. On Nginx, add equivalent rules.
- `.env` is ignored by Git. Never commit it.

## Limitations

- The agent runs on the site it protects. An attacker with full control of that site could change the agent so it reports the old hashes. This tool detects tampering by someone who has not noticed or disabled the agent; it does not replace server-level protection.
- `hash.txt` and `generate_hash.php` are public URLs. They reveal the names and hashes of watched files, but not their contents.
- Files are identified by file name only, so two watched files with the same name in different folders on one site would clash.
- Only the files you list are watched. A new file added to the site is not detected.

## Third-party code

The dashboard includes local copies of Bootstrap 3 (MIT), jQuery (MIT), Font Awesome 4 (SIL OFL / MIT) and the SB Admin theme (Apache 2.0). Their licence headers are kept in the files.

## Author

**Ufoeze Prince** — [GitHub](https://github.com/Ufoeze-Prince)
