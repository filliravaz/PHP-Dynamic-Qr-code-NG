# Repository Guidelines & Local Verification

This repository uses zero-dependency CLI test scripts under `tests/`, executed through a unified auto-discovering runner (`scripts/run-tests.sh`) and Composer scripts (`composer.json`). These commands match the pull request checks in `.github/workflows/ci-pr-check.yml`.

## Prerequisites

- PHP CLI (CI runs PHP 8.5; `composer.json` requires `>=8.4`). If your local environment runs an older PHP 8.x version, pass `--ignore-platform-req=php` to `composer install`.
- Composer v2
- Node.js (v22+)
- MariaDB 11.4 (only required for database integration tests)

Install Composer dependencies before running `tests/RasterQrStylingTest.php` or the full standalone suite:

```bash
composer validate --no-check-publish
composer audit --locked --no-interaction
composer install --no-interaction --prefer-dist --optimize-autoloader
```

> Note: `vendor/` is not listed in `.gitignore`. Remove `vendor/` (and `src/vendor/` if copied) before committing changes.

## Local CI Commands

### 1. Lint PHP & JavaScript

```bash
composer lint
```

Or run individually:

```bash
composer lint:php
composer lint:js
```

### 2. Standalone PHP Unit Tests (No MariaDB Required)

```bash
composer test:unit
```

Runs all standalone PHP test scripts discovered under `tests/` via `bash scripts/run-tests.sh unit`, including `tests/RasterQrStylingTest.php` (requires `vendor/autoload.php`).

### 3. JavaScript Tests (No MariaDB Required)

```bash
composer test:js
```

Runs all `*.js` test scripts discovered under `tests/` via `bash scripts/run-tests.sh js` (e.g., `tests/QrPreviewCacheTest.js`).

### 4. MariaDB Integration Tests

Start a local MariaDB 11.4 container matching CI:

```bash
docker run -d --name mariadb-qr-test \
  -e MYSQL_ROOT_PASSWORD=rootpassword \
  -e MYSQL_DATABASE=qrcode_test \
  -e MYSQL_USER=qrcode_user \
  -e MYSQL_PASSWORD=qrcode_password \
  -p 127.0.0.1:3306:3306 \
  mariadb:11.4
```

Wait until MariaDB is ready:

```bash
docker exec mariadb-qr-test healthcheck.sh --connect --innodb_initialized
```

Run the database integration suite (sequentially, with `MIGRATION_TEST_REQUIRE_DB=1` enforced for `tests/MigrationManagerCacheTest.php`):

```bash
TYPE=docker \
DATABASE_HOST=127.0.0.1 \
DATABASE_PORT=3306 \
DATABASE_NAME=qrcode_test \
DATABASE_USER=qrcode_user \
DATABASE_PASSWORD=qrcode_password \
DATABASE_ROOT_USER=root \
DATABASE_ROOT_PASSWORD=rootpassword \
DATABASE_PREFIX='' \
DATABASE_CHARSET=utf8mb4 \
QRCODE_GENERATOR=internal-endroid.qrcode \
BASE_URL=http://localhost \
MIGRATION_TEST_REQUIRE_DB=1 \
composer test:db
```

Clean up the container when finished:

```bash
docker rm -f mariadb-qr-test
```

### 5. Run All Suites Together

With MariaDB running and the environment variables above exported:

```bash
composer test:all
```

## Static Analysis

`composer analyse` runs PHPStan (`phpstan.neon` + `phpstan-baseline.neon`). `composer check` runs lint and analysis. Do not suppress failures, keep analysis tools in `require-dev`, and follow `.editorconfig`.

## Adding New Tests

`scripts/run-tests.sh` automatically discovers every `*.php` and `*.js` file under `tests/` without editing `.github/workflows/ci-pr-check.yml`:

- Any new `tests/*.php` file runs automatically in `composer test:unit` (standalone CI job).
- Any new `tests/*.js` file runs automatically in `composer test:js` (standalone CI job).
- Any new database integration test placed under `tests/db/` (or containing `@requires-db` in a comment) runs automatically in `composer test:db` (MariaDB CI job).
- Every test script must exit with a non-zero status code on failure.

## Dependency & CI Supply-Chain Conventions

- **GitHub Actions**: Pin every `uses:` entry in `.github/workflows/*.yml` to a verified 40-character commit SHA with a trailing version comment (e.g., `actions/checkout@<40-char-sha> # v4.4.0`). Do not use mutable major or branch tags.
- **Container Images**: Keep SHA256 digest pinning intact in `Dockerfile` and `docker-compose.yml` so Dependabot can open automated updates for both tags and digests.
- **Dependabot**: `.github/dependabot.yml` manages weekly update pull requests for `composer`, `docker`, `docker-compose`, and `github-actions`.
