# Repository Guidelines

## Local Verification Commands

Before committing or opening a pull request, install dependencies with Composer and run the same lint and static analysis checks enforced by CI (`.github/workflows/ci-pr-check.yml`):

```bash
composer install --no-interaction --prefer-dist --optimize-autoloader
composer check
```

Individual check scripts available in `composer.json`:

- `composer check` — Runs all lint and static analysis checks (`lint:php`, `lint:js`, and `analyse`) in strict mode.
- `composer lint:php` — Runs `php -l` on all first-party PHP files in `src/` (excluding `src/vendor`) and `tests/`.
- `composer lint:js` — Runs `node --check` on `src/dist/js/custom.js`, `src/dist/js/qr-preview.js`, and `tests/QrPreviewCacheTest.js`.
- `composer analyse` — Runs PHPStan using `phpstan.neon` and `phpstan-baseline.neon` across `src/` and `tests/` (excluding `src/vendor`).

## Guardrails

- Do not bypass or suppress lint or PHPStan failures (no `|| true` or disabled rules).
- Keep `src/vendor` excluded from PHP linting and PHPStan analysis (CI copies `vendor/` into `src/vendor/`).
- Production Docker builds use `composer install --no-dev --optimize-autoloader --no-interaction`; keep analysis tools in `require-dev`.
- Follow formatting rules defined in `.editorconfig` (UTF-8, LF line endings, final newline, 4-space indentation for PHP/JS/JSON, 2-space indentation for YAML).
