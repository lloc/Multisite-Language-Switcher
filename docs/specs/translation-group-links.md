# Spec: Keep the whole translation group when adding a translation

Status: draft, not started. Owner: @lloc. Issue: #147 (closed PRs #148, #149).

## Goal

Linking a new translation to an existing post or term adds it to the whole
group. Every member of the group ends up pointing at every other member,
whichever of the three entry points created the link.

## Current behavior (verified on `0c68ee75`)

Scenario from #147: blogs `da_DK`, `nb_NO`, `en_US`. Post A on DK, "+" creates
N on NO (group {DK, NO} is correct), then "+" on N creates E on EN.

| Post | Expected | Actual |
| --- | --- | --- |
| A (DK) | NO, EN | NO |
| N (NO) | DK, EN | EN (DK link lost) |
| E (EN) | DK, NO | NO |

So it is not only a missing link: N loses a link it had, and the group is left
asymmetric (A still points to N, N no longer points to A).

The three ways to link a new translation behave differently:

| Entry point | Code | Group handling |
| --- | --- | --- |
| "+" icon in metabox / term screen | `Admin\Icon` builds `post-new.php?msls_id=&msls_lang=`, read by `MetaBox::maybe_set_linked_post()` (`includes/Admin/MetaBox.php:507`) and `PostTag::maybe_set_linked_term()` (`includes/Admin/PostTag/PostTag.php:269`) | prefills **only the origin**, then `Main::save()` replaces each member's option with what the form posted |
| REST quick create | `RestApi::establish_link()` (`includes/RestApi/RestApi.php:580`) | **correct**: reads the source's links, builds the full map, saves it to every member |
| Content import | `ContentImport\Relations::create()` (`includes/ContentImport/Relations.php:65`) | `save( array( $lang => $id ) )` on both sides; `Options::save()` deletes first, so source and destination keep only each other |

### Why `save()` loses links

`Options::save()` (`includes/Options/Options.php:192`) is replace, not merge:
`delete()` then `set()`. `Main::save()` (`includes/Admin/Main.php:156`) builds
the map from `msls_input_<locale>` fields, which the metabox renders only for
languages present in `$mydata`. With the "+" prefill that is just the origin,
so the origin is rewritten to `{ current => new }`.

The "+" icon only appears for a language without a translation, so the current
language cannot already be taken in the origin's group.

## Proposed solution

### A. Prefill the full group on "+" (fixes the reported case)

In `maybe_set_linked_post()` and `maybe_set_linked_term()`, after the origin is
validated, copy the origin's own links into `$mydata` as well:

```
origin_options = new Post( origin_post_id )  // or the tax options, on the origin blog
for lang, id in origin_options->get_arr():
    if lang != current language and not isset( mydata->lang ):
        mydata->lang = id
mydata->origin_lang = origin_post_id
```

The metabox then renders a hidden `msls_input_<locale>` for each member, and
the existing `Main::save()` propagates the full map. No change to `save()`.
Capability checks stay where they are (`Main::save()` drops members the user
cannot edit).

Visible effect: the new post's metabox already shows all group members before
the first save, so the editor can still change them.

### B. Content import merges into the group

`Relations::create_source_to_local()` and `create_local_to_source()` build the
same full map `RestApi::establish_link()` builds and save it to every member.

Lazy option: move the body of `establish_link()` into one shared routine that
takes the options class (`Post` or the tax class), and call it from
`RestApi` and `Relations`. One implementation instead of three.

The `msls_content_import_relation_local_to_source_create` filter keeps its
signature and short-circuit semantics.

## Rejected approaches

- **Make `Options::save()` merge**: unlinking in the metabox relies on replace
  (an emptied field must remove the link). Breaks removal everywhere.
- **Fix in `Main::save()` by merging the origin's stored links**: same problem,
  a deliberately removed member would come back on every save.
- **PR #148 / #149**: closed; they also bundled the sortable-columns feature
  from #145.

## Compatibility

- Stored data format unchanged (`msls_<id>` option, `locale => id`).
- `msls_main_save` overrides are untouched: A only changes what the form posts.
- Sites with groups already broken by this bug are not repaired. A one-off
  WP-CLI repair command is possible but out of scope.

## Tests

- `TestMetaBox::test_maybe_set_linked_post_*`: origin with links to two other
  languages, assert all three appear in `$mydata`; a link in the current
  language is skipped; an existing `$mydata` value wins.
- Same for `TestPostTag::test_maybe_set_linked_term_*`.
- `TestRelations`: source already linked to a third language, assert source,
  destination and third member all get the full map.
- E2E (`local` project): the #147 scenario with the seeded de/it subsites plus
  the main site, checking the switcher on all three posts.

## Non-goals

- Repairing groups that are already inconsistent.
- The sortable flag columns from #145.
- Changing the "+" flow into an immediate link (the owner's comment on #147:
  the new draft stays editable before it is linked, which is intentional).

## Open questions

- Should the metabox visibly mark prefilled members as "from the origin's
  group" before first save, or is the normal select enough?
- `Relations` for terms (`ShallowDuplicating`) vs. posts: confirm the tax
  options class resolves `get_arr()` the same way before sharing the routine.

## Related docs

- #764, fixed by #765 (removing one member without breaking the group)
- `docs/hooks.md` (`msls_main_save`, `msls_content_import_relation_local_to_source_create`)
