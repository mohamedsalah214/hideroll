# Changelog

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
