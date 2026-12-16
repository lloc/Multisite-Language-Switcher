# Spec: Archive links built with the target blog's permalink settings

Status: draft, not started. Owner: @lloc. Issues: #399, #253.

## Goal

A link that MSLS builds for another blog of the network uses that blog's
permalink settings: its front (`/blog/`), its taxonomy bases (also custom ones
such as WooCommerce's `product_cat`), its author base, and its post type and
archive slugs. This holds for every link type: single posts, terms, author,
date and post type archives.

## Current behavior (verified on `0c68ee75`)

Two places switch to the target blog and call the core link functions through
the options object: `Blog\Blog::get_permalink()` (`includes/Blog/Blog.php:145`,
hreflang and `msls_get_permalink()`) and `Frontend\Output::get()`
(`includes/Frontend/Output.php:75`, the switcher).
`switch_to_blog()` switches the options and the database tables, but not
`$wp_rewrite` and not the registered post types and taxonomies. Core therefore
builds the target URL with the target's IDs and slugs, but with the
permalink structure of the blog that serves the request.

| Link | Built by | Structure used | Correction in MSLS |
| --- | --- | --- | --- |
| Category, tag | `Tax::get_term_link()` | source | `Term::check_base()` swaps the base by `str_replace` |
| Other taxonomies (`product_cat`, ...) | `Tax::get_term_link()` | source | none (#399) |
| Author | `Author::get_current_link()` | source | `check_for_blog_slug()`, which breaks it (#253) |
| Post type archive | `PostType::get_current_link()` | source slug, source front | none |
| Date archives | `Day/Month/Year::get_current_link()` | source | `check_for_blog_slug()` |
| Single post of a CPT | `Post::get_postlink()` | source | `check_for_blog_slug()` (front only) |

## Root causes

### 1. `WP_Rewrite` is not switched (#399)

- `get_term_link()` reads `$wp_rewrite->get_extra_permastruct( $taxonomy )`.
  The permastruct was registered on `init` of the serving blog, with that
  blog's base. WooCommerce reads the base from the per-blog option
  `woocommerce_permalinks`, so `angebots-kategorie` on the German blog stays
  `angebots-kategorie` in the link to the English blog, whose base is
  `product-category`.
- `Term::check_base()` (`includes/Options/Tax/Term.php:43`) fixes this only
  for `category` and `tag`. It reads the target base from the switched
  `category_base` / `tag_base` options and replaces the source base by string.
  `Tax::create()` uses plain `Tax` for every other taxonomy, which has no such
  correction.
- `get_post_type_archive_link()` reads `has_archive`, `rewrite['slug']` and
  `rewrite['with_front']` from the global `WP_Post_Type` object, which also
  belongs to the serving blog.

### 2. `check_for_blog_slug()` assumes only the main site has a front (#253)

`Options::check_for_blog_slug()` (`includes/Options/Options.php:532`) runs on
every `msls_get_postlink` for subdomain installs. It strips the prefix of the
**main site's** `permalink_structure` (for example `/blog`) from the URL and
adds it back only when the switched blog is the main site
(`is_main_site() && $options->with_front`, line 558).

In #253 both blogs use `/blog/%postname%/`. The author link to the non-main
blog `en.example.com` loses its `/blog/` and returns a 404. The check models
the `/blog/` that core forces on the main site of a **subdirectory** install
but runs only on subdomain installs, where every blog chooses its own
structure.

## Proposed solution

### A. Per-blog rewrite snapshot

Each blog stores what its own rewrite setup looks like, so another blog can use
it without loading that blog's plugins:

- option `msls_rewrite` (autoloaded, small) on every blog where MSLS is active,
- contents: `front`, `author_base`, `pagination_base`, `use_trailing_slashes`,
  the struct and `with_front` of every entry in `$wp_rewrite->extra_permastructs`,
  and for every public post type `has_archive`, `rewrite['slug']`,
  `rewrite['with_front']`,
- written on `generate_rewrite_rules` (every flush: permalink settings saved,
  plugin activation, WooCommerce permalink change) and on `wp_loaded` when
  the option is missing, so no request writes on its own once a snapshot exists.

### B. Apply the snapshot while switched

A small scope object, used in both places that switch to build a link:

1. after `switch_to_blog()`: call `$wp_rewrite->init()` (it re-reads
   `permalink_structure`, `category_base`, `tag_base` from the switched blog
   and resets `front`, `author_structure` and the date structures), then
   overwrite `extra_permastructs`, `author_base`, `pagination_base` and the
   post type rewrite properties from the target's snapshot,
2. build the link with the unchanged core functions,
3. before `restore_current_blog()`: put back everything it changed, including
   a second `$wp_rewrite->init()`.

Only the entries present in the snapshot are replaced. A taxonomy or post type
that the target does not register keeps the source's data, as today.

Without a snapshot on the target (MSLS not yet loaded there since the
update) the scope does nothing and the current corrections stay in effect.

### C. Retire the string corrections

With B in place, `check_for_blog_slug()` and `Term::check_base()` would apply
a second, now wrong, correction. Both stop running when the target blog has a
snapshot, and are removed in the next major. They are public methods
registered on `msls_get_postlink`: keep them as deprecated no-ops until then.

The pagination base comes from the snapshot too, which removes the exception
documented in `docs/hooks.md` (section `msls_pagination_get`).

## Compatibility

- `msls_get_postlink` and `msls_options_get_permalink` still fire, now with
  correct URLs. Sites that fixed the base or `/blog/` in one of them get a
  double correction. Changelog note, plus a line in `docs/hooks.md`.
- Third-party code that registers rewrite structures only on some requests
  (for example only on the frontend) produces an incomplete snapshot when the
  flush happens elsewhere. The snapshot only replaces what it holds, so the
  result is never worse than today.
- `$wp_rewrite->init()` while switched is safe for link building but must not
  leak: the scope always restores, also when a filter throws.

## Tests

- PHPUnit: the snapshot collects the listed properties; the scope applies and
  restores them (`$wp_rewrite` and the post type object equal before and after);
  no change without a snapshot.
- PHPUnit: `check_for_blog_slug()` and `check_base()` return the URL unchanged
  when the target has a snapshot.
- Playwright (`tests/playwright/specs/frontend/`): the global setup gives the
  `de` subsite a different category base, author base and a CPT with a
  different archive slug, then the spec asserts the switcher and hreflang
  links of the category, author and post type archives on the main site.
- A second wp-env run with `/blog/%postname%/` on every blog covers #253.
  wp-env is a subdirectory install; the subdomain case of #253 needs a unit
  test with `is_subdomain_install()` mocked.

## Non-goals

- Translating slugs of terms or posts (each blog keeps its own content slugs).
- The "Rewrites Settings" section in the MSLS settings: it shows the post type
  slugs read-only and stores `rewrite_<post_type>`, which nothing reads
  (`Options::get_slug()` is marked unused). See open question 2.
- Domain mapping and links to blogs of another network.

## Open questions

1. #399 says single products link correctly although `product` is a CPT with
   a different base on each blog. Reproduce with WooCommerce on wp-env before
   implementing: either WooCommerce corrects it in `post_type_link`, or the
   report is incomplete.
2. Rewrites Settings section: remove it, or let it show the target blogs'
   snapshots read-only as a diagnosis aid? Recommendation: remove it, together
   with `get_slug()`.
3. Snapshot on `generate_rewrite_rules` only, or also a WP-CLI command
   (`wp msls rewrite refresh --network`) for large networks after the update?

## Related docs

- `docs/hooks.md` (`msls_get_postlink`, `msls_options_get_permalink`, `msls_pagination_get`)
- `docs/e2e-testing.md`
