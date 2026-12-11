# Findings: where the handbook or Teme got in the way

Kept while building. Two kinds of entry:

- **Handbook gap** (H): the handbook was missing something, wrong, or unclear.
- **Wall** (W): a socket this plugin needs does not exist yet. No wall was
  worked around by changing Teme; each says what was done instead.

Each entry has **Expected**, then **Did instead**. Numbers are stable, and new
ones are added at the end. The G-numbers are plan 043's, where each gap was
first listed. "Unverified" means not yet reproduced on the dev site (plan Task
8); when it is, the matching temecms/teme issue gets a comment.

## Handbook gaps

### H1. How a link suggestion's "nth match" is counted isn't written down (G1–G4)
- **Expected:** the editor-panels guide to say how
  `SuggestedChange::link($phrase, $itemId, $occurrence)` counts matches, since
  a plugin must count exactly the same way or the link lands on other words.
  The guide says only "counting only text outside links and code".
- **Found, by reading the editor's script during planning (DECISIONS D1):**
  - **G1, #536:** text inside a code block is counted, and can be linked. Only
    text with a `link` or `code` mark is skipped.
  - **G2, #537:** matching is a case-insensitive substring search, so "cat"
    matches inside "category".
  - **G3, #538:** a phrase must lie within one text node, so a phrase crossing
    bold or italic never matches.
  - **G4, #539:** the range comes from the lowercased text but uses the
    original phrase's length, which differs for characters like "İ".
- **Did instead:** count as the editor does, and place links only on whole
  words, inside one linkable node, outside code blocks and headings.
- **Status (2026-12-11):** Teme fixed #536, #537 and #539 in 1.3.3; #538 was
  closed as a documented limit. The editor now counts whole words only, skips
  code blocks, folds with `toLocaleLowerCase('en-US')` and maps positions
  back. The plugin kept the old rules until a live test on 1.23.0 showed a
  "car" suggestion doing nothing (postlinkly-for-teme#1); `LinkLocator` now
  counts exactly as `applyLink()` does, with a test per rule. The guide still
  doesn't spell the rules out; they live in `AUDIT-1.24.md`.

### H2. Whether a folder plugin's own `vendor/` is autoloaded isn't said (#542)
- **Expected:** the development-site guide to say whether a plugin loaded from
  `TEME_PLUGIN_PATHS` gets its own Composer dependencies.
- **Did instead:** installed the plugin through Composer, the guide's other
  route, so `postlinkly/core` is in the site's `vendor/` (DECISIONS D5).

### H3. An editor-panel action's payload keys aren't all named
- **Expected:** the editor-panels guide to name every key of the payload an
  action's job receives. It says the payload "holds the panel, the action,
  the item's ID, the revision the person saw, and the form's values", but
  shows only `itemId`.
- **Did instead:** Find links reads only `itemId`, and takes the revision
  from the draft it reads (`ItemSnapshot::$revisionId`), which is the one its
  suggestions must be placed for anyway.
- **2026-12-11:** Teme's code (`RunEditorPanelAction`) puts the form's
  values under `values`, by field key; Find links now reads `values.most`
  and `values.skip`. The guide still doesn't name the key.

### H4. A suggestion's id must be lower case, but Teme's item IDs are upper case
- **Expected:** to use a target's item ID in a suggestion's id. The guide
  says an id is "unique in the view"; only the contract's
  `Suggestion::ID` pattern (`^[a-z0-9][a-z0-9:._-]{0,63}$`) shows it must be
  lower case, while item IDs (ULIDs) are upper case.
- **Did instead:** ids are `link-` and the lower-cased target ID; the target
  ID is kept separately.

### H5. "The phrase isn't in the article any more" shows when the phrase is still there (temecms/teme#1144)
- **Seen:** on Teme 1.23.0, a suggestion whose match number is past the
  editor's last whole-word match (our counting bug, postlinkly-for-teme#1)
  is refused with that message, though the phrase is in the article.
- **Does until fixed:** nothing in the plugin; the real fix on our side is
  counting exactly as `applyLink()` does (postlinkly-for-teme#1).

### H6. "Has no saved message for this article yet" above filled-in fields (temecms/teme#1159)
- **Seen on balafama:** Find links' two number fields start from the site's
  settings (`saved`, no `savedAt`), and the panel still says Postlinkly has
  no saved message for this article.
- **Does until fixed:** nothing; giving a `savedAt` would claim the values
  were saved for this article, which they weren't.

## Walls

### W1. A link suggestion can't check that its place is still right (G5, #540)
- **Expected:** a way to say which sentence a link belongs in, so edits made
  after the job read the draft can't move it.
- **Did instead:** on every save, waiting suggestions are placed again or
  dropped. Unsaved edits before Use remain a risk.

### W2. No read of an item's published revision (G6; Teme SEO finding 13)
- **Did instead:** the index used each item's working revision.
- **Solved (Teme 1.11.0, #855):** `ItemBodyReader::body()` reads the
  published revision with no person; the index uses it since 2026-12-11.

### W3. A scheduled publication has no person to read the item as (G7; Teme SEO finding 8)
- **Did instead:** such an item was marked stale and read by the hourly job,
  as the administrator who enabled the plugin.
- **Solved:** reading the published body needs no person, so a scheduled
  publication is read like any other, in a queued `read-item` job.

### W4. The testing kit writes items with empty bodies (G8; Teme SEO finding 9)
- **Did instead:** tests use fakes of `ContentReader` that answer fixture
  documents.

### W5. A plugin can't add a field to an item (G9; Teme SEO finding 1)
- **Did instead:** target keywords are left out of 1.0.
- **2026-12-11:** `contributes.searchSection` now gives a plugin its own
  fields (#856, 1.11.0), but `ItemBodyReader::body()` drops them: `ItemBody`
  carries only the type's fields, and `own` exists only on a draft, which
  needs a person and isn't what visitors read. Filed as
  temecms/teme#1153. Link keywords wait for it.

### W7. A figures block can't say it isn't about a period (temecms/teme#1156)
- **Seen on balafama (Teme 1.23.0):** the Tools card's figures (articles
  read, waiting) describe the site now, but the page shows "Last 30 days"
  and a date range with a comparison above them, and changing the period
  changes nothing.
- **Does until fixed:** nothing; the figures ignore the period.

### W8. Editor panel suggestions can only be used one at a time (temecms/teme#1157)
- **Expected:** select all, use or discard the selected suggestions, and a
  clear result after a bulk use. The owner's first test asked for this.
- **Does until fixed:** nothing the plugin can do: core draws the panel's
  suggestions. The design in `workshop/Demo/postlinkly/` shows what it
  should look like.

### W6. The editor's link placement has no tests (G10, #541)
- **Did instead:** plan Task 8 checks it by hand in the dev site's editor.

### W9. A list cell holds one value (temecms/teme#1185)
- **Expected:** the WordPress plugin's Link profile cell: health dot, links
  in / out / external pills with icons, orphan warning, each opening the
  link report.
- **Did instead (1.2.0):** three columns, Links in, Links out and a Link
  health badge. External links are only in the Link report.

### W10. A plugin area's pages are tabs only (temecms/teme#1186)
- **Expected:** the pages as a sidebar, with a "More" group, as the design
  has it.
- **Did instead:** Overview, Link report, Orphaned posts, Broken links and
  Settings as Teme's tabs; the "More" pages wait.

### W11. Records can't be read-only (temecms/teme#1187)
- **Expected:** opening a Link report row shows its links, with no Save.
- **Did instead:** the row's `edit` opens the record with its links in
  text fields; `save()` refuses with a sentence saying links change by
  editing the posts.

### W12. Panel suggestions have only Use and Discard (temecms/teme#1188)
- **Expected:** "Never suggest this page", and − / + on the link text.
- **Did instead:** nothing; Discard hides a suggestion for that post only.

### W13. A plugin can't read an item's links (temecms/teme#1189)
- **Expected:** Teme's own link record, through a read socket.
- **Did instead:** the plugin parses each published body's link marks while
  it scans it, and keeps its own `postlinkly_links` table.

### W14. The area's name shows three times (temecms/teme#1191)
- **Seen on balafama:** the Overview's top bar, heading and plug mark all
  say "Postlinkly". Renaming the area ("Internal links") only moved the
  repeat to the top bar and heading, and a generic name can clash with
  another plugin's area, so the area keeps the plugin's name.
- **Does until fixed:** nothing; it waits for Teme to drop the mark when
  the names match and to show a trail in the top bar.

## Core

### C1. The engine identifies items by integer; Teme's IDs are strings
- **Did instead:** each indexed item gets an integer key in
  `postlinkly_items`. A string-ID-capable core would be a 2.0 question for
  `postlinkly/core`.

## Withdrawn

### X1. "An empty `TEME_PLUGIN_PATHS=` hangs every artisan command"
- Reported to the Teme session on 2026-11-18, and wrong. Teme already drops
  blank entries. The hangs and slow boots (77 s, then 20 s, then 4 s, all with
  the same settings) came right after Composer and npm wrote tens of
  thousands of files, and settled as Windows finished scanning them. A second
  guess, that Teme reads a plugin folder's dev `vendor/`, was also not borne
  out: removing it changed nothing. temecms/teme#543 (artisan waits forever
  when the database can't be reached) stands on the Teme session's own
  reproduction.
