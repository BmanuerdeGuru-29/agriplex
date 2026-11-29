# Deploying Agriplex

This guide sets up Agriplex on one Ubuntu 24.04 server with nginx, PHP-FPM 8.2,
MariaDB and the Python AI service. A small VPS (2 vCPU, 4 GB RAM, 40 GB disk)
handles the early stages comfortably. The ready-made files are in `deploy/`.

> Before you take real payments, read the regulatory note in the README:
> holding buyers' money may need authorisation from the Reserve Bank of Zimbabwe.

## 1. Server and packages

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mariadb-server certbot python3-certbot-nginx python3-venv git unzip rclone \
    php8.2-fpm php8.2-mysql php8.2-gd php8.2-mbstring php8.2-curl php8.2-xml php8.2-exif
sudo adduser --system --group --home /var/www/agriplex agriplex
sudo mkdir -p /var/log/agriplex /var/lib/agriplex/sessions /etc/agriplex /var/backups/agriplex
sudo chown agriplex:agriplex /var/log/agriplex /var/lib/agriplex/sessions /var/backups/agriplex
```

Ubuntu 24.04 ships PHP 8.3; that works too. Replace `8.2` with `8.3` in the
package names and in `deploy/php-fpm-pool.conf` and `deploy/nginx.conf`.

Turn on the firewall, leaving only SSH and the web ports open:

```bash
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

## 2. Code

```bash
sudo -u agriplex git clone https://github.com/<your-account>/agriplex.git /var/www/agriplex
cd /var/www/agriplex
sudo -u agriplex python3 -m venv .venv
sudo -u agriplex .venv/bin/pip install -r ai/requirements.txt   # add "anthropic" for Claude vision
sudo chown -R agriplex:agriplex storage public/uploads
```

## 3. Database

```bash
sudo mysql_secure_installation
sudo mysql -e "CREATE DATABASE agriplex CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
               CREATE USER 'agriplex'@'localhost' IDENTIFIED BY '<a long random password>';
               GRANT ALL ON agriplex.* TO 'agriplex'@'localhost';"
```

## 4. Settings

1. Copy `deploy/env.conf.example` to `/etc/agriplex/env.conf` and fill it in.
   Generate the app key with `php -r "echo bin2hex(random_bytes(32));"` and keep
   it safe: changing it means every admin must set up two-factor login again.
2. Make the same settings available to cron and systemd as `KEY=value` lines:
   ```bash
   sudo sed -n 's/^env\[\(.*\)\] = \(.*\)$/\1=\2/p' /etc/agriplex/env.conf | sudo tee /etc/agriplex/agriplex.env >/dev/null
   sudo chmod 600 /etc/agriplex/env.conf /etc/agriplex/agriplex.env
   ```
   Add `ANTHROPIC_API_KEY=...` to `agriplex.env` if you use Claude vision.
3. Install the tables (first time only), as the app user with the settings loaded:
   ```bash
   sudo -u agriplex bash -c 'set -a; . /etc/agriplex/agriplex.env; php database/install.php'
   ```
   Do not use `--demo` in production: it creates accounts with a published password.

With `AGRIPLEX_ENV=production`, Agriplex refuses to start while any setting is
still a development default (see "Running in production" in the README). If the
site shows a 503 page, check `/var/log/agriplex/php-error.log`.

## 5. Web server and TLS

```bash
sudo cp deploy/php-fpm-pool.conf /etc/php/8.2/fpm/pool.d/agriplex.conf
sudo rm /etc/php/8.2/fpm/pool.d/www.conf          # unless other sites use it
sudo systemctl restart php8.2-fpm
sudo cp deploy/nginx.conf /etc/nginx/sites-available/agriplex   # edit the domain first
sudo ln -s /etc/nginx/sites-available/agriplex /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo certbot --nginx -d agriplex.example.co.zw
sudo nginx -t && sudo systemctl reload nginx
```

## 6. Background jobs

```bash
sudo cp deploy/agriplex-ai.service deploy/agriplex-worker.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now agriplex-ai agriplex-worker
sudo crontab -u agriplex deploy/crontab
```

| Job | When | Does |
|---|---|---|
| `agriplex-ai` (service) | always | AI photo grading and crop doctor |
| `agriplex-worker` (service) | always | Sends queued photos to the AI service |
| `cron/send_messages.php` | every minute | Sends SMS and WhatsApp alerts |
| `cron/auto_confirm.php` | every 15 minutes | Releases undisputed payments, sends payment reminders, cancels unpaid orders |
| `cron/daily.php` | daily 02:30 | Plan reminders, clean-up of old records and personal data |
| `deploy/backup.sh` | daily 03:00 | Database and photo backup |

## 7. Backups

`deploy/backup.sh` writes a compressed database dump and a photo archive to
`/var/backups/agriplex` and keeps 14 days. **Copy them off the server:** set up
an rclone remote (for example Backblaze B2 or Google Drive, `rclone config`) and
add `RCLONE_REMOTE=<remote>:<folder>` to `agriplex.env`.

Test a restore at least once, on another machine:

```bash
gunzip -c agriplex-2026-01-01-0300.sql.gz | mysql -u root agriplex
tar -xzf agriplex-2026-01-01-0300-files.tar.gz -C /var/www/agriplex
```

## 8. Monitoring

- **Uptime:** point a free monitor (UptimeRobot, Better Stack) at
  `https://<site>/health.php`. It returns HTTP 200 when the database answers,
  every scheduled job has run on time, the message and AI queues are moving,
  no payout has waited more than 3 days, and there is over 1 GB of disk space.
  Otherwise it returns 503. Open `https://<site>/health.php?key=<AGRIPLEX_HEALTH_KEY>`
  to see which check failed.
- **Errors:** uncaught errors are logged to `storage/logs/errors-YYYY-MM-DD.log`
  with a reference that the visitor also sees, so support can find the entry.
  Set `AGRIPLEX_ALERT_WEBHOOK` to a Slack or Microsoft Teams incoming-webhook
  URL to be alerted (at most once every 10 minutes).
- **Logs:** `/var/log/agriplex/` (PHP errors, cron, backups), and
  `journalctl -u agriplex-ai -u agriplex-worker`.

## 9. Feature phones (optional)

- **SMS keywords:** in Twilio, set your number's "A message comes in" webhook to
  `https://<site>/webhooks/sms.php` (HTTP POST). Requests are checked against
  `AGRIPLEX_TWILIO_TOKEN`.
- **USSD:** register a USSD code with a gateway that supports Zimbabwean
  networks and uses the common `sessionId / phoneNumber / text` format (for
  example Africa's Talking, or an aggregator with Econet, NetOne and Telecel).
  Set the callback to `https://<site>/ussd.php?key=<AGRIPLEX_USSD_SECRET>`.

## 10. Updating

```bash
cd /var/www/agriplex
sudo -u agriplex deploy/backup.sh            # with the settings loaded, as in the crontab
sudo -u agriplex git pull
sudo -u agriplex bash -c 'set -a; . /etc/agriplex/agriplex.env; php database/migrate.php'
sudo systemctl reload php8.2-fpm && sudo systemctl restart agriplex-worker agriplex-ai
```

If `public/sw.js` changed in a way that needs every phone to drop its saved
pages, change `VERSION` at the top of that file.
