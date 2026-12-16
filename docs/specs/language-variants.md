# Spec: Several blogs with the same locale (language variants)

Status: draft, not started. Owner: @lloc. Issues: #623 (same root cause: #112, #180).

## Goal

Two or more blogs in one network can use the same WordPress locale and still
belong to the same translation group. Primary case: a `de_DE` blog in standard
German next to a `de_DE` blog in *Leichte Sprache* or *Einfache Sprache*. The
same mechanism covers #112 (one `en_CA` blog per Canadian province).

## Current behavior (verified on `42284ebf`)

MSLS identifies a blog by its locale, read from `WPLANG`
(`Collection::get_blog_language()`, `includes/Blog/Collection.php:335`). That
string is the key everywhere:

| Place | Code | Effect with two `de_DE` blogs |
| --- | --- | --- |
| Blog lookup | `Collection::get_blog()` / `get_blog_id()` (`includes/Blog/Collection.php:155`, `:175`) | first match wins |
| Stored links | `msls_<id>` option, `locale => object_id` (`Data\LanguageArray`) | both blogs write the same key |
| Admin input | `msls_input_<locale>` (`Component::INPUT_PREFIX`), parsed in `Main::get_input_array()` (`includes/Admin/Main.php:77`) | one field for both blogs |
| Post list filter | `TranslatedPostIdQuery` matches `"<locale>"` in option values (`includes/Db/Query/TranslatedPostIdQuery.php:23`) | cannot tell the blogs apart |
| hreflang | `HrefLang` (`includes/Frontend/Map/HrefLang.php:27`), dedupe in `Output::get_alternate_links()` (`includes/Frontend/Output.php:152`) | second blog dropped |
| REST / content import | `get_blog_language()` + `get_blog_id( $lang )` (`includes/RestApi/RestApi.php:587`, `includes/ContentImport/MetaBox.php:65`) | resolves to the wrong blog |
| Public API | `msls_get_blog( $locale )` (`includes/api.php:98`) | first match wins |

Workaround today: give the second blog a different real locale (for example
`de_DE_formal`). That changes the loaded translations and is no fix for
Leichte Sprache.

## Rejected approaches

- **New locale via `get_available_languages`** (option a in the issue
  discussion): WordPress and every plugin would need translation files for a
  locale that does not exist on wordpress.org. There is no fallback to `de_DE`.
- **Registering Leichte Sprache as a locale on wordpress.org**: out of our
  hands and not standardized (no BCP 47 subtag).
- **Keying by blog ID**: would make the stored data meaningless across
  networks and require migrating every `msls_<id>` option. The variant key
  below needs no migration.

## Proposed solution

### A. Per-blog variant setting

- New field `language_variant` in the blog's `msls` option, rendered next to
  `blog_language` on the settings page (`Admin::blog_language()`,
  `includes/Admin/Admin.php:381`).
- Allowed value: empty, or 1 to 8 lowercase ASCII letters/digits
  (`/^[a-z0-9]{1,8}$/`). That is exactly a BCP 47 private-use subtag, so the
  value can go into hreflang unchanged (see D).
- `WPLANG` is not touched: the blog keeps loading `de_DE` translations.

### B. Language key = locale + variant

- Key format: `<locale>` without a variant, `<locale>-<variant>` with one
  (`de_DE-easy`). WordPress locales never contain `-`, so a key can always be
  split back. `-` survives in `$_POST` names (PHP only mangles `.`, space, `[`).
- Invariant: **no variant means key === locale**. Existing installations and
  stored `msls_<id>` options are unaffected; no migration.
- `Blog::get_language()` and `Collection::get_blog_language()` return the key.
  All lookups, stored links, `msls_input_<key>` fields and
  `TranslatedPostIdQuery` keep working unchanged (the query matches the quoted
  key, so `"de_DE"` does not hit `"de_DE-easy"`).
- New `Blog::get_locale()` / `Collection::get_blog_locale()` return the plain
  locale for the consumers that need it:
  - `Blog::get_alpha2()` (`includes/Blog/Blog.php:114`)
  - flag lookup (`Admin\Icon`, `msls_get_flag_url()`)
  - language names on the settings page and in the admin columns
  - `HrefLang` (see D)

  Audit every `get_language()` / `get_blog_language()` call (list above plus
  `Admin\MetaBox`, `Admin\CustomColumn`, `Admin\PostTag\*`,
  `Admin\TranslationPicker\*`, `ContentImport\*`) and decide key or locale
  per call. Rule of thumb: identity and storage use the key, presentation of
  the language itself uses the locale.

### C. Duplicate detection

Two blogs with the same key are still a collision. The settings page shows an
admin notice when another blog in the network already has the same key, and
saving a duplicate variant is rejected with a settings error.

### D. Frontend output

- Switcher: the variant blog needs a distinguishable label. The existing
  per-blog description setting covers that; the variant does not change the
  flag.
- hreflang: a variant blog prints `<lang>-<REGION>-x-<variant>`
  (`de-DE-x-easy`). `HrefLang::get_hreflang()` must build this from locale and
  variant instead of splitting the key on `_`. `msls_head_hreflang` still
  overrides it.
- `<html lang>` stays the plain locale (WordPress core), so screen readers
  keep reading German.

## Compatibility

- Add-ons calling `get_language()` / `msls_get_blog()` see no change unless a
  variant is configured. With one, they receive the key. Document this in
  `docs/api.md` and the changelog.
- Filters `msls_blog_collection_get_blog`, `msls_blog_collection_get_blog_id`
  receive the key. Document it in `docs/hooks.md`.
- Removing a variant from a blog later orphans its stored links under the old
  key. Out of scope; a WP-CLI rename command could follow.

## Tests

- PHPUnit: key building/splitting, validation of the variant, `get_blog()` /
  `get_blog_id()` with two `de_DE` blogs, `get_input_array()` with
  `msls_input_de_DE-easy`, `HrefLang` output for variant blogs, duplicate
  detection.
- PHPUnit: no variant configured produces the exact current output
  (regression guard for the invariant in B).
- Playwright: seed a third subsite with `de_DE` + variant `easy`, link a post
  across all three, assert switcher entries and hreflang tags.

## Non-goals

- Generating or simplifying content (see the Easy Language plugin).
- Editorial sync between standard and simplified versions.
- Variants for anything other than blogs (no per-post variants).

## Open questions

1. hreflang for variants: `de-DE-x-easy` (valid BCP 47, but Google only
   accepts language + region and ignores the tag), or leave variant blogs out
   of hreflang by default? Recommendation: print the private-use tag, keep it
   filterable.
2. Should the variant be a free slug or a fixed list (`easy`, `plain`, …)?
   Recommendation: free slug; #112 needs province codes.
3. Is `x-default` allowed to point to a variant blog? Recommendation: no.

## Related docs

- `docs/api.md` (`msls_get_blog()`, `msls_get_permalink()`)
- `docs/hooks.md` (`msls_blog_collection_get_blog*`, `msls_head_hreflang`)
