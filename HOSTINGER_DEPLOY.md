# Hostinger Shared & Cloud Hosting Deployment Guide (SocialHubPost)

This repository is pre-bundled with production `vendor/` dependencies, compiled `public/build/` Vite assets, root `.htaccess` security/routing, `public/.user.ini` upload limits (`128M`), reverse-proxy HTTPS handling, and shared-hosting cron queue execution.

## 1. Create MySQL Database in Hostinger hPanel
1. Open **hPanel -> Databases -> Management**.
2. Create a new MySQL database, username, and strong password.
3. Note `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` (Host is usually `127.0.0.1` or `localhost`).

## 2. Upload or Connect Git in Hostinger
- **Option A (Hostinger Git Auto-Deploy):**
  - Open **hPanel -> Advanced -> Git** and connect your repository (`main` branch).
  - Leave install path as `public_html` (the root `.htaccess` automatically routes requests into `public/` and blocks access to `.env`, `storage/`, `vendor/`, etc.).
  - *(Business/Cloud plans)* You may optionally point **Document Root** directly to `public_html/public`. Both work seamlessly.
- **Option B (ZIP Upload via File Manager):**
  - Zip everything except `.git` and `node_modules/`, upload to `domains/yourdomain.com/public_html`, and extract directly there.

## 3. Configure Production `.env`
Edit `.env` inside `public_html/.env`:
```env
APP_NAME="SocialHubPost"
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false
APP_TIMEZONE=Asia/Kolkata
APP_URL=https://socialhubpost.com
CRON_SECRET=replace_with_random_32_char_secret

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_hostinger_db
DB_USERNAME=your_hostinger_user
DB_PASSWORD=your_hostinger_pass

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your_gmail@gmail.com
MAIL_PASSWORD="your_16_char_app_password"
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="your_gmail@gmail.com"
MAIL_FROM_NAME="SocialHubPost"

META_APP_ID=...
META_APP_SECRET=...
META_REDIRECT_URI="https://socialhubpost.com/oauth/callback/facebook"
```

> **Important for Git users:** Because `.env` was tracked historically in git, run `git update-index --skip-worktree .env` in Hostinger SSH (or edit `.env` after `git pull`) so pulls do not overwrite production credentials.

## 4. Run Initial Deployment Commands (Hostinger SSH)
Open **hPanel -> Advanced -> SSH Access**, `cd` into your project folder (`cd ~/domains/socialhubpost.com/public_html`), and run:
```bash
bash deploy-hostinger.sh
```
*(Or manually run `php artisan migrate --force`, `php artisan storage:link`, and `php artisan optimize`.)*

## 5. Enable 1-Minute Cron Job (Required for Scheduled Posts & Queues)
Because shared/cloud hosting does not run long-lived Supervisor workers, configure **one** Hostinger Cron Job (**hPanel -> Advanced -> Cron Jobs**, set to **Every Minute `* * * * *`**):

- **Recommended (PHP CLI — replace PHP path/folder with your hPanel path):**
  ```bash
  cd ~/domains/socialhubpost.com/public_html && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
  ```
- **Alternative (HTTP Cron if SSH/CLI cron is unavailable):**
  ```
  https://socialhubpost.com/cron/run?token=YOUR_CRON_SECRET
  ```
  `schedule:run` and `/cron/run` both process the `publishing` and `default` queues every minute using `--stop-when-empty`.

## 6. Post-Deploy Smoke Checks
- Health endpoint: `https://yourdomain.com/up` -> HTTP `200`
- Public homepage: `https://yourdomain.com/` -> SocialHubPost landing page
- `.env` protection check: `https://yourdomain.com/.env` -> HTTP `403 Forbidden`
- Legal & Meta deletion pages: `/privacy-policy`, `/terms`, `/data-deletion`

