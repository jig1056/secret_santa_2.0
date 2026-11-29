# Secret Santa 2.0

A private, self-hosted web app for managing a family or group Secret Santa gift exchange. Built with PHP 8.5, MySQL 8.0, and PHPMailer. Features user management, wish lists, automated Santa matching, email notifications, and an admin dashboard.

---

## Features

- **User roles** — Admin, Secret Santa participant, Wishlist Only (kids), Wishlist Gifter (parents)
- **Wish lists** — Users build and manage their own gift lists with links, notes, and budget hints
- **Santa matching** — Admin triggers randomized matching with configurable exclusion rules
- **Email notifications** — Transactional emails via Gmail SMTP (PHPMailer); Message Center for custom bulk emails with template placeholders
- **Christmas list sharing** — Email a formatted gift list to a gifter
- **Admin dashboard** — User management, config settings, message center, database backup
- **Secrets management** — All credentials pulled from a self-hosted [Infisical](https://infisical.com) instance at runtime; nothing hardcoded

---

## Requirements

- PHP 8.1+ with extensions: `pdo_mysql`, `curl`, `mbstring`, `openssl`
- MySQL 8.0+
- Composer
- A Gmail account with an [App Password](https://support.google.com/accounts/answer/185833) for SMTP
- A self-hosted [Infisical](https://infisical.com) instance (for secrets management)
- A web server — nginx or Apache

---

## Project Structure

```
secret_santa_2.0/
├── scripts/
│   └── promote_to_prd.sh      # Copy the tested dev site to prd on the server
├── manconfig/
│   └── infisical.php          # Infisical secret fetcher (shared config — lives outside web root)
├── sql/
│   ├── demo_data/
│   │   └── create_and_load_demo_database.sql  # ← Start here: full schema + demo data
├── www/secret_santa_2.0/dev/
│   ├── index.php              # Login page
│   ├── forgot_password.php
│   ├── reset_password.php
│   ├── includes/
│   │   ├── config.php         # Loads env file + Infisical secrets, defines constants
│   │   ├── db.php             # PDO singleton — call getDB()
│   │   ├── auth.php           # Session management, login, password reset
│   │   ├── mailer.php         # PHPMailer wrapper + email templates
│   │   ├── helpers.php        # Utility functions (h(), redirect(), getUserPref(), etc.)
│   │   ├── header.php
│   │   └── footer.php
│   ├── pages/
│   │   ├── home.php           # Dashboard / landing page after login
│   │   ├── gift_list.php      # User's own wish list
│   │   ├── giftee_list.php    # View your assigned giftee's wish list
│   │   ├── wishlists.php      # Email a formatted gift list
│   │   ├── profile.php        # Edit profile
│   │   └── set_pref.php       # AJAX endpoint for user preferences
│   ├── admin/
│   │   ├── dashboard.php      # Admin overview
│   │   ├── users.php          # User management (add, edit, roles)
│   │   ├── messages.php       # Message Center — template editor + bulk sender
│   │   ├── generate.php       # Run Santa matching
│   │   ├── config_admin.php   # App config settings (deadlines, URLs, etc.)
│   │   └── backup.php         # Download SQL backup
│   └── assets/
│       ├── css/style.css
│       └── js/app.js
└── .gitignore
```

---

## Setup

### 1. Clone the repo

```bash
git clone https://github.com/your-username/secret_santa_2.0.git
cd secret_santa_2.0
```

### 2. Set up Infisical

This app pulls all secrets (DB credentials, Gmail password, Twilio keys) from a self-hosted Infisical instance using Universal Auth.

1. Create a project in Infisical and add the following secrets:

| Key | Description |
|---|---|
| `HLDEV_MYSQL_DB_USER` | MySQL user for this environment's database |
| `HLDEV_MYSQL_DB_PWD` | MySQL password for this environment's database |
| `SS_GMAIL_MAILER_PASSWORD` | Gmail App Password for sending email |
| `SS_TWILIO_ACCOUNT_SID` | Twilio Account SID (optional, for SMS) |
| `SS_TWILIO_AUTH_TOKEN` | Twilio Auth Token (optional, for SMS) |
| `SS_TWILIO_FROM_NUMBER` | Twilio From Number (optional, for SMS) |

   Add the same keys to both the `dev` and `prod` Infisical environments, each with that environment's values. The app picks the environment from `APP_ENV`: `dev` → `dev`, `prd` → `prod`. To use a different slug, set `INFISICAL_ENV=<slug>` in `secret_santa_env.conf`.

2. Create a Machine Identity with Universal Auth (give it read access to both environments) and note the **Client ID** and **Client Secret**.

3. Create the Infisical env file at `/config/manconfig/.env_infisical` (outside the web root):

```ini
INFISICAL_HOST=https://your-infisical-host.com
INFISICAL_CLIENT_ID=your-client-id
INFISICAL_CLIENT_SECRET=your-client-secret
INFISICAL_PROJECT_ID=your-project-id
INFISICAL_ENVIRONMENT=dev
INFISICAL_SECRET_PATH=/
```

> `INFISICAL_ENVIRONMENT` is only the default. Secret Santa overrides it per site based on `APP_ENV` (see above).

> The `manconfig/infisical.php` helper reads this file and fetches secrets on each session. It is deployed to `/config/manconfig/` on the server so it can be shared across multiple apps.

### 3. Create the env file for the app

Create `www/secret_santa_2.0/dev/secret_santa_env.conf` (this file is gitignored):

```ini
APP_ENV=dev
APP_URL=https://your-dev-domain.com
DB_HOST=your-db-host
DB_PORT=3306
DB_NAME=HLDEV
```

For production, deploy a matching file with `APP_ENV=prd`, `APP_URL`, and the prod database details.

### 4. Set up the database

For a fresh install, load the demo data file — it creates all tables and populates them with realistic sample users, gifts, matches, and messages so you can explore the app immediately:

```bash
mysql -u root -p YOUR_DATABASE < sql/demo_data/create_and_load_demo_database.sql
```

All demo accounts use the password **`changeme`**. Log in as `alice@example.com` for admin access.

| User | Email | Role |
|---|---|---|
| Alice Anderson | alice@example.com | Admin + Secret Santa |
| Bob Baker | bob@example.com | Secret Santa |
| Carol Chen | carol@example.com | Secret Santa |
| David Davis | david@example.com | Secret Santa |
| Emma Evans | emma@example.com | Secret Santa |
| Frank Foster | frank@example.com | Secret Santa |
| Grace Kim | grace@example.com | Wishlist Only (kid) |
| Henry Kim | henry@example.com | Wishlist Only (kid) |
| Isabel Garcia | isabel@example.com | Wishlist Gifter (parent) |


### 5. Configure nginx (or Apache)

Point your server root to `www/secret_santa_2.0/dev/` and ensure PHP is enabled.

> **Important:** the web root contains files that must never be served to browsers — `secret_santa_env.conf` (DB host/name), `vendor/` (Composer libraries) and `includes/` (internal PHP). A default nginx config will happily serve them. The lockdown blocks below return `403` for these; keep them above `location /`.

```nginx
server {
    listen 443 ssl;
    server_name your-dev-domain.com;

    root /path/to/www/secret_santa_2.0/dev;
    index index.php;

    # ── Lockdown: never serve private files ──
    # Allow ACME/Let's Encrypt challenges (must come before the dot-file block)
    location ^~ /.well-known/ { allow all; }

    # Hidden files (.git, .env, etc.)
    location ~ /\. { deny all; }

    # Config, docs, data and dependency files (e.g. secret_santa_env.conf)
    location ~* \.(conf|md|sql|json|lock|log|ini|bak)$ { deny all; }

    # Composer libraries and include files — only pages/ and admin/ are entry points
    location ^~ /vendor/   { deny all; }
    location ^~ /includes/ { deny all; }

    # ── Normal handling ──
    location / {
        try_files $uri $uri/ =404;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

Test and reload nginx, then confirm the lockdown — this should print `403`:

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://your-dev-domain.com/secret_santa_env.conf
```

**Production gets its own server block.** Copy the block above into a second file (e.g. `secretsanta-prd.conf`) and change only `server_name` (your prod domain) and `root` (`.../secret_santa_2.0/prd`). nginx picks the site by matching the requested domain to `server_name` — without a matching block, the prod domain falls through to the server's default site. If a reverse proxy (e.g. Nginx Proxy Manager) sits in front, both domains can point at the same nginx; the proxy handles the TLS certificates.

If the same web server also has a default/catch-all site whose root contains this app's folder, block the app's path there too (e.g. `location ^~ /secret_santa_2.0/ { return 404; }`), or requests for other host names can reach the files without the lockdown.

If you use Apache instead, deny the same paths (`secret_santa_env.conf`, `vendor/`, `includes/`, dot-files) with `<FilesMatch>` / `<DirectoryMatch>` rules.

### 6. First login

Log in as `alice@example.com` with password `changeme` — she has full admin access. Go to **Profile** and update her email and password to your own before doing anything else.

---

## User Roles

| Role | Description |
|---|---|
| **Admin** | Full access — users, messaging, matching, settings |
| **Secret Santa** | Participates in the gift draw; can view their giftee's wish list after matching |
| **Wishlist Only** | Builds a wish list but is not included in the draw (e.g. kids) |
| **Wishlist Gifter** | Views and purchases from assigned Wishlist Only users (e.g. parents) |

Users can hold multiple roles (e.g. Admin + Secret Santa).

---

## Email Template Placeholders

When composing messages in the Message Center, these placeholders are replaced per recipient:

| Placeholder | Value |
|---|---|
| `{FIRST_NAME}` | Recipient's first name |
| `{LAST_NAME}` | Recipient's last name |
| `{YEAR}` | Current Christmas year |
| `{DATE_GIFT_DEADLINE}` | Gift deadline from app config |
| `{DATE_SANTA_MATCH}` | Match reveal date from app config |
| `{PASSWORD_RESET_LINK}` | One-time password link, unique per recipient (welcome or reset — chosen when sending) |
| `{LINK_EXPIRY}` | How long that link is valid, e.g. "7 days" |
| `{RESET_EXPIRY_MINS}` | Link expiry in minutes |
| `{WEB_SITE_URL}` | App URL (from `APP_URL` env variable) |

---

## Deployment

Deployment uses a `deploy` shell function (defined in the maintainer's zsh config, not in this repo) that commits changes and rsyncs the project to the server. **Run it from the project root** — it reads `.rsync-config.json` and `.rsync-exclude` from the current directory.

### Commit + deploy in one step

```bash
deploy -u "Commit subject" "Optional commit body"
```

This shows `git status` and the diff, runs `git add -A` and `git commit`, then syncs to the server with no prompts.

### Interactive deploy

```bash
deploy
```

Shows the pending changes, asks whether to commit (and prompts for a message), shows a dry run of what will sync, and asks for confirmation before syncing.

### Promote dev to production

`deploy` only updates the dev site. Once a change is tested on dev, copy it to prd on the server:

```bash
scripts/promote_to_prd.sh            # shows a preview, then asks before copying
scripts/promote_to_prd.sh --dry-run  # preview only
scripts/promote_to_prd.sh --verbose  # preview also lists every vendor/ file
```

The script rsyncs the server's `dev/` folder to `prd/` (with `--delete`, so prd mirrors dev exactly). It never copies or deletes `secret_santa_env.conf`, so each environment keeps its own settings. If a release includes a database migration, run it on the prod database **before** promoting.

Keep the local `www/secret_santa_2.0/prd/` folder empty — anything in it would be pushed by `deploy`.

### Notes

- `deploy` does **not** push to GitHub — run `git push` afterwards.
- The sync does **not** delete files on the server that were removed locally; remove those by hand.
- `.rsync-config.json` (gitignored) supplies the target:

  ```json
  {
      "user": "your-ssh-user",
      "host": "your-server",
      "remote_path": "/path/on/server/"
  }
  ```

- `.rsync-exclude` lists files that are never synced (git metadata, secrets, docs, SQL, etc.).

Without the `deploy` function, the equivalent sync is:

```bash
rsync -rtz --itemize-changes --exclude-from=.rsync-exclude ./ user@server:/path/on/server/
```

---

## Security Notes

- All secrets are managed by Infisical — no credentials are hardcoded or committed to the repo
- The `secret_santa_env.conf` file is gitignored and must be deployed manually — it sits in the web root, so the web server must be configured to block it (see step 5)
- Database backups (downloadable from the admin panel) contain real user data — store them securely and never commit them
- The git history may contain old rotated credentials if the repo was previously private; run `git filter-repo` to scrub before making it public
- `display_errors` is automatically disabled in production (`APP_ENV=prd`)

---

## License

MIT — free to use and adapt for personal or family use.
