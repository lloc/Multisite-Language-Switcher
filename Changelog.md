## Unreleased
* Add: the read-only REST field `msls_translations` on every supported post type, for example `/wp-json/wp/v2/posts/<id>`. It maps the locale of each published translation to its permalink ([#232](https://github.com/lloc/Multisite-Language-Switcher/issues/232)).
* Security: "Add from Translation" no longer lists the posts of a site the user cannot read when its ID is passed in msls_source, and offers only the source sites the user has access to, like the REST endpoint behind it.
* Add: the setting "Hint position" puts the "This post is also available in …" hint above or below the content. Below stays the default.
* Add: `Options::get_content_position()` and `Options::get_content_priority()`.
* Fix: the setting "Hint priority" had no effect, the hint was always added with priority 10. A value saved in the past applies after the update, so check the setting if the hint moves.
* Fix: generated excerpts on single posts and pages no longer contain the translation hint.
* Fix: other posts shown with their full content on a single post or page, for example in a Query Loop, no longer get the translation hint of that page.
* Fix: the autocomplete field in the metabox shows the ID of a linked post instead of its title when the user may not read that post.

## 3.2.0
* Add: the alternate links in `<head>` include an `hreflang="x-default"` entry when a page exists in several languages. This is on by default after the update. The new setting "hreflang x-default" in the advanced options chooses the target: automatically the main site of the network (or the first language when the main site has no translation), a specific site, or none. Use the same setting on every site of the network.
* Add: `Options::get_x_default()`, the constant `Options::X_DEFAULT_NONE` and `Output::has_x_default_filter()`.
* Add: `Options::get_translation_permalink()`, the permalink of a translation without the home page fallback, and `Options\Unlinker`.
* Change: WordPress 6.4 is the new minimum, because the admin post list and the quick create load the translation links with `wp_prime_option_caches()`.
* Change: `msls_output_get_alternate_links_default` now also runs for pages with several languages, and the array passed to `msls_output_get_alternate_links_arr` has the `x-default` entry as its last item. Code that adds its own `x-default` through that filter keeps working: MSLS then drops its own entry, so there is never a second one.
* Change: a callback on `msls_output_get_alternate_links_default` overrides the "hreflang x-default" setting. It receives the automatic tag and decides alone, and the settings page shows that the field has no effect.
* Change: alternate links are only printed with at least two languages. Before, a page without translations got a lone `x-default` link to itself, and `msls_output_get_alternate_links_default` was applied to it. `msls_output_get_alternate_links_arr` still runs, with an empty array.
* Change: `msls_get_permalink()` returns its `$preset` when the linked translation is not published. Before, it returned the home page of the other blog.
* Deprecated: `ImportLogger::get_levels_delimiter()` and `ImportLogger::set_levels_delimiter()`. The delimiter is always `/`.
* Fix: trashing a post from the post list, with a bulk action or in the classic editor removed the translation links of every post in its group, so the remaining translations lost their alternate links as well. Deleting a term did the same to its translations. Trashing no longer touches the links, so restoring a post brings them back. Deleting a post or term for good removes it from the links of its translations only and deletes its own link option, whichever way it is deleted: post list, block editor, REST API, WP-CLI, or the scheduled emptying of the trash ([#764](https://github.com/lloc/Multisite-Language-Switcher/issues/764)).
* Fix: a translation that is linked but not published (draft, pending, private, trashed) made the alternate links point to the home page of its blog, and `x-default` could point there too. Such a language is now left out of the alternate links. The language switcher still links to the home page ([#764](https://github.com/lloc/Multisite-Language-Switcher/issues/764), [#173](https://github.com/lloc/Multisite-Language-Switcher/issues/173)).
* Fix: each hreflang code is printed only once. When two blogs share a language, the first one wins. Before, the page got the same hreflang code with two different URLs, which search engines treat as conflicting.
* Fix: importing the post fields into an existing page or custom post type turned it into a post. The import now keeps the type of the source post ([#226](https://github.com/lloc/Multisite-Language-Switcher/issues/226)).
* Fix: importing a featured image with "Linking" reused any attachment of the target blog with the same title, even an unrelated file such as another `image.jpg`. It now reuses only the attachment that an earlier import created from the same source image.
* Fix: the content import could leave the request switched to another blog when an importer stopped early, for example on a featured image without metadata, so the rest of the request ran against the wrong site ([#769](https://github.com/lloc/Multisite-Language-Switcher/pull/769)).
* Fix: the page count of date and author archives included pages and attachments, so the switcher could link to a page the translated archive does not have. Only posts are counted now ([#770](https://github.com/lloc/Multisite-Language-Switcher/pull/770)).
* Fix: with a persistent object cache, the results of the plugin's database queries were cached without their arguments and never cleared, so a query could return the result of an earlier one or stay outdated after a link changed. Results are now cached per query and dropped when a translation link or a post changes. The search for translated posts no longer matches term links, and `LIKE` patterns are escaped ([#768](https://github.com/lloc/Multisite-Language-Switcher/pull/768)).
* Fix: labels and checkboxes on the settings page escaped their values twice, so a `&` showed up as `&amp;`.

## 3.1.1
* Security: the AJAX suggestions of the post and term metaboxes check `edit_posts` on the blog they search and leave out posts the user may not read. Before, any logged-in user could list the titles of drafts and private posts on every blog of the network.
* Security: saving the translation links only touches posts and terms on other blogs the user can edit. Before, an author could overwrite the translation links of any post in the network. Reported by [kta1kri](https://github.com/kta1kri).

## 3.1.0
* Add pagination to the links of the switcher: a visitor on page 3 of an archive is sent to page 3 of the translated archive instead of the first page. That applies to the pages of an archive as well as to the pages of a post which is split by `<!--nextpage-->`.
* Add `Options::get_max_pages()` to the whole options hierarchy, together with the `Options::PAGINATION_ARCHIVE` and `Options::PAGINATION_SINGLE` constants. A page is only added when the other blog has it, so a link which would be out of range still points to the first page.
* Add `msls_preserve_pagination` to switch the feature off, `msls_pagination_max_pages` to correct the number of pages MSLS calculates, and `msls_pagination_get` to adjust the finished link. All three are documented in `docs/hooks.md`.
* Add `msls_translation_picker_menu` to hide the "Add from Translation" entry in the menu of a post type, and `msls_translation_picker_button` to hide the button next to "Add New". Both receive the post type, so a network which only translates pages can keep the entry points there and drop them everywhere else.
* Fix: the "Add from Translation" entry sat between "All Posts" and "Add New", which looked like broken styling. It now follows "Add New", or "All Posts" when "Add New" is missing.
* Fix: PHP 8.4 raised deprecation notices on every request. They came from the bundled PHP-DI 6.4, which declares its helper functions with implicitly nullable parameters and loads them through the autoloader on every page load. The 6.4 series is unmaintained and PHP-DI 7 requires PHP 8.0, so the library has been replaced by a small container of the plugin's own.
* Fix: three parameters of the content import were declared as implicitly nullable, which PHP 8.4 deprecates as well.
* Internal: `Container::get()` returns a `lloc\Msls\ServiceContainer` instead of a `DI\Container`. It reads the same `config.php` and resolves closures, plain values, and class names.
* Internal: `OptionsInterface` is unchanged, so a custom implementation keeps working and simply gets no page appended.

## 3.0.3
* Fix: the plugin required PHP-DI 7, which needs PHP 8.0, while MSLS itself declares PHP 7.4 as its minimum. PHP-DI is back on the 6.4 series, so an installation on PHP 7.4 can resolve the dependencies again.
* Internal: declare `Requires PHP: 7.4` in the plugin header so WordPress blocks activation on older PHP versions, and check the production dependencies against PHP 7.4 in CI.

## 3.0.2
* Fix: opening the settings page on a blog with more users than the "Reference user" dropdown shows raised a PHP notice, which landed in the error log and in services such as Sentry. The limit is now reported as a hint below the dropdown, where it belongs.
* Internal: detect the truncated user list from the query itself instead of calling `count_users()`, which drops a costly query from the settings page on blogs with many users.

## 3.0.1
* Fix: the WordPress.org deploy pushed the whole workspace instead of the built distribution.
* No changes to the plugin itself - the shipped code is identical to 3.0.0.

## 3.0.0
* Add Quick Create for translations: create the translated post straight from the editor metabox, or pick a source post on the new "Add from Translation" submenu (single and bulk), backed by a REST endpoint and switchable in the settings.
* Add `msls_quick_create_capability` so integrations can override the Quick Create permission checks, plus filters for the post data, the inserted post, the response, the untranslated-posts list, and the mapped taxonomy terms.
* Add filter hooks for the AJAX suggest results of the post and term metaboxes.
* Restructure `lloc\Msls\` into per-concern sub-namespaces (`Admin\`, `Blog\`, `ContentImport\`, `ContentTypes\`, `Frontend\`, `Link\`, `Options\`, `Registry\`, `RestApi\`). Every former flat `Msls*` class name keeps working through `lloc\Msls\Compat\Aliases`, registered from `includes/aliases.php`.
* Move the public helper functions into `includes/api.php` and make the `$attr` argument of `msls_get_switcher()` optional.
* Add a PHP-DI container for service construction, built on first use by `lloc\Msls\Container::get()`.
* Documentation: add a developer reference under `docs/` (public API, hooks, snippets, end-to-end testing, acknowledgements) and refresh the class and package diagrams.
* Fix: load the backwards-compatibility aliases and the `msls_*()` functions when the plugin file is included instead of on `plugins_loaded`, and keep the settings page slug handed to `msls_admin_register` at its pre-3.0 value. Add-ons such as MslsMenu load before the plugin and check `class_exists( 'lloc\Msls\MslsOptions' )` before registering anything, which silently disabled them — no add-on settings section, and no switcher in the nav menu.
* Fix: check authorization on the destination post during content import, and correct the ContentImporter permission and post type checks.
* Fix: do not fall back to `home_url()` for taxonomy and query archives.
* Fix: broken links on the page for the latest posts.
* Fix: several issues in the blog collection.
* i18n: close gaps in the WP-CLI messages and the Quick Create button title.
* Internal: strict typing throughout, PHPStan level 8 clean, `ABSPATH` guards, Plugin Check and PHPCS findings addressed, wp-env setup for local multisite development.
* Internal: add a Playwright end-to-end suite (admin, frontend and visual specs against wp-env, plus a read-only `live` smoke test) and run the local project on every pull request.
* Maintenance: numerous dependency updates.

## 2.10.1
* Fix: Deprecated function warning pointed to non-existent function.
* Documentation: update README.md code snippets to reflect new function names.

## 2.10.0
* Add prefixed public helper functions (msls_get_*, msls_the_switcher) with deprecation shims for legacy names to satisfy WPCS while staying backward compatible.
* Expose action hook names as constants for safer programmatic use.
* Accessibility: add aria-current="page" on the active language link.
* Fix: resolve path-related issue affecting asset/loader resolution.
* Internal: reorganized folders for clearer structure; include composer.json in release artifacts.
* Maintenance: numerous dependency updates (WordPress build tooling, Playwright/e2e utils, Node types, security bumps such as tar-fs, dotenv, js-yaml, express).

## 2.9.6
* Alternate links are now printed without the title attribute.
* Fix in ImportCoordinates

## 2.9.5
* Importer base and ImportCoordinates tested and refactored by @lloc in https://github.com/lloc/Multisite-Language-Switcher/pull/402
* Components fixed

## 2.9.4
* Fix: type casting for msls_id in render_option call

## 2.9.3
* Bugfix Welsh css flag

## 2.9.2
* Addressed some of the errors that were reported by PHPStan
* Upgrade of PHPUnit to version 10
* Raise coverage
* Plugin check workflow added and existing workflows updated
* Updated JS dependencies
* Fix for build script
* Security fixes
* Fix double output

## 2.9.1
* Suggest Field in Post Editor Metabox: This feature allows you to input either numeric or alphanumeric values. If you enter a number, it’s treated as a Post ID. If you enter text, the field will suggest posts with matching titles.

## 2.9.0
* Gato GraphQL integration with 3 new functions: msls_get_post, msls_get_tax and msls_get_query
* Bugfix - missing action call 

## 2.8
* Bugfix: Content filter
* Bugfix: Category link
* Bugfix: Filter _GET request
* lots of bugfixes, testing & refactoring
* Plugin Check issues addressed

## 2.7
* flags/labels in the adminbar works now for every user-role
* Block reorganized
* WordPress' compatibility changed to min 6.1
* PHP code-beautifier added

## 2.6
* WordPress 6.5 tested
* WooCommerce product categories regression fixed by @nowori
* Links to translate.wordpress.org added by @patriciabt
* lots of code improvements in tests and codebase
* Style loading in admin_bar reviewed
* Prevention of double output in taxonomy edit-screens
* CSS fix for fields in meta-boxes
* Fixes in code and documentation
* New API function `msls_blog( string $locale ): ?MslsBlog;`
* New API function `msls_blog_collection(): MslsBlogCollection;`
* Text labels of languages in the backend
* Set PHP 7.4 as minimum requirement
* Set WordPress 5.6 as minimum requirement
* Blavatar fix 

## 2.5
* CodeSniffer installed for compatibility check with PHP 8.1
* CSS/SVG Flags refreshed
* WordPress 6.3 tested
* Compatibility issue with PHP 8.1 regarding FILTER_SANITIZE_STRING
* Compatibility issue with E_NOTICE and PHPUnit 10
* Avoid notice on Appearance > Widgets admin page
* Language files reviewed
* Legacy tests removed
* Fix #192 MslsCustomColumn/MslsAdminIcon fatal error (props @nelgmo)
* Fix #184 - use type of post and not only request (props @arnowelzel)
* Adding filters for customizing the "hreflang" output in the page header (props @jacksoggetto)
* Improvements in code quality
* Secondary buttons from MetaBoxes removed
* Flags refreshed
* Tested with 5.9
* Bugfix for request

[...]

## 0.1
* First version
