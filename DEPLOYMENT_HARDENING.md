# Eventia Deployment Hardening

## Deployment Posture

The current target is a local demo-ready Windows/Laragon setup with production-safe templates. For a real server, terminate HTTPS at Apache, Nginx, Caddy, a tunnel, or a managed proxy, then run Laravel with secure session settings.

Run before any demo or deployment:

```powershell
cd "C:\Users\cjcar\Documents\Capstone 3rd Year\System\Web"
$env:Path = "C:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64;" + $env:Path
php -v
php artisan test
composer audit
npm run build
php artisan eaes:deployment-check --profile=demo
```

`php -v` must show PHP 8.4.1 or newer. If it shows XAMPP PHP 8.2, put the Laragon PHP 8.4 path before `C:\xampp\php` in your Windows user `Path`, then reopen PowerShell.

Use `--profile=production` on a real deployment.

For local development, `composer run dev` starts Laravel, the queue worker, and Vite. The script prepends the Laragon PHP 8.4 path before spawning child processes so `php artisan serve` and `php artisan queue:work --queue=attendance,default --tries=3` do not fall back to XAMPP PHP 8.2.

## HTTPS And Cookies

Required for demo/production readiness:

- `APP_DEBUG=false`
- `APP_URL=https://...`
- `SESSION_ENCRYPT=true`
- `SESSION_SECURE_COOKIE=true`
- `EAES_FORCE_HTTPS=true` behind HTTPS
- `EAES_SECURITY_HEADERS=true`
- Email (off by default): `EAES_EMAIL_ENABLED=true`, `MAIL_MAILER=smtp`, and the Gmail SMTP values listed in `Web/.env.example`. The default queue worker and the scheduler must both run. Verify with `php artisan eaes:deployment-check` and `php artisan eaes:test-email {address}`. Outside production, real mail goes only to `EAES_EMAIL_REDIRECT_TO`.

Security headers are applied globally: content-type sniffing is disabled, framing is denied, referrer leakage is reduced, camera permissions are limited to same-origin, and HSTS is added for secure/forced HTTPS requests.

## PII Data Map

PII stored by Eventia:

- Student name, email, student ID number, program, college, organization.
- Physical ID QR value.
- Attendance timestamps and status.
- Evaluation ratings and comments.
- Pending QR values for unresolved scanner records.

PII handling rules:

- Eventia sends no evaluation or attendance data to an AI service. Analytics are calculated in the database.
- Exports are role/tenant scoped and should be shared only with authorized USM/OSA personnel.
- Scanner hydration exposes only student name, course/program, student ID, and QR validation data needed for event attendance.
- Raw scan keys and unresolved QR values stay behind authenticated admin/scanner flows.

## Queue And Scheduler

Production recommendation:

- `CACHE_STORE=redis`
- `QUEUE_CONNECTION=redis`
- `REDIS_CLIENT=predis` unless the PHP Redis extension is installed and tested.
- Run a Redis-compatible server on the configured `REDIS_HOST` and `REDIS_PORT`.
- Run persistent queue workers for both the `attendance` queue (scanner sync resolution) and the `default` queue: `php artisan queue:work --queue=attendance,default --tries=3`.
- Run Laravel scheduler every minute.
- The scheduler runs `eaes:queue-health --alert` every ten minutes. When scans wait more than 30 minutes, jobs fail, or Redis is unreachable, OSA gets one notification a day. Limits are the `EAES_QUEUE_HEALTH_*` settings.
- The alert needs a running scheduler. Also point an outside uptime monitor at `/up`, so someone is told if the whole server stops.

Local/demo fallback:

- `CACHE_STORE=database`
- `QUEUE_CONNECTION=database`
- Run `php artisan queue:work --queue=attendance,default --tries=3`.
- Run `php artisan schedule:work`.

The database queue fallback is approved only for local/demo usage. Redis remains the production path for scanner sync.

After switching an environment to Redis, clear cached config and verify Laravel is reading the Redis-backed settings:

```powershell
php artisan optimize:clear
php artisan config:show queue.default
php artisan config:show cache.default
php artisan eaes:deployment-check --profile=production
```

## Demo Walkthrough

1. Copy `.env.demo.example` to `.env`.
2. Fill `APP_KEY`, database, and Google OAuth values, including `GOOGLE_MOBILE_CLIENT_IDS` for scanner app sign-in.
3. Run:

```powershell
$env:Path = "C:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64;" + $env:Path
php artisan migrate:fresh
php artisan db:seed
php artisan db:seed --class=DemoDataSeeder
php artisan storage:link
php artisan test
php artisan eaes:deployment-check --profile=demo
php artisan serve
php artisan queue:work --queue=attendance,default --tries=3
php artisan schedule:work
```

Demo accounts created by `DemoDataSeeder` use `password123`:

- `osa.demo@usm.edu.ph`
- `society.demo@usm.edu.ph`
- `student.demo@usm.edu.ph`

Keep `/dev/login/{role}` disabled unless doing a local-only walkthrough:

```env
APP_ENV=local
EAES_ENABLE_DEV_LOGIN=true
```

## Backups And Secrets

- Set `EAES_BACKUP_ENABLED=true` to back up the database and uploaded files every day at 2:00 AM. Set `EAES_BACKUP_PATH` to another disk or a synced folder that only the server administrator can open, because the files contain student records.
- Backups older than `EAES_BACKUP_KEEP_DAYS` (14) are removed only after a new one succeeds. A failed backup notifies OSA.
- Set `EAES_POSTGRES_BIN` when `pg_dump` and `pg_restore` are not on the `PATH`, for example `C:\Program Files\PostgreSQL\16\bin`.
- Run `php artisan eaes:backup` by hand before a demo and before every release.
- Keep `.env`, Google OAuth secrets, and database credentials out of git.
- Rotate demo passwords before sharing recordings or screenshots.
- Re-run `composer audit` after dependency changes.

### Test a restore

Do this before the pilot and once every semester. It uses a separate database, so live data is not touched.

```powershell
createdb -h 127.0.0.1 -U postgres eaes_restore_test
pg_restore -h 127.0.0.1 -U postgres --no-owner --exit-on-error -d eaes_restore_test path\to\eventia-YYYYMMDD-HHMMSS.dump
psql -h 127.0.0.1 -U postgres -d eaes_restore_test -c "select (select count(*) from users) users, (select count(*) from events) events, (select count(*) from attendance_records) attendance"
dropdb -h 127.0.0.1 -U postgres eaes_restore_test
```

Compare the counts with the live system. To recover after a failure, restore into a new empty database, unzip the matching `-files.zip` into `storage`, point `.env` to the new database, then run `php artisan migrate` and `php artisan storage:link`.

## Android Release Key

The scanner app must be signed with one permanent key. If the key is lost, installed phones cannot be updated and every scanner must uninstall the app first, which deletes scans that were not uploaded.

1. Create the key once, outside the project folder:

   ```powershell
   keytool -genkeypair -v -keystore C:\Keys\eventia-release.jks -alias eventia -keyalg RSA -keysize 2048 -validity 10000
   ```

2. Create `Application/android/key.properties` (ignored by git):

   ```properties
   storeFile=C:/Keys/eventia-release.jks
   storePassword=...
   keyAlias=eventia
   keyPassword=...
   ```

3. Keep the `.jks` file and its passwords in two safe places, such as a USM-controlled drive and a password manager. Never commit them.
4. Add the SHA-1 fingerprint (`keytool -list -v -keystore C:\Keys\eventia-release.jks`) to the Android client in Google Cloud Console, or Google sign-in will fail in the release app.
5. Build with `flutter build apk --release`. If the build warns that `key.properties` is missing, do not distribute that file.
6. Phones that have a debug-signed copy must upload all scans, uninstall it, then install the release version.
