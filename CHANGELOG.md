# Changelog

## 0.1.1 — 2026-12-17

### Fixed

- Invite links: the sign-up form didn't send the invite, so invited people saw "Sign-up is closed".
- Disabling an account now signs it out everywhere at once, including browsers that were remembered.
- Sign-up remembers the browser only when "Keep me signed in" is ticked.

### Added

- Security headers (CSP, Referrer-Policy, nosniff) in `public/.htaccess` for shared hosting.

## 0.1.0 — 2026-12-16

First version.

- End-to-end encryption in the browser: Argon2id, a random master key, a 24-word recovery phrase
- Photos and videos with encrypted thumbnails and metadata, streamed in 4 MiB chunks
- Timeline, viewer, albums, favorites, trash, search and a map
- Public album links with the key in the URL fragment
- Authenticator: TOTP, HOTP and Steam codes, QR scanning, import from Google Authenticator, Aegis and 2FAS, encrypted export, tags and pins, offline use
- Settings: password, recovery phrase, sessions, account deletion
- Admin: users, storage limits, invite links
- English and Arabic, light and dark
- Docker image and GitHub Actions for PHP 8.3 to 8.6
