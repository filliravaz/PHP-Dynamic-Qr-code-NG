# Repository Guidelines for Contributors & Coding Agents

## Local Validation & CI Parity

Run these commands from the repository root before pushing changes to match `.github/workflows/ci-pr-check.yml`:

### Composer validation and security audit
```bash
composer validate --no-check-publish
composer audit --locked --no-interaction
```
- `composer audit --locked --no-interaction` audits `composer.lock` against known security advisories and must exit `0`. Do not add flags that ignore advisories or mask non-zero exit codes.

### PHP syntax lint
```bash
find src -type f -name "*.php" -print0 | xargs -0 -n1 -P4 php -l
```

### JavaScript syntax check
```bash
node --check src/dist/js/custom.js
node --check src/dist/js/qr-preview.js
```

### Database-backed smoke tests
When a local MariaDB 11.4 instance is available (matching the CI service container):
```bash
TYPE=docker DATABASE_HOST=127.0.0.1 DATABASE_PORT=3306 DATABASE_NAME=qrcode_test \
  DATABASE_USER=qrcode_user DATABASE_PASSWORD=qrcode_password DATABASE_PREFIX='' \
  DATABASE_CHARSET=utf8mb4 BASE_URL=http://localhost \
  php tests/dashboard_queries_test.php
php tests/auth_indexes_migration_test.php
php tests/pagination_test.php
```

## Dependency & CI Supply-Chain Conventions

- **GitHub Actions**: Pin every `uses:` entry in `.github/workflows/*.yml` to a verified 40-character commit SHA with a trailing version comment (e.g., `actions/checkout@<40-char-sha> # v4.4.0`). Do not use mutable major or branch tags.
- **Container Images**: Keep SHA256 digest pinning intact in `Dockerfile` and `docker-compose.yml` so Dependabot can open automated updates for both tags and digests.
- **Dependabot**: `.github/dependabot.yml` manages weekly update pull requests for `composer`, `docker`, `docker-compose`, and `github-actions`.
