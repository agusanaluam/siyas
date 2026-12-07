# Phase 0 — Laravel Upgrade Audit

Status: **Selesai — Laravel 11 minor upgrade diterapkan; Laravel 12 ditunda**

Branch: `phase-0/laravel-upgrade-audit`
Baseline commit: `4995a91`

## Baseline terverifikasi

- Laravel requirement: `^11.7.0`
- PHP requirement: `^8.2`
- Docker runtime: `php:8.2-apache`
- Authentication: Laravel Sanctum `^4.2`
- Test framework: PHPUnit `^11.0.1`
- Existing lock versions:
  - `laravel/framework v11.7.0`
  - `laravel/sanctum v4.2.1`
  - `intervention/image v3.9.1`
  - `intervention/image-laravel v1.3.0`
  - `midtrans/midtrans-php v2.6.2`
  - `league/flysystem-aws-s3-v3 v3.30.1`
  - `yajra/laravel-datatables v11.0.0`
  - `phpunit/phpunit v11.1.3`
- Test files currently present: `ExampleTest`, `InstagramFeedTest`, and base `TestCase`.
- Host runtime verified: PHP 8.3.6 CLI, Composer 2.7.1, with MySQL/PDO and application extensions installed.
- No `.env` file is present in the checkout. `.env.example` exists and contains placeholders; no credentials were read or created.

## Checks executed

### Composer lock install simulation

```text
docker run --rm -v "$PWD":/app -w /app composer:2 \
  composer install --dry-run --no-interaction --no-scripts \
  --no-security-blocking --ignore-platform-req=php \
  --ignore-platform-req=ext-gd
```

Result: **passed**. Composer resolved the existing lock file as 138 installs, 0 updates, 0 removals when PHP and GD constraints were intentionally ignored for the Composer container simulation.

The initial simulation exposed two environment differences in the generic Composer image:

- PHP image was `8.5.13`, while the project and Dockerfile target PHP 8.2.
- `ext-gd` was absent in the generic Composer image; the application Dockerfile installs GD.

These are container differences, not changes to the repository.

### Laravel 12 dry-run

Laravel's official Laravel 12 upgrade guide requires updating `laravel/framework` to `^12.0`; it also calls out Carbon 3 and selected low-level API changes. A Composer dry-run was attempted without writing dependency changes.

The first blockers found were:

1. `nunomaduro/collision v8.1.1` conflicts with Laravel 12.
2. `phpunit/phpunit v11.1.3` is too old for current compatible Collision 8.9 releases.
3. `laravel/tinker v2.9.0` only allows `illuminate/contracts` through v11.
4. `yajra/laravel-datatables v11.0.0` and its Oracle package require `illuminate/view ^11`, so the current Yajra major cannot be used with Laravel 12.

The dry-run confirmed the same major-version boundary: Yajra `v12.0.0` requires `illuminate/* ^12`, while the existing Yajra `v11.0.0` requires `illuminate/* ^11`. Therefore Yajra was kept at v11 for Laravel 11. Laravel 12 remains a coordinated future phase, not a safe one-line update.

## Assessment

Laravel 12 is **not a one-line framework upgrade** for this repository. At minimum, it requires coordinated dependency work:

- Laravel framework 12.x
- Laravel Tinker compatible with Laravel 12
- Yajra DataTables major compatible with Laravel 12, or a decision to keep Laravel 11 temporarily
- Collision, Ignition, Sail, and PHPUnit updates
- Verification of application code against Laravel 12 upgrade guide

The current Dockerfile already targets PHP 8.2 and installs the GD extension required by the locked DataTables export dependency. Do not change the PHP base image until the deployment PHP target and package compatibility are confirmed.

## Recommendation

Laravel 11 minor upgrade has been applied. Keep Laravel 12 deferred until the related dependency matrix and application compatibility work are completed together.

Next phase for Laravel 12:

1. Upgrade Yajra to v12 together with Laravel framework v12.
2. Upgrade Tinker, Collision, PHPUnit, Ignition, and Sail as one matrix.
3. Review Laravel 12 upgrade-guide changes in application code.
4. Install dependencies in the application Docker image, not only on the host.
5. Run migrations, the existing test suite, and API smoke tests.
6. Commit only after the dependency install and regression gates pass.

## Current repository state

- `composer.json` now requires Laravel `^11.57.0`.
- `composer.lock` resolves Laravel `v11.57.2`.
- Yajra DataTables remains `v11.0.0` for Laravel 11 compatibility.
- The PRD commit remains `4995a91`.
- The Laravel 12 audit and Laravel 11 minor upgrade are documented in this file.
