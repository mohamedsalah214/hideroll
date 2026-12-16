# Deploying Hideroll

Hideroll needs **HTTPS**. Browsers only give the page the encryption APIs it uses over HTTPS (or on `localhost`), so on a plain `http://` address sign-up and uploads won't work.

Two ways to run it: shared hosting with cPanel, or a server with Docker.

## Shared hosting (cPanel)

### What the host needs

- PHP 8.3 or newer with the **sodium**, pdo_mysql (or pdo_sqlite), mbstring, fileinfo and openssl extensions. In cPanel, open *Select PHP Version* → *Extensions* and tick `sodium`.
- `upload_max_filesize` and `post_max_size` of at least **16M**. Files are uploaded in 8 MB parts, so this is enough for any file size. Set it in *Select PHP Version* → *Options*, or in *MultiPHP INI Editor*.
- A MySQL database (or SQLite).
- SSL on the domain (cPanel's free AutoSSL is fine).

Hideroll doesn't need a queue worker, Redis or Node on the server.

### Steps

1. **Upload.** Upload `hideroll-deploy.zip` to your home folder (next to `public_html`, not inside it) and extract it. You get a `hideroll` folder that already contains `vendor` and the built assets.
2. **Point the domain at `public`.** In *Domains*, set the document root of the domain (or a subdomain such as `photos.example.com`) to `hideroll/public`.
   If you can't change the document root of the main domain, put the app on a subdomain, or copy the contents of `hideroll/public` into `public_html` and change every path in `public_html/index.php` from `__DIR__.'/../` to `__DIR__.'/../hideroll/`.
3. **Create the database.** In *MySQL Databases*, create a database and a user, and give the user all privileges on the database.
4. **Create `.env`.** In `hideroll`, copy `.env.example` to `.env` and set:

   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://photos.example.com
   APP_TIMEZONE=Africa/Cairo

   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_DATABASE=cpaneluser_hideroll
   DB_USERNAME=cpaneluser_hideroll
   DB_PASSWORD=...

   HIDEROLL_REGISTRATION=invite
   HIDEROLL_STORAGE_GB=10
   ```

5. **Finish in the Terminal** (cPanel → *Terminal*):

   ```bash
   cd ~/hideroll
   php artisan key:generate --force
   php artisan migrate --force
   php artisan optimize
   ```

   If `php` is an older version in the terminal, use the full path of the version you picked, for example `/opt/cpanel/ea-php83/root/usr/bin/php` or `/opt/alt/php83/usr/bin/php`.
6. **Add the cron job.** In *Cron Jobs*, every minute:

   ```
   cd ~/hideroll && php artisan schedule:run >> /dev/null 2>&1
   ```

   It empties old trash and removes unfinished uploads.
7. **Create the first account.** Open the site and sign up. The first account is the admin. Save the 24 words somewhere safe. After that, invite people from the *Invites* panel on the *Users* page.

### Updating

Upload the new zip, extract it over the old folder (keep `.env` and `storage`), then:

```bash
cd ~/hideroll
php artisan migrate --force
php artisan optimize
```

## A server with Docker

```bash
git clone https://github.com/mohamedsalah214/hideroll.git
cd hideroll
docker compose up -d
```

The app listens on port 8000. Put it behind a reverse proxy with HTTPS (Caddy, Nginx with Certbot, or a Cloudflare Tunnel). With Caddy, this is the whole config:

```
photos.example.com {
    reverse_proxy localhost:8000
}
```

Set `APP_URL` in `docker-compose.yml` to the public address. Data (database and encrypted files) is in the `hideroll-data` volume; back it up.

## Storing files in S3, R2 or B2

Set `HIDEROLL_DISK=s3` and the `AWS_*` variables. For Cloudflare R2:

```dotenv
HIDEROLL_DISK=s3
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=auto
AWS_BUCKET=hideroll
AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
```

Files are encrypted before they reach the server, so the bucket only ever holds ciphertext.

## Backups

Back up the database and the encrypted files (`storage/app/hideroll`, or the bucket) together. Without the database, the files can't be matched to their keys; without a user's password or recovery phrase, nobody can decrypt them, including you.
