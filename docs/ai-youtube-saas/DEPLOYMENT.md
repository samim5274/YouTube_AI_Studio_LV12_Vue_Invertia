# Deployment

Tested here with PHP 8.4, MySQL 8.4, Redis, Node 24 and FFmpeg 7. The examples assume Ubuntu and the folder `/var/www/studio`.

## 1. Server

```bash
sudo apt install php8.4-{fpm,cli,mysql,mbstring,xml,curl,zip,bcmath,intl,gd} mysql-server redis-server supervisor nginx ffmpeg fonts-noto-core
ffmpeg -hide_banner -filters | grep -E ' subtitles | loudnorm | zoompan '
```

All three filters must be listed. Use the current release of Composer 2 and Node 24.

## 2. Application

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate   # first time only
php artisan migrate --force
php artisan db:seed --class=PlatformSeeder --force
php artisan optimize
```

Never run `migrate:fresh` or `db:wipe` on a server with data. Keep `APP_KEY` safe: without it, stored provider keys and YouTube tokens cannot be read.

After registering your own account, run `php artisan admin:promote you@example.com`.

## 3. Environment

| Variable | Production value |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL` | Your `https://` address |
| `DB_*` | A MySQL user limited to this database |
| `QUEUE_CONNECTION`, `CACHE_STORE` | `redis` |
| `REDIS_CLIENT` | `predis`, or `phpredis` if that PHP extension is installed |
| `SESSION_DRIVER` | `database`. The Security page reads sessions from there |
| `SESSION_SECURE_COOKIE` | `true` |
| `MAIL_*` | A real mail service. Sign-up needs confirmation mail |
| `MEDIA_DISK` | `s3`, or `local` for a single server |
| `TRUSTED_PROXIES` | Your load balancer's address, if there is one |

`.env.example` lists the rest.

## 4. Queues and Horizon

```ini
; /etc/supervisor/conf.d/studio.conf
[program:studio-horizon]
command=php /var/www/studio/artisan horizon
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3700
redirect_stderr=true
stdout_logfile=/var/www/studio/storage/logs/horizon.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
```

`stopwaitsecs` is longer than the longest render, so an update does not cut a video short. After each release run `php artisan horizon:terminate`.

Queue `retry_after` is 3900 seconds, longer than any job. Do not lower it, or a long render could start twice.

### Separate render server

Install the same code and `.env` on both servers, sharing MySQL, Redis and object storage. `MEDIA_DISK=s3` is required.

| Server | Setting |
|---|---|
| Web and light work | `HORIZON_ROLE=app` |
| Rendering | `HORIZON_ROLE=render`, `RENDER_WORKERS=2` |

Start with one render worker for every 4 CPU cores and adjust to the load you see.

## 5. Scheduler

```cron
* * * * * cd /var/www/studio && php artisan schedule:run >> /dev/null 2>&1
```

## 6. Web server and SSL

Point Nginx at `public/`, send PHP to PHP-FPM, and get a certificate with `certbot --nginx`. Google sign-in and payment notifications need HTTPS. Leave `/mcp` uncached, and make sure the proxy passes on the `Authorization` header.

## 7. Object storage

Create a **private** bucket and set the `AWS_*` variables. Set `AWS_ENDPOINT` for other S3-compatible services. Files are served through the application after an access check, so the bucket needs no public access.

## 8. YouTube

1. In Google Cloud, enable **YouTube Data API v3** and **YouTube Analytics API**.
2. Create an OAuth client of type *Web application*.
3. Add the redirect address `{APP_URL}/channels/callback`.
4. Set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.
5. Add test users, or submit the consent screen for verification.

**Before launch:** YouTube keeps uploads from new API projects private until the project passes Google's compliance audit. The studio detects this and reports "Kept private by YouTube"; it does not claim the video is public. Apply early.

Check the upload quota of your project in the Google console. The documentation read on 2026-12-28 gave 100 uploads a day by default, shared by **all** customers. Older pages describe a different cost.

## 9. Backup and recovery

| What | How |
|---|---|
| MySQL | Daily `mysqldump --single-transaction`, plus binary logs. Store it off the server |
| Object storage | Turn on versioning |
| `.env`, above all `APP_KEY` | In a password manager or secret store |

To recover: restore `.env`, the database and storage, run `php artisan migrate --force`, then start Horizon. Unfinished steps are queued again within a few hours. Before restarting publishing, check videos that were uploading when the backup was made: YouTube may already have them.

Practise a restore before you launch.

## 10. Monitoring and logs

- `/up` answers when the application runs.
- `/admin` shows database, Redis, FFmpeg, disk space, provider health and failed jobs.
- `/horizon` shows queues. Only Super Admins can open it.
- Set `LOG_CHANNEL=daily` and `LOG_DAILY_DAYS=14`. Use `logrotate` for `horizon.log`.

Set up outside alerts for `/up`, for free disk space, and for Horizon stopping (`php artisan horizon:status`).
