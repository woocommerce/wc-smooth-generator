# WooCommerce Smooth Generator

WordPress plugin that generates realistic WooCommerce products, orders, customers, coupons, taxonomy terms, and bookings for development, testing, and demos. WP-CLI (`wp wc generate <command>`) is the primary interface. A limited admin UI lives at Tools > Smooth Generator.

`README.md` is the reference for commands, options, programmatic usage, and action hooks. This file covers what is not obvious from the README or the code.

## Layout

- `wc-smooth-generator.php`: plugin header (version, "tested up to" values) and bootstrap.
- `includes/CLI.php`: WP-CLI handlers plus the `WP_CLI::add_command()` synopsis for every command.
- `includes/Router.php`: maps generator slugs to classes (`Router::GENERATORS`). `Router::generate_batch()` runs one batch and `Router::generate()` runs a whole job in batches and summarizes it. WP-CLI and the admin UI dispatch through it.
- `includes/Generator/`: one class per generator, all extending `Generator\Generator`. `OrderAttribution` and `CustomerInfo` are helpers.
- `includes/Admin/`: admin page (`Settings`) and background jobs (`AsyncJob`, `BatchProcessor`).
- `tests/Unit/`: PHPUnit tests on the WordPress test library (`WP_UnitTestCase`). `tests/stubs/wp-cli.php` stands in for WP-CLI so that commands can run in tests.
- `bin/`: `install-wp-tests.sh` and `lint-branch.sh`.

PSR-4: `WC\SmoothGenerator\` maps to `includes/`, `WC\SmoothGenerator\Tests\` to `tests/Unit/`.

## Commands

```bash
npm run setup                              # npm install, composer install, husky pre-commit hook (Node 22, see .nvmrc)
composer run lint-branch -- origin/trunk   # phpcs on lines changed against trunk, same scope as CI
composer run lint                          # phpcs on unstaged changes
vendor/bin/phpcbf <file>                   # auto-fix a file
composer run test-unit                     # PHPUnit; needs the WP test library and WooCommerce (see the dev-setup skill)
npm run build                              # release zip; removes dev dependencies, run `npm run setup` again afterwards
```

## Conventions

- Minimum PHP is 7.4. CI runs PHPUnit on PHP 7.4, 8.2, and 8.5 against the latest WordPress and WooCommerce. phpcs still checks compatibility back to PHP 7.1 (`testVersion` in `phpcs.xml.dist`), so `??=`, typed properties, and array spread fail lint.
- phpcs uses the `WooCommerce-Core` ruleset from `phpcs.xml.dist` with the `wc-smooth-generator` text domain. CI and the pre-commit hook lint changed lines only (`phpcs-changed`), and older files still carry violations, so a full `composer run phpcs` is noisy. Keep new and changed lines clean. `.github/CONTRIBUTING.md` asks for small pre-existing violations to be fixed in files a PR touches; leave larger cleanups out of feature PRs.
- The repository is trunk-based. Branch from `trunk` and open PRs against it using `.github/PULL_REQUEST_TEMPLATE.md`, including its "Changelog entry" section.
- Do not edit `changelog.txt` in feature PRs. It is written at release time from the PR changelog entries.
- Update `README.md` when a command, option, default, or action hook changes.
- Do not commit `.claude/settings.local.json` or other local agent state.

## Generator behavior to preserve

- **Batch limit.** `Generator::MAX_BATCH_SIZE` is 100 and `batch()` returns a `WP_Error` above it. Callers split larger amounts into chunks and pass the chunk size to `batch()`, as `Router::generate()` does.
- **Initialization.** Every `generate()` calls `parent::maybe_initialize_generators()` before using Faker or saving anything. It creates the shared Faker instance and disables WooCommerce transactional emails.
- **Progress hooks.** Each generator fires `smoothgenerator_{object}_generated` for every object it saves. The CLI progress bars tick on these actions, so a generator that skips its action looks stalled. `CLI::generate()` builds the action name from the generator slug without its final `s`, so a slug has to be the plural of `{object}`.
- **Exact ratios.** `Order::batch()` uses selection without replacement, tracked with counters instead of arrays of indices, so `--coupon-ratio` gives an exact count per batch (per chunk of 100 from the CLI). Exactness only exists in `batch()`; direct `Order::generate()` calls do not get exact counts.
- **Refunds.** `--refund-ratio` is exact only together with `--status=completed`: half of the refunded orders get a full refund, a quarter a single partial refund, and the remainder two partial refunds. Without `--status`, each order that happens to be completed is refunded with that probability. Orders in other statuses are never refunded.
- **Order attribution.** Skipped for orders dated before 2024-01-09 (the feature did not exist in WooCommerce yet) and when `--skip-order-attribution` is passed.
- **Orders need products.** `Order::generate()` returns `false` when the store has no published products, and `Router::generate()` returns an error if nothing was generated.
- **JSON output.** With `--format=json`, stdout holds only the JSON document that `Router::generate()` returns. Anything a generator reports goes to stderr (`WP_CLI::warning()`, `WP_CLI::debug()`), never to stdout (`WP_CLI::log()`, `WP_CLI::line()`).
- **HPOS.** Create and update orders through WooCommerce CRUD objects (`new \WC_Order()`, `$order->add_meta_data()`, `$order->save()`), never through post or postmeta functions.
- **Bookings are optional.** The bookings generator and the `booking` product type require WooCommerce Bookings (`Booking::is_bookings_active()`). `bookable-service` and `bookable-event` also need `WC_BOOKINGS_EXPERIMENTAL_ENABLED`. Guard new Bookings code the same way: CI runs without the extension.
- **Booking slots.** `Booking::generate()` takes slots from `WC_Product_Booking::get_blocks_in_range()` and tries up to `Booking::MAX_SLOT_ATTEMPTS` of them before it returns `false`. Slots from today on are booked through `create_wc_booking( ..., true )`, which checks availability. Slots on earlier days are saved without a check, because Bookings finds no day before today available. Day and month bookings are all-day bookings that end a second before the next block, as in the Bookings booking form.
- **Admin job progress.** `BatchProcessor::process_batch()` counts only the truthy entries of a batch result. Objects that failed stay pending for the next batch. `BatchProcessor::MAX_EMPTY_BATCHES` batches in a row that create nothing end the job, so a job cannot run forever, and the final counts stay in a transient for the progress bar.

## Adding a generator or option

1. Add or extend the class in `includes/Generator/`.
2. Register new generator slugs in `Router::GENERATORS`. The router and the admin UI call `batch( $amount, $args )`, so a generator used through them needs that signature (`Term::batch()` takes the taxonomy second; the router passes it the `taxonomy` arg).
3. Add the handler and the `WP_CLI::add_command()` synopsis in `includes/CLI.php`. A handler validates its options and hands over to `CLI::generate()`; its synopsis ends with `CLI::FORMAT_SYNOPSIS`.
4. Add admin UI controls in `includes/Admin/Settings.php` only if the feature needs them.
5. Document it in `README.md` (examples, options table, programmatic usage, hooks).
6. Add tests under `tests/Unit/Generator/`.

## Skills

Step-by-step procedures live in `.agents/skills/<name>/SKILL.md`. Each entry in `.claude/skills/` is a symlink to the matching directory so Claude Code discovers the same files. Add a symlink when adding a skill. On checkouts without symlink support (`core.symlinks=false`, common on Windows) the entries arrive as text files, so read `.agents/skills/` directly.

- `wc-smooth-generator-dev-setup`: local environment and test suite setup.
- `wc-smooth-generator-code-review`: project-specific review checklist.
- `wc-smooth-generator-release`: release process.
