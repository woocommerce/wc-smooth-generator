---
name: wc-smooth-generator-code-review
description: Project-specific code review checklist for WooCommerce Smooth Generator. Use when reviewing a branch or pull request in this repository, or before opening one.
---

# Code review checklist

Review the diff against `trunk`. General WordPress and WooCommerce standards apply; this list covers what is specific to this plugin. `AGENTS.md` explains the behavior behind each check.

## Automated checks

```bash
composer run lint-branch
composer run test-unit
```

- [ ] No phpcs errors on changed lines. Pre-existing violations in untouched code are out of scope.
- [ ] Tests pass. New behavior has tests in `tests/Unit/`, and bug fixes have a regression test.
- [ ] Syntax is valid on PHP 7.4.

## All generators

- [ ] `generate()` calls `parent::maybe_initialize_generators()` before using Faker or saving objects.
- [ ] The `smoothgenerator_{object}_generated` action still fires once per saved object.
- [ ] `batch()` validates the amount with `validate_batch_amount()`, and callers chunk by `MAX_BATCH_SIZE`.
- [ ] Failures return `WP_Error` (or `false` where the method already does) instead of throwing.
- [ ] No per-item data is accumulated across a batch beyond the returned IDs. Batches run thousands of times in one process.

## Orders

- [ ] Coupon and refund counts stay exact in `Order::batch()` (selection without replacement), with counters restored when an order fails to generate.
- [ ] `--refund-ratio` still requires `--status=completed`, and refund dates never land in the future.
- [ ] Attribution is skipped for orders dated before 2024-01-09 and with `--skip-order-attribution`.
- [ ] Orders are read and written through WooCommerce CRUD only (HPOS compatible).

Quick manual check for ratio changes (more cases in `TESTING.md`):

```bash
wp wc generate orders 100 --coupon-ratio=0.5                       # exactly 50 with coupons
wp wc generate orders 100 --status=completed --refund-ratio=0.3    # exactly 30 refunds: 15 full, 7 partial, 8 multi
```

## Bookings

- [ ] Code paths that touch WooCommerce Bookings classes are guarded by `Booking::is_bookings_active()` or `Booking::is_bookings_experimental_active()`.
- [ ] The plugin still loads and the test suite still passes without WooCommerce Bookings installed.

## CLI and admin UI

- [ ] New or changed options are declared in the `WP_CLI::add_command()` synopsis in `includes/CLI.php`, with matching defaults.
- [ ] New generators are registered in `Router::GENERATORS`.
- [ ] Admin form handlers keep their nonce check (`check_admin_referer`) and sanitize input.

## Docs and housekeeping

- [ ] `README.md` reflects new or changed commands, options, defaults, and hooks.
- [ ] `changelog.txt` is untouched (release PRs only). The PR description has a changelog entry.
- [ ] New translatable strings use the `wc-smooth-generator` text domain.
