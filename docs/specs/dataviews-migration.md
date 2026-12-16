# Spec: Migrating the admin UI to DataViews / DataForm

Status: draft, not started. Owner: @lloc.

## Goal

Replace the hand-rolled admin markup in `includes/Component/` with the WordPress
React components `DataViews` (record lists) and `DataForm` (single-record forms),
on the surfaces where those components are actually the right tool.

## Scope decision

`Component/` is not one migration. It is used on five different admin surfaces,
and DataViews/DataForm only replaces two of them.

| Surface | Entry point | Uses | Modern path |
| --- | --- | --- | --- |
| Settings page | `includes/Admin/Admin.php:241` (`register_setting( 'msls', 'msls' )`) | `Select`, `Text`, `Checkbox`, `Group`, `Label` | **DataForm** |
| Translation picker | `includes/Admin/TranslationPicker/Table.php:27` (`extends \WP_List_Table`) | own markup | **DataViews** |
| Post metabox | `includes/Admin/MetaBox.php` | input builders + kses | Block editor sidebar plugin, not DataForm |
| Term screens | `includes/Admin/PostTag/Classic.php` | input builders + kses | No core replacement exists |
| Content import metabox | `includes/ContentImport/MetaBox.php` | input builders + kses | Follows the post metabox |
| Legacy widget | `includes/Frontend/Widget.php:90` (`WP_Widget::form()`) | `Component::get_allowed_html()` only | None |
| Post list column/filter | `includes/Admin/CustomColumn.php`, `CustomFilter.php` | kses + small markup | Core's post list table, not ours |

### `Component/` shrinks, it does not disappear

The term screens, the metaboxes and the legacy widget keep rendering server-side
HTML after both phases are done. The following stay in place indefinitely:

- `Component::get_allowed_html()`, used by `Frontend\Widget` and the metaboxes for `wp_kses()`
- `Component::INPUT_PREFIX` (`msls_input_`), parsed back out of `$_POST` by
  `Admin\Main::get_input_array()` at `includes/Admin/Main.php:90`

Do not plan for a full removal of `includes/Component/`, and do not invest in
making it generic or extracting it into its own package.

## Constraints

### Core does not ship DataViews (verified)

Checked against the running wp-env container on WordPress 7.1, the version the
plugin is tested up to:

- `wp-includes/assets/script-loader-packages.php` registers 148 script handles,
  none of them `wp-dataviews`
- `wp-includes/js/dist/` contains no dataviews build

So `@wordpress/dataviews` cannot be declared as a script dependency. The plugin
has to bundle it through `@wordpress/scripts`, which is already a devDependency
at `^34.2.0`.

Consequence for the `Requires at least` header: the bundled dataviews code still
resolves its WordPress peers (`@wordpress/components`, `@wordpress/element`,
`@wordpress/data`, ...) to the `wp.*` globals via the dependency-extraction
plugin, so the effective floor is whichever `@wordpress/components` version the
bundled dataviews release needs, not the dataviews version itself. `readme.txt`
currently declares `Requires at least: 6.1`, which is almost certainly too low
and has to be raised. The exact target has to be measured, not guessed
(see Open questions).

### Distribution

`vendor/` and the built JS ship unprefixed in the WordPress.org ZIP
(`.github/workflows/deploy.yml`). Bundling dataviews adds a large slice of
`@wordpress/components` CSS and JS to the package. Measure the size delta before
committing to the approach.

### Import path

Import from `@wordpress/dataviews/wp`, not `@wordpress/dataviews`. The `/wp`
entry provides the WordPress-styled bindings and is the supported public surface
for plugins.

### Build

`package.json` already runs one `wp-scripts build` entry for the Gutenberg block
(`build-msls-block`). Each new module gets its own entry. The `build/<slug>.asset.php`
file that wp-scripts emits carries the WP script dependencies and must be passed to
`wp_enqueue_script()`, otherwise the bundle ships without React.

The legacy `uglify` pipeline for `src/msls.js`, `src/msls-quick-create.js` and
`src/msls-translation-picker.js` is unaffected and stays as it is.

## Phases

### Phase 1: Translation picker to DataViews

Goes first. It is a self-contained screen, it touches no stored options, the
blast radius is one admin submenu, and the REST foothold already exists.

Current state:

- `includes/Admin/TranslationPicker/Table.php:27` is a `WP_List_Table` subclass
  with `get_columns()`, `prepare_items()`, `get_bulk_actions()` and
  `column_*()` methods
- `includes/Admin/TranslationPicker/Page.php:297` renders the screen, including
  a hand-written filter form (`render_filter_form()`) and source flags
  (`render_source_flags()`)
- `includes/RestApi/RestApi.php:26` already exposes `msls/v1/untranslated-posts`
  with a permission callback at `check_list_permission()`

Work:

1. Extend the `untranslated-posts` route to support server-side pagination,
   sorting and search. It currently caps at `UNTRANSLATED_POSTS_LIMIT = 100`
   (`includes/RestApi/RestApi.php:28`) and returns a flat list.
2. Define the field schema (`fields.js`) from `Table::get_columns()` and the
   `column_*()` renderers. Fields that are custom-rendered need
   `enableSorting: false` unless the REST route supports that sort key.
3. Port `get_bulk_actions()` to DataViews actions.
4. Replace `render_filter_form()` and `render_source_flags()` with DataViews
   filters, or keep the source-blog selector as a separate control above the view
   if the flag UI does not map cleanly.
5. Keep `Page::save_per_page_option()` behaviour or migrate the preference to the
   DataViews view state.
6. Delete `Table.php` and the `src/msls-translation-picker.js` uglify entry once
   the new screen is live.

Open: the Playwright specs under `tests/playwright/specs/admin/` cover this
screen indirectly. Check which ones break and update them in the same PR.

### Phase 2: Settings page to DataForm

Riskier, so it goes second. `register_setting( 'msls', 'msls', ... )` writes the
single option row that every other class in the plugin reads through
`Options\Options`.

Prerequisite work, which is the bulk of the effort and is not UI work:

1. Write a REST schema for the `msls` option. The current field set is defined
   across four sections at `includes/Admin/Admin.php:275` (`language_section`),
   `:288` (`main_section`), `:314` (`advanced_section`) and `:334`
   (`rewrites_section`).
2. Expose the option over REST, either via `register_setting( ..., 'show_in_rest' )`
   with that schema or via a dedicated controller under `includes/RestApi/`.
   Whichever path is chosen, the permission callback must check the same
   capability as the settings page menu.
3. Preserve the semantics of `Admin::validate()` (`includes/Admin/Admin.php:503`)
   on the REST write path. Both paths have to agree during the transition.

Only then:

4. Build the DataForm layout from the same field schema.
5. Keep the Settings API registration working until the DataForm version has
   shipped in at least one release, so a JS failure does not lock users out of
   their settings.

Note `MSLS_SETTINGS_PAGE = 'lloc\Msls\MslsAdmin'` (`includes/Admin/Admin.php:49`)
and the `msls_admin_*` action prefix (`:40`) are part of the documented hook
surface. Check `docs/hooks.md` before removing anything that fires there.

### Phase 3: Metaboxes (optional, possibly never)

Different target and different effort. The post metabox would become a block
editor sidebar plugin (`@wordpress/plugins`), not a DataForm. The term screens
have no modern core replacement, so they stay classic regardless. Do not start
this before phases 1 and 2 have shipped.

## Non-goals

- Extracting `includes/Component/` into a reusable package. Decided against:
  no second consumer, and unprefixed vendor shipping makes shared packages a
  version-collision risk.
- Making `Component::INPUT_PREFIX` or `Component::ALLOWED_HTML` configurable.
  Pointless on a class that is being shrunk.
- Replacing `Admin\CustomColumn` / `CustomFilter`. Those hook into core's post
  list table, which is not DataViews-based.
- Touching `Frontend\Widget`. Legacy widget forms have no modern path.

## Open questions

1. What is the real minimum WordPress version for the bundled dataviews release
   we pick? Measure it by running the built bundle against successively older
   wp-env versions, then set `Requires at least` from the result.
2. How large is the JS/CSS delta in the shipped ZIP once dataviews is bundled?
   Decide whether one shared bundle across both phases beats two per-module ones.
3. Does raising `Requires at least` from 6.1 cost a meaningful share of the
   install base? Check the WordPress.org stats for the plugin before deciding.
4. Should phase 1 and phase 2 share a single `fields.js` convention and a common
   enqueue helper, or stay fully independent modules?

## Related docs

- `docs/hooks.md` for the `msls_admin_*` action surface touched by phase 2
- `docs/e2e-testing.md` for the Playwright projects that cover these screens
