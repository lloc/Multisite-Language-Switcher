# CLAUDE.md

This file is the single source of truth for coding agents working in this repository (`AGENTS.md` points here).

## About

Multisite Language Switcher (MSLS) is a WordPress plugin that adds multilingual support to WordPress multisite installations. It connects content (posts, pages, custom post types, taxonomies) across sites in a multisite network for language switching.

## Commands

### Testing
```bash
composer phpunit                    # Run PHPUnit test suite
composer phpunit -- --filter=TestClassName  # Run a single test class
composer phpunit -- --filter=testMethodName # Run a single test method
composer phpunit:clover             # Run tests with code coverage (XML)
composer phpunit:html               # Run tests with code coverage (HTML)
```

### Static Analysis & Linting
```bash
composer phpstan                    # PHPStan at level 8
composer phpcs                      # PHP compatibility check (7.4+)
vendor/bin/phpcs                    # WordPress coding standards (uses .phpcs.xml.dist)
```
The Claude Code Stop hook `.claude/hooks/qa.sh` runs phpcbf, then the WordPress Coding
Standards, PHP 7.4 compatibility and PHPStan, and stops at the first failing step. It skips
PHPUnit because the suite is too slow for a Stop hook, so run `composer qa` for that.

### Building
```bash
npm run build                       # Build JS (uglify + less + Gutenberg block)
npm run build-msls-block            # Build only the Gutenberg block
```

### E2E Tests
```bash
npx playwright install chromium     # Once per machine: every project launches Chromium
npx wp-env start                    # Required first: the local suite runs against wp-env
npm run playwright:local            # Admin + frontend specs (skips visual)
npm run playwright:visual           # Visual specs inside the Playwright Linux image
npm run playwright:docker           # Whole local suite inside that image
npm run playwright:update-snapshots # Regenerate visual baselines
npm run playwright:live             # Only specs/live, against msls.co (no wp-env needed)
npx playwright test --ui            # Run with UI
```
Without the browser every spec fails with `browserType.launch: Executable doesn't exist`.
The three container scripts are exempt: the Playwright Linux image ships its own browsers.

Visual baselines are committed and only pixel-stable when generated inside the container —
always use the `:visual` / `:update-snapshots` scripts, never a bare `npx playwright test`
for them.

The `live` project is a read-only smoke test against an already-running installation.
`baseURL` comes from `MSLS_LIVE_URL` (default `https://msls.co`), so
`MSLS_LIVE_URL=https://staging.example.com npm run playwright:live` retargets it. The
script also sets `MSLS_LIVE_ONLY=1`, which makes `globalSetup` return before it touches
wp-env — running `npx playwright test --project=live` without it attempts the local
seeding and fails. The target has to serve a public `/testpage` carrying the switcher
markup the specs assert on. See `docs/e2e-testing.md` for the full contract.

### Local Development Environment
```bash
npx wp-env start                    # Start WordPress multisite via wp-env (PHP 8.4)
npx wp-env stop
npx wp-env reset tests              # Wipe the tests database (fresh-install check)
npx wp-env run cli wp plugin activate multisite-language-switcher --network
```
The plugin reaches the container through `mappings` in `.wp-env.json`, not through
`plugins` — mounting it both ways created a duplicate `Multisite-Language-Switcher`
plugin directory and made `wp-env start` fail. Consequence: wp-env does not auto-activate
it, so activate it once per fresh **development** environment with the command above. The
**tests** environment is network-activated by the Playwright global setup.

## Architecture

### Repository Layout
- `MultisiteLanguageSwitcher.php` — plugin bootstrap
- `includes/` — core PHP classes
- `src/` — JavaScript source components
- `assets/` — CSS, JS, flags, images
- `docs/` — developer reference (API, hooks, snippets)
- `tests/` — PHPUnit and Playwright tests

### Namespace & Autoloading
- PSR-4: `lloc\Msls\` maps to `includes/`, split into per-concern sub-namespaces: `Admin\`, `Blog\`, `Cli\`, `Component\`, `ContentImport\`, `ContentTypes\`, `Data\`, `Db\`, `Frontend\`, `Link\`, `Options\`, `Registry\`, `Request\`, `RestApi\`
- PSR-4 (dev): `lloc\MslsTests\` maps to `tests/phpunit/`
- Plugin bootstrap: `MultisiteLanguageSwitcher.php` — defines constants, requires `vendor/autoload.php` plus `includes/aliases.php`, `includes/deprecated.php` and `includes/api.php` **at file-load time**, then calls `lloc\Msls\Plugin::init()` and `lloc\Msls\Cli\Cli::init()` on `plugins_loaded`. Do not move those requires into the hook: add-ons may load before us, and they need the aliases and the `msls_*()` functions to exist the moment the plugin file is included
- **Backwards-compatibility aliases**: `lloc\Msls\Compat\Aliases::MAP` (`includes/Compat/Aliases.php`) maps the ~60 pre-3.0 flat class names (`MslsOptions`, `MslsLink`, `MslsPlugin`, …) to their namespaced replacements. `::register()` — invoked from the thin `includes/aliases.php` — creates them with `class_alias()` **eagerly**, plus an autoloader for the handful in `::LAZY_ONLY`. Do not make them lazy across the board: PHP resolves the class named in a parameter/return/property type with `ZEND_FETCH_CLASS_NO_AUTOLOAD`, so an alias created on demand never gets its chance and the call fatals with a `TypeError` (MslsMenu declares `get_msls_output(): lloc\Msls\MslsOutput`). `LAZY_ONLY` is limited to names that never shipped before 3.0, so nothing can be holding them. Write new code against the namespaced names; the aliases exist only for third-party consumers
- **Service container**: `lloc\Msls\Container::get()` builds a `lloc\Msls\ServiceContainer` from `config.php` on first use and caches it for the request. Definitions are closures (called with the container), plain values, or nothing at all, in which case an existing class name is instantiated. `config.php` is still empty, nothing is injected through it yet. This replaced PHP-DI in 3.1.0: the 6.4 series is unmaintained and emits PHP 8.4 deprecations from its autoloaded `functions.php`, while PHP-DI 7 requires PHP 8.0 and the plugin declares PHP 7.4. Do not reintroduce a DI library while that floor stands

### Key Patterns
- **Registry/Singleton**: `Registry\Instance` is the base class providing the `::instance()` static accessor (backed by `Registry\Registry`); `Registry\GetSet` extends it to add overloaded property access
- **Factory methods**: `Options\Options::create()`, `Options\Tax\Tax::create()`, `Options\Query\Query::create()`, `ContentTypes\ContentTypes::create()` return context-aware instances based on WordPress conditional tags (is_category, is_tag, is_day, etc.)
- **Options hierarchy**: `Options\Options` (base, extends `GetSet`) → `Options\Post\Post` (post translations) / `Options\Tax\Tax` → `Options\Tax\Term` → `Options\Tax\Category` (taxonomy translations) / `Options\Query\Query` → `Author`, `Day`, `Month`, `Year`, `PostType` (archive pages)
- **Link rendering**: `Link\Link` base class with variants (`Link\TextOnly`, `Link\ImageOnly`, `Link\TextImage`) — selected by the display index 0–3 from `Link\Link::get_types()`, controlled by admin settings
- **Content Import**: `ContentImport/` subsystem handles duplicating content across sites with importers for post fields, meta, terms, attachments, and thumbnails
- **REST API / Quick Create**: `RestApi/` exposes the endpoints behind the editor metabox button and the "Add from Translation" submenu (`Admin\TranslationPicker\`)

### Global API Functions
`includes/api.php` exposes the template functions: `msls_the_switcher()`, `msls_get_switcher()`, `msls_get_permalink()`, `msls_get_flag_url()`, `msls_blog_collection()`, etc. Legacy names (`the_msls()`, `get_the_msls()`, …) live in `includes/deprecated.php` and forward to them with a `_deprecated_function()` notice.

### Developer Documentation
`docs/` holds the reference material: `api.md` (public API functions), `hooks.md` (every action and filter), `snippets.md` (integration recipes), `e2e-testing.md` (the Playwright `local` and `live` projects), `acknowledgements.md` (credits and translators). Keep these in sync when adding or renaming a hook or an API function.

### Test Framework
- PHPUnit 10 with Brain\Monkey for WordPress function mocking
- Patchwork for redefining PHP internals (`filter_input`, `filter_input_array`, `filter_has_var`)
- Base test class: `MslsUnitTestCase` — sets up Monkey, stubs common WP escaping/i18n functions
- Tests mirror the source structure with a `Test` prefix: `includes/Options/Tax/Term.php` → `tests/phpunit/Options/Tax/TestTerm.php`

## CI

All of CI lives in one workflow, `pipeline.yml`, so GitHub draws the whole flow as one graph
(`needs:` only links jobs inside a single workflow run). It runs on pull requests, pushes to
`master`, tags and `workflow_dispatch`; `if:` conditions pick the stage-specific jobs:

<<<<<<< Updated upstream
- `test.yml` — PHPUnit, PHPStan and PHPCS (WordPress Coding Standards and PHP 7.4 compatibility)
  on pull requests and pushes to `master` (plus Codecov upload on `master`); `unit-tests` is a
  required check, so it must run on `pull_request` or fork PRs can never merge. PHPUnit runs as
  the `phpunit` matrix on PHP 8.4, 8.5 and 8.6; `unit-tests` is only a gate that fails unless
  every matrix entry passed, so the required check name stays stable when versions change
- `e2e.yml` — the Playwright `local` project (admin + frontend specs) on pull requests and
  pushes to `master`; visual specs and the `live` project are not run in CI
- `plugin-check.yml` — WordPress.org Plugin Check on pull requests and `master`
- `deploy.yml` — WordPress.org deploy on tags
=======
1. **CI** (every run)
   - `unit-tests`, `static-analysis` (PHPStan, WordPress Coding Standards, PHP 7.4
     compatibility), `php74-compat`
   - then `plugin-check` (WordPress.org Plugin Check) and `e2e` (the Playwright `local`
     project; visual specs and the `live` project are not run in CI)
2. **Master** (pushes to `master`)
   - `code-coverages` after `unit-tests`: Codecov upload
   - `build-branch` (also on `workflow_dispatch`) after `plugin-check` and `e2e`:
     force-pushes the built plugin to the `build` branch
   - `assets-update` after `plugin-check` and `e2e`: readme and assets to WordPress.org trunk
3. **Release** (tags)
   - `deploy` after `plugin-check` and `e2e`: WordPress.org deploy
>>>>>>> Stashed changes

The branch protection on `master` requires the checks `unit-tests` and `test`. `test` is the
display name of the `plugin-check` job; renaming either job breaks merging until the protection
is updated. `unit-tests` must run on `pull_request` or fork PRs can never merge.

The `plugin-check`, `build-branch` and `deploy` jobs share the composite action `.github/actions/build-plugin`:
it runs `composer run-script build` and verifies the `multisite-language-switcher/` distribution
(required files present, no dev files or require-dev packages shipped). Change the build there,
not in the workflows. `composer build` leaves the distribution in `multisite-language-switcher/`
(`bin/git-release.sh` rsyncs the repository through `.distignore`); the `composer update` that
follows only restores require-dev packages in the working tree, never in the build directory.

`deploy` passes that directory to the 10up deploy action as `BUILD_DIR`. Without it the
action rsyncs the whole workspace through `.distignore`, which cannot exclude `vendor/`, so the
require-dev packages restored by `composer build` end up in SVN. That broke the 3.0.0 release.

`e2e` runs `composer install --no-dev` and `npm run build` before `wp-env start`: the
bootstrap requires `vendor/autoload.php` and the Gutenberg block build is not committed, and
wp-env loads the plugin straight from the mapped checkout. The Playwright global setup seeds the
de/it subsites and the linked demo posts.

The PHP 7.4 job only lints syntax: `php -l` rejects PHP 8 grammar but not calls to
PHP 8 functions, and `includes/` relies on WordPress polyfilling `str_starts_with()`.

Run the same checks locally before pushing: `composer qa` (PHPCompatibility, PHPStan, PHPUnit)
plus `vendor/bin/phpcs` for the WordPress Coding Standards.

## Conventions

- WordPress Coding Standards enforced via PHPCS (tabs, Yoda conditions, WordPress function spacing)
- All classes use `declare(strict_types=1)`
- Text domain: `multisite-language-switcher` everywhere — in the plugin header and in every `__()` / `esc_html__()` call. Do not use `msls` as a text domain; it is the name of the plugin's option row (`get_option( 'msls' )`)
- Do not modify the plugin header in `MultisiteLanguageSwitcher.php`
- Do not edit `vendor/`, `build/`, `node_modules/`, or language files directly
