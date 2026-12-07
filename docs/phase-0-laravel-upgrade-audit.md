# Phase 0 — Laravel Upgrade Audit

Status: **Audit selesai; upgrade belum diterapkan**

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
- Host does not have PHP or Composer installed. Docker is available and was used for Composer checks.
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

The dry-run was reverted after each attempt. `composer.json` and `composer.lock` remain unchanged.

## Assessment

Laravel 12 is **not a one-line framework upgrade** for this repository. At minimum, it requires coordinated dependency work:

- Laravel framework 12.x
- Laravel Tinker compatible with Laravel 12
- Yajra DataTables major compatible with Laravel 12, or a decision to keep Laravel 11 temporarily
- Collision, Ignition, Sail, and PHPUnit updates
- Verification of application code against Laravel 12 upgrade guide

The current Dockerfile already targets PHP 8.2 and installs the GD extension required by the locked DataTables export dependency. Do not change the PHP base image until the deployment PHP target and package compatibility are confirmed.

## Recommendation

Do **not** modify `composer.json` yet. First confirm the compatible Yajra DataTables release and deployment image/package matrix. Then run the complete dependency upgrade in one isolated implementation phase with a real dependency install and test execution.

Recommended next phase:

1. Confirm production/development PHP runtime and deployment image.
2. Identify a Yajra DataTables version supporting Laravel 12.
3. Create an upgrade matrix and update all related dev dependencies together.
4. Install dependencies in the application Docker image, not only the generic Composer image.
5. Run the existing test suite and API smoke tests.
6. Commit only after the dependency install and regression gates pass.

## Current repository state

- No application source was changed by this audit.
- No dependency files were changed by this audit.
- The PRD commit remains `4995a91`.
- This audit report is the only new file in this phase.
