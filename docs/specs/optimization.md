# Spec: Code optimization pass

Status: in progress, work packages 1, 2 and 5 done, 3 and 4 done except dropped items. Open: 2.1 and 2.2 (waiting for measurements), 4.19. Owner: @lloc.

## Goal

Fix the latent bugs and the avoidable work found in a read-only review of
`includes/`, without changing the public API (template functions, hooks,
public methods, the pre-3.0 aliases). Every work package below can ship as its
own pull request.

## Current behavior (reviewed on `ba5b140e`)

Findings marked **verified** were checked line by line against the code. The
others come from the review and must be confirmed before work starts.

### 1. Bugs

| # | Location | Problem | Fix | Status |
| --- | --- | --- | --- | --- |
| 1.1 | `includes/Db/SqlCacher.php:66`, used by `RestApi/RestApi.php:398`, `Admin/CustomFilter.php:86`, `Admin/TranslationPicker/Table.php:174` | Cache key is `__CLASS__` + `__METHOD__`, the target language of `TranslatedPostIdQuery` is not part of it. `$expire` defaults to 0 and nothing invalidates `msls-cache-group`. With a persistent object cache a second language gets the first one's IDs, and new translations never leave the "untranslated" lists. | Add the language to the params, set a short expiry or drop caching for this query. | verified |
| 1.2 | `includes/ContentImport/AttachmentPathFinder.php:59` | `has_import_data()` runs on every `wp_get_attachment_url` / `wp_calculate_image_srcset` and calls `delete_post_meta()` when `_msls_linked` is empty: one uncached query per image URL on the frontend. | Return `false` early on empty meta, delete only malformed meta. Drop the duplicate `$attachment_id < 1` check at :76. | verified |
| 1.3 | `includes/ContentImport/Importers/ImportersBaseFactory.php:61` | `reset( $map )` returns the class name, not the slug, so `isset( $map[ $slug ] )` fails and imports without a selection use the no-op `BaseImporter`. | `array_key_first( $map )`. | verified |
| 1.4 | `ContentImport/Relations.php:65`, `Importers/PostMeta/Duplicating.php:39`, `Importers/Terms/ShallowDuplicating.php:53`, `Importers/PostThumbnail/Linking.php:56`, `ContentImporter.php:210`, `LogWriters/AdminNoticeLogger.php:115` | `switch_to_blog()` and `restore_current_blog()` are unbalanced. After an import post.php can render in the source blog's context. | Wrap each source-blog read in its own switch/restore pair; drop the switches to the destination, `handle_import` already runs there. | verified for `Relations` |
| 1.5 | `includes/ContentImport/MetaBox.php:74`, `:121` | `$this->data` is overwritten per language, only the last language gets a modal. `inline_thickbox_html( true, … )` echoes and its return value is echoed again (duplicate IDs). `ALLOWED_HTML['input']` lacks `checked`. | Collect `$this->data[]` per language, loop in `print_modal_html()` without the outer echo, allow `checked`. | verified |
| 1.6 | `includes/ContentImport/Importers/Terms/ShallowDuplicating.php:113`, `:128` | `get_term_meta()` reads the destination blog with the source term ID; the whole meta array is stored as one value. | Prefetch source meta in the source-blog phase, add each value in a loop. | |
| 1.7 | `includes/Admin/MetaBox.php:361` | `Icon::create()` without post type: the "create" link for pages and CPTs points to `post-new.php` without `post_type`. | `Icon::create( $post_type )`. | |
| 1.8 | `includes/ContentImport/ImportLogger.php:117` | `build_nested_array()` concatenates JSON; a `"` in a path key yields `null` and breaks the `array` return type. | Build the nesting with a loop over `array_reverse( $path )`. | |
| 1.9 | `includes/Data/LanguageArray.php:16` | `protected array $arr;` has no default; `get_arr()` throws when every input entry is invalid. | `= array()`. | |
| 1.10 | `includes/Component/Input/Label.php:29`, `Checkbox.php:29`, `Option.php:47` | Values escaped twice (`&amp;amp;`); `esc_attr()` over the output of `selected()`. | Escape once in `render()`. | |
| 1.11 | `includes/Db/Query/TranslatedPostIdQuery.php:22`, `CleanupOptionsQuery.php:13` | `LIKE 'msls_%'`: `_` is a wildcard, so uninstall can delete foreign options; `msls_term_N` rows become ID 0. | `$wpdb->esc_like( 'msls_' ) . '%'`, exclude `msls_term_%`. | |
| 1.12 | `includes/Admin/Admin.php:77` | `msls_admin_caps` gates the hooks, but `add_options_page` hardcodes `manage_options`. | Pass `$caps`. | |

### 2. Performance on every page view

| # | Location | Problem | Fix |
| --- | --- | --- | --- |
| 2.1 | `includes/Frontend/Output.php:55` vs `:137`, `Blog/Blog.php:126` | Every translation permalink is resolved twice per page (switcher and hreflang): 2N `switch_to_blog` plus `get_permalink`. `get()` duplicates `Blog::get_url()`. | Memoize the permalink in `Blog` per request, keyed by option name; let `get()` use it. |
| 2.2 | `includes/Blog/Collection.php:84`, `:123`, `:257`, `Blog/Blog.php:52` | Three `get_blog_option()` calls per blog in the constructor (`active_plugins`, `msls`, `WPLANG`): three switches per blog. | Switch once per blog; pass the language to `Blog` as an optional third constructor argument. Caveat: skips the `blog_option_*` filters. |
| 2.3 | `includes/Component/Icon.php:20`, `Options/Options.php:471`, `api.php:53` | Each `new IconPng()` / `new IconSvg()` re-requires the flags map. | Cache the map in a static per class; reuse one instance in `Options`; `msls_get_flag_url()` uses `msls_options()`. |
| 2.4 | `includes/Options/Tax/Term.php:29` | `handle_rewrite()` adds a `check_base` filter per instance and never removes it. | Guard with `has_filter()` or register one static callback. |
| 2.5 | `includes/Options/Options.php:561` | `check_for_blog_slug()` calls `get_blog_option( main, 'permalink_structure' )` per postlink. | Static memo per request. |
| 2.6 | `includes/Db/Query/DatePostsCounterQuery.php:20`, `MonthPostsCounterQuery.php:18`, `YearPostsCounterQuery.php:14` | `DATE()` / `YEAR()` / `MONTH()` on `post_date` prevents index use; no `post_type` filter, pages are counted. | Range predicates plus `post_type = 'post'`. |
| 2.7 | `includes/Blog/Collection.php:140` | Without `reference_user` every request runs `get_users()`. | Cache the fallback ID. |
| 2.8 | `includes/Blog/Collection.php:247` | `get_plugin_active_blogs()` repeats the constructor's `is_plugin_active()` checks. | Memoize per blog ID. |
| 2.9 | `includes/Component/Component.php` (`get_allowed_html()`) | Rebuilds `wp_kses_allowed_html( 'post' )` on each of 14 call sites; `ContentImport/MetaBox` runs kses three times over the same markup. | Static memo; kses once at output. |

### 3. Performance in the admin and REST API

| # | Location | Problem | Fix |
| --- | --- | --- | --- |
| 3.1 | `includes/Admin/MetaBox.php:299` | `get_posts( posts_per_page => -1 )` per blog loads all postmeta and terms. | `update_post_meta_cache => false`, `update_post_term_cache => false`. |
| 3.2 | `includes/Admin/PostTag/Classic.php:132` | Unbounded `get_terms` loads all term meta per blog. | `fields => id=>name`, `update_term_meta_cache => false`. |
| 3.3 | `includes/Admin/CustomColumn.php:84` | One non-autoloaded `get_option` per list row, `Icon::create()` per blog and row. | Prime `msls_<id>` options for the visible rows (`wp_prime_option_caches` behind `function_exists`); resolve the content type once. |
| 3.4 | `includes/RestApi/RestApi.php:521` | `Tax::create()` per term: one query each plus pointless `is_category()` checks. | Prime term options, use `new Tax()`. |
| 3.5 | `includes/RestApi/RestApi.php:272`, `:508`, `:591` | `create_translation` switches to the source blog three times and computes both languages twice. | One switch, pass the languages down. |
| 3.6 | `includes/ContentImport/ImportCoordinates.php:54` | `validate()` re-fetches the source post and both languages that `handle_import` just computed. | Skip the re-fetch when `source_post` is already a `WP_Post`; keep `validate()` for `import_content()`. |
| 3.7 | `includes/Admin/TranslationPicker/Page.php:146` | A throwaway `Table` (with its own switch) only to read the columns. | Static column list. |

### 4. Duplication and dead code

| # | Location | Fix |
| --- | --- | --- |
| 4.1 | `Admin/MetaBox.php:191` (`render_select`) and `:334` (`render_input`) | One private helper for the shared setup and per-blog loop. |
| 4.2 | `Admin/MetaBox.php:506` and `Admin/PostTag/PostTag.php:269` (`maybe_set_linked_*`) | One method in `Admin\Main` with a lookup callable. |
| 4.3 | `Admin/MetaBox.php:44` and `Admin/PostTag/PostTag.php:36` (AJAX suggest) | Shared skeleton, read the blog ID once. |
| 4.4 | `RestApi/RestApi.php:378` and `Admin/TranslationPicker/Table.php:161` | One untranslated-posts query builder; one status constant; `Table::PER_PAGE` reuses `Page::PER_PAGE_DEFAULT`. |
| 4.5 | `RestApi/RestApi.php:580` (`establish_link`) | Reuse `LanguageArray` as `Main::save` does. |
| 4.6 | `Options/Query/{Day,Month,Year,Author}.php` (`has_value()`) | Implement once in `Query` with an abstract `count_posts(): int`. |
| 4.7 | `Options/Tax/Tax.php:101`, `Options/Query/Query.php:69` (`get_permalink()`) | `return $this->get_translation_permalink( $language );` |
| 4.8 | `ContentImport/Importers/*Importers.php:23` (`details()`, five copies) | Implement in `ImportersBaseFactory` with an abstract `name()`. |
| 4.9 | `ContentImport/ContentImporter.php:167`, `:421`, `:190` | One `is_import_request()` using `Fields::FIELD_MSLS_IMPORT`. |
| 4.10 | `Admin/PostListActions.php:69`, `Admin/TranslationPicker/Page.php:350` | Extend `Collection::get_plugin_active_blogs()` with an exclude-current option. |
| 4.11 | `Admin/Admin.php:66`, `MetaBox.php:30`, `CustomColumn.php:25`, `CustomFilter.php:28`, `PostTag/PostTag.php:114` | Use `Main::create()`; `RestApi::init()` creates one instance instead of four. |
| 4.12 | `Admin/MetaBox.php:145` (`add`) | Hoist `msls_options()`, title filters and the `admin_footer` action out of the loop. |
| 4.13 | `Admin/MetaBox.php:448` (`get_create_new_link`) | Build the `Icon` once. |
| 4.14 | `Admin/CustomColumn.php:57` | Delete the unused ID and hardcoded `it_IT` on the header icon. |
| 4.15 | `ContentTypes/PostType.php:17`, `Taxonomy.php:79` | `PostType` computes `get()` twice; `acl_request()` re-runs `get_request()`. |
| 4.16 | `Frontend/Output.php:138` | Use `$this->collection` instead of `msls_blog_collection()`. |
| 4.17 | `ContentImport/LogWriters/AdminNoticeLogger.php:51` | One `code_list()` helper for the three copied blocks. |
| 4.18 | `ContentImport/Importers/PostThumbnail/Linking.php:137` | Remove the dead `\|\| $found`. |
| 4.19 | `RestApi/RestApi.php:61` | `msls_translation_picker_last_source` is written but never read: use it as the default source in `Page::render` or drop the hook. |
| 4.20 | `Registry/Registry.php:24` | Operate on `self::$arr` directly; deprecate `instance()`. |

## Work packages

1. **Cache keys** (1.1, 1.11). Done: `SqlCacher` keys every result by its
   query arguments and the group's `last_changed` value, which
   `SqlCacher::invalidate()` resets on `clean_post_cache` and whenever an
   `msls_*` option is added, updated or deleted. The `LIKE` patterns are
   escaped and `TranslatedPostIdQuery` skips `msls_term_*`.
2. **Content import correctness** (1.2 to 1.6, 1.8, 3.6, 4.8, 4.9, 4.17, 4.18).
   Start with 1.4: the other import fixes depend on a predictable current blog.
   Bugs done: every importer pairs each `switch_to_blog()` with its own
   `restore_current_blog()`, and `MslsUnitTestCase::track_blog_switches()` /
   `assert_blog_switches_balanced()` check it. `PostThumbnail\Linking` now
   sets the thumbnail when it reuses an existing attachment too (this also
   resolves 4.18). Dropped: 3.6 (every repeated lookup is a cache hit, and `validate()`
   must stay for callers of the public `import_content()`). Done: existing attachments are matched by
   `_msls_linked` instead of their title.
3. **Frontend hot path** (2.1 to 2.9).
   Done: 2.3 (flag maps cached per file, `msls_get_flag_url()` uses
   `msls_options()`), 2.4 (`check_base` registered once per class), 2.6
   (date and author counters count only `post`, with date ranges that use
   `type_status_date`). Not done, gain too small for the static state they
   add: 2.5, 2.7, 2.8, 2.9. Waiting for measurements: 2.1 (switcher and
   hreflang differ in hooks and fallbacks, not a pure refactor) and 2.2.
4. **Admin and REST performance** (1.7, 1.12, 3.1 to 3.5, 3.7).
   Done: 1.12 (`msls_admin_caps` also gates the menu entry and saving),
   3.1 (no meta or term caches for the post select), 3.2 (terms loaded as
   `id=>name`), 3.3 (the post list primes the `msls_<id>` options and the
   linked posts per blog), 3.4 (one terms query and one option query).
   Not done, gain too small: 3.5 (`switch_to_blog` without a query; would
   change the signature of the protected `prepare_taxonomies()`), 3.7
   (`get_object_taxonomies()` reads the in-memory registry).
5. **Consolidation** (section 4, the rest of section 1).
   Done: 1.9 (`LanguageArray::$arr` defaults to an empty array; only
   reachable from code that calls `get_arr()` on an empty instance), 1.10
   (Label, Checkbox and Option escape once in `render()`).
   Done: 4.10 (`get_plugin_active_blogs( true )` leaves out the current
   blog), 4.12, 4.13.
   Done with the ponytail audit: 4.1 to 4.8, 4.9, 4.11, 4.14 to 4.17, 4.20,
   1.7 (fixed by 4.1), the unused `@wordpress/e2e-test-utils`. Dropped:
   replacing `uglify-js` with `wp-scripts`, whose build cleans `assets/js`
   and deletes the committed `index.php`.

## Compatibility

- Keep every public method, hook and template function. Public methods without
  internal callers are deprecated with `_deprecated_function()`, not removed:
  `Options::get_slug()`, `Registry::instance()`, `Icon::set_src()`,
  `Icon::get_img()`, `Main::delete()`, `CustomColumnTaxonomy::delete()`, the
  `ImportLogger` getters.
- `Blog::__construct()` gets an optional argument only.
- The `msls_content_import_*` filters and the `ImportersFactory` / `Importer`
  interfaces stay as extension points.
- `/msls/v1/untranslated-posts` stays: documented in `docs/hooks.md`.
- `Container` / `ServiceContainer` stay: deliberate groundwork.
- 2.2 skips `blog_option_*` filters; mention it in the changelog.

## Tests

- PHPUnit for each bug in section 1, written to fail before the fix (1.1: two
  languages in one request return different ID sets; 1.3: no selection picks
  the first importer; 1.4: `get_current_blog_id()` after `Relations::create()`
  equals the destination).
- PHPUnit with a counter on `switch_to_blog` for 2.1 and 2.2.
- `npm run playwright:local` after work packages 3 and 4: the switcher, hreflang
  and meta box specs cover the changed paths.

## Non-goals

- New features or new hooks.
- Raising the PHP or WordPress floor.
- Rewriting the admin UI (see `dataviews-migration.md`).

## Open questions

1. 4.19: wire up the last source blog or drop the hook?

## Related docs

- `docs/hooks.md`
- `docs/specs/archive-links.md` (touches `check_for_blog_slug()` and
  `Term::check_base()`, coordinate with 2.4 and 2.5)
