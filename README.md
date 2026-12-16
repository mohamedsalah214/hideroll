# Hideroll

**Private photos and 2FA codes, end-to-end encrypted, on your own server.**

Hideroll is a self-hosted home for your photo library and your authenticator codes, in the spirit of [Ente](https://ente.io). Everything is encrypted in the browser before it leaves your device. The server stores ciphertext and can't see your photos, your album names or your codes, even if someone gets hold of the database or the disk.

Built with Laravel 13, Livewire 3, Alpine.js and libsodium. Works in English and Arabic (RTL), in light and dark.

![Photos timeline](docs/screenshots/photos-dark.jpg)

## Features

### Photos

- Timeline grouped by day, with fast encrypted thumbnails
- Photos **and videos**, up to 2 GB per file (streamed and encrypted in 4 MiB chunks)
- Albums, favorites and a trash that empties itself after 30 days
- **Public share links**: the album key travels in the `#fragment` of the link, so the server never sees it
- A map of photos with a place, from EXIF GPS (read on your device)
- Search by file name, camera, month or place
- A full-screen viewer with keyboard navigation and an info panel
- Uploads run in the background, two at a time, in 8 MB parts; a failed one can be retried

### Authenticator

- TOTP, HOTP and Steam codes, synced across your devices
- Add a code by **scanning a QR code with the camera**, from a screenshot, by pasting an `otpauth://` link or by typing the secret
- Import from Google Authenticator (export QR), Aegis, 2FAS, text lists, or a Hideroll backup
- Export to an encrypted backup or a plain text list
- Tags, search and pinned codes
- **Works offline**: the codes page is cached by a service worker, so your codes still open without a connection

### Accounts

- A **24-word recovery phrase** in case you forget your password
- Change your password without re-encrypting anything
- Sessions on other devices, signing out of them, and deleting your account
- Multiple users with a storage limit each, invite links, and an admin page
- Encrypted files on the local disk or any S3-compatible storage (S3, R2, B2, MinIO)

| | |
|---|---|
| ![Viewer](docs/screenshots/viewer-dark.jpg) | ![Albums](docs/screenshots/albums-dark.jpg) |
| ![2FA codes](docs/screenshots/codes-dark.jpg) | ![Shared album](docs/screenshots/shared-album-light.jpg) |
| ![Recovery phrase](docs/screenshots/signup-phrase.jpg) | ![Arabic](docs/screenshots/photos-arabic.jpg) |

## How the encryption works

All the cryptography runs in the browser with [libsodium](https://doc.libsodium.org/). The server only stores what it is given and checks that you are allowed to read it.

```
password ──Argon2id──▶ key-encryption key (KEK)
                          │
                          ├── login key ──▶ server stores a hash of it (never the password)
                          │
                          └── unwraps ──▶ master key (random, 32 bytes)
                                             │
                                             ├── unwraps ──▶ X25519 secret key
                                             ├── unwraps ──▶ collection keys ──▶ file keys
                                             └── unwraps ──▶ 2FA entries
recovery phrase (24 words) ──▶ recovery key ──unwraps──▶ master key
```

- **Password.** The browser asks the server for your salt and Argon2id settings, derives the KEK, and sends only a *login key* derived from it. The password never leaves the device. For e-mails that don't exist the server answers with a stable fake salt, so it doesn't reveal who has an account.
- **Master key.** It is random and stored on the server only wrapped (XSalsa20-Poly1305) by your KEK and by your recovery key. Changing your password re-wraps it; nothing else changes.
- **Recovery.** The 24 words are a BIP-39 encoding of a random 32-byte recovery key. Recovering proves you hold the key, then sets a new password.
- **Files.** Every photo or video gets its own key. The content is encrypted with XChaCha20-Poly1305 secretstream in 4 MiB chunks, so large videos never have to fit in memory. The thumbnail and the metadata (name, date, camera, place) are encrypted with the same key.
- **Albums.** Each album has a key, and each file key is wrapped once per album the file is in. Album names are encrypted.
- **Sharing.** A share link contains the album key after `#`. Browsers don't send the fragment to the server, so whoever has the link can decrypt the album and the server still can't.
- **2FA codes.** Each entry (secret, issuer, account, tags) is encrypted with the master key.

The master key is kept in `sessionStorage` for the tab, or in `localStorage` if you tick *Keep me signed in on this device*. Locking or signing out removes it.

> Browsers only allow these APIs over **HTTPS** (or on `localhost`). Put Hideroll behind HTTPS before opening it to anyone else.

## Running it

For shared hosting (cPanel) or a server behind HTTPS, see **[docs/DEPLOY.md](docs/DEPLOY.md)**.

### Docker

```bash
docker compose up -d
```

Open <http://localhost:8000> and create the first account; it becomes the admin. The container runs the web server, the queue worker and the scheduler. Data lives in the `hideroll-data` volume.

### By hand

Requirements: PHP 8.3+ with `sodium`, Composer, Node 20+, and SQLite, MySQL or PostgreSQL.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve
```

Run the scheduler too (`php artisan schedule:work`, or a cron entry for `schedule:run`); it empties old trash and cleans unfinished uploads.

## Configuration

| Variable | Default | What it does |
|---|---|---|
| `HIDEROLL_REGISTRATION` | `invite` | Who can sign up: `open`, `invite` (invite links from the admin page) or `closed`. The first account can always be created. |
| `HIDEROLL_STORAGE_GB` | `10` | Storage for each new account. Empty means no limit. Admins can change it per user. |
| `HIDEROLL_DISK` | `hideroll` | `hideroll` stores files in `storage/app/hideroll`, `s3` uses the `AWS_*` settings. |
| `HIDEROLL_STORAGE_PATH` | | Another folder for the `hideroll` disk. |
| `HIDEROLL_MAX_ITEM_MB` | `2048` | Largest file you can upload. |
| `HIDEROLL_TRASH_DAYS` | `30` | How long deleted photos stay in the trash. |
| `HIDEROLL_MAP_TILES` | OpenStreetMap | Tile URL for the map. |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT` | | S3-compatible storage. |

## Commands

| Command | What it does |
|---|---|
| `php artisan hideroll:purge-trash` | Deletes photos that have been in the trash too long (daily). |
| `php artisan hideroll:clean-up` | Removes uploads that were never finished (hourly). |

## Tests

```bash
php artisan test     # API, accounts, albums, sharing, 2FA, admin (uses a PHP copy of the client crypto)
npm test             # crypto and TOTP in JavaScript
```

The PHP tests drive the API with the same key derivation and wrapping the browser does, so the encryption format is checked from both sides.

## License

[MIT](LICENSE)
