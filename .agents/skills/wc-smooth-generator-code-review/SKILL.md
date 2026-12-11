---
name: wc-smooth-generator-code-review
description: Project-specific code review checklist for WooCommerce Smooth Generator. Use when reviewing a branch or pull request in this repository, or before opening one.
---

# Code review checklist

Review the diff against `trunk`. General WordPress and WooCommerce standards apply; this list covers what is specific to this plugin. `AGENTS.md` explains the behavior behind each check.

## Automated checks

```bash
composer run lint-branch -- origin/trunk
composer run test-unit
```

- [ ] No phpcs errors on changed lines. Pre-existing violations in untouched lines do not fail CI.
- [ ] Tests pass. New behavior has tests in `tests/Unit/`, and bug fixes have a regression test.
- [ ] Syntax runs on PHP 7.4 and passes the phpcs compatibility check (`testVersion` is `7.1-`).

## All generators

- [ ] `generate()` calls `parent::maybe_initialize_generators()` before using Faker or saving objects.
- [ ] The `smoothgenerator_{object}_generated` action still fires for every saved object.
- [ ] `batch()` validates the amount with `validate_batch_amount()`, and callers pass the chunk size (at most `MAX_BATCH_SIZE`), not the full amount.
- [ ] Failures return `WP_Error` (or `false` where the method already does) instead of throwing.
- [ ] No per-item data is accumulated across a batch beyond the returned IDs. Batches run thousands of times in one process.

## Orders

- [ ] Coupon and refund counts stay exact in `Order::batch()` (selection without replacement), with counters restored when an order fails to generate.
- [ ] `--refund-ratio` gives exact counts with `--status=completed` and never refunds orders in other statuses. The first refund on an order is never dated in the future.
- [ ] Attribution is skipped for orders dated before 2024-01-09 and with `--skip-order-attribution`.
- [ ] Orders are read and written through WooCommerce CRUD only (HPOS compatible).

Quick manual check for ratio changes:

```bash
wp wc generate orders 100 --coupon-ratio=0.5                       # exactly 50 with coupons
wp wc generate orders 100 --status=completed --refund-ratio=0.3    # exactly 30 refunded orders: 15 full, 7 partial, 8 multi-partial
```

## Bookings

- [ ] Code paths that touch WooCommerce Bookings classes are guarded by `Booking::is_bookings_active()` or `Booking::is_bookings_experimental_active()`.
- [ ] The plugin still loads and the test suite still passes without WooCommerce Bookings installed.
- [ ] Booking dates come from the product's blocks, and `Booking::generate()` gives up after `Booking::MAX_SLOT_ATTEMPTS` slots.
- [ ] WP-CLI flags are not named with a `no-` prefix. WP-CLI reads `--no-foo` as `foo=false`, so a negatable flag is declared as `foo`.

## CLI and admin UI

- [ ] New or changed options are declared in the `WP_CLI::add_command()` synopsis in `includes/CLI.php`, with matching defaults.
- [ ] New generators are registered in `Router::GENERATORS`.
- [ ] With `--format=json`, stdout holds only the JSON document. Generators and handlers print nothing else there.
- [ ] Admin form handlers keep their nonce check (`check_admin_referer`) and sanitize input.

## Docs and housekeeping

- [ ] `README.md` reflects new or changed commands, options, defaults, and hooks.
- [ ] `changelog.txt` is untouched (release PRs only). The PR description has a changelog entry.
- [ ] New translatable strings use the `wc-smooth-generator` text domain.
