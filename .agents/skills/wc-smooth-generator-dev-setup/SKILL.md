---
name: wc-smooth-generator-dev-setup
description: Set up a local development environment for WooCommerce Smooth Generator, including linting hooks and the PHPUnit test suite. Use when setting up the project, when lint or test commands fail to run, or when asked about development requirements.
---

# Development setup

## Requirements

- PHP 7.4 or newer, Composer 2
- Node.js 22 (`nvm use` reads `.nvmrc`)
- A WordPress site with WooCommerce active and WP-CLI, for running the generators
- MySQL or MariaDB plus `svn`, only for the PHPUnit suite

## Install

Clone the repository into `wp-content/plugins/` of the WordPress site, then:

```bash
nvm use
npm run setup
wp plugin activate wc-smooth-generator
wp help wc generate
```

`npm run setup` runs `npm install`, `composer install`, and `husky install`. The pre-commit hook then runs `composer run lint-staged` on staged PHP changes.

## Linting

```bash
git fetch origin trunk
composer run lint-branch -- origin/trunk   # lines changed against trunk
composer run lint                          # unstaged changes
composer run lint-staged                   # staged changes (pre-commit hook)
vendor/bin/phpcbf <file>                   # auto-fix
```

Without an argument, `lint-branch` diffs against the local `trunk` branch, and unrelated files show up when that branch is stale. A full `composer run phpcs` reports many pre-existing violations in older files. CI only fails on lines changed in the PR.

## PHPUnit

The suite needs the WordPress test library and a WooCommerce checkout. One-time setup:

```bash
bash bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version] [skip-database-creation]
```

Use a dedicated database name: if `<db-name>` already exists, the script asks before dropping and recreating it. Pass `true` as a sixth argument to skip database creation.

The script installs WordPress to `$TMPDIR/wordpress` and the test library to `$TMPDIR/wordpress-tests-lib` (`/tmp` when `TMPDIR` is unset). Set `WP_CORE_DIR` and `WP_TESTS_DIR` to use other locations.

`tests/bootstrap.php` looks for WooCommerce in this order:

1. `WC_DIR` environment variable
2. `$WP_CORE_DIR/wp-content/plugins/woocommerce`
3. A `woocommerce` directory next to this plugin

Then run:

```bash
composer run test-unit
vendor/bin/phpunit tests/Unit/Generator/OrderTest.php
vendor/bin/phpunit --filter <test_method_name>
```

`.github/workflows/php-unit-tests.yml` is the working reference for a clean environment. WooCommerce Bookings is not installed in CI, so no test may depend on it.

## Troubleshooting

- **`Could not find .../includes/functions.php`**: the test library is missing. Run `bin/install-wp-tests.sh` or fix `WP_TESTS_DIR`.
- **`Could not find .../woocommerce.php`**: set `WC_DIR` to a WooCommerce plugin directory.
- **Pre-commit hook or `vendor/bin` tools missing**: `npm run build` strips dev dependencies. Run `npm run setup` again.
- **Lint scripts fail with no PHP changes**: they use bash syntax (`[[`) but run through `sh`. Run them on a system where `sh` is bash, or call `vendor/bin/phpcs-changed` directly.
- **`wp wc generate` is not a registered command**: activate WooCommerce and this plugin, and run WP-CLI from the WordPress root.
- **Order generation reports "No orders were generated"**: the store has no published products. Run `wp wc generate products` first.
