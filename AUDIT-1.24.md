# Audit: Postlinkly for Teme against Teme 1.24.1

Updates the rebuild audit written for Teme 1.9.1 (contracts 1.9.0). Checked
2026-12-11 against tag `v1.24.1` (read from git; balafama still runs 1.23.0),
plus a live test on balafama (1.23.0, 6,654 published articles). Where Teme's
guides, references or contracts disagree with this file, they win.

## Will it run on 1.24.1?

Yes. No contract the plugin imports changed or was deprecated between 1.9.1
and 1.24.1; every manifest key it uses still exists. Two things are wrong:

1. **Link counting (must-fix, postlinkly-for-teme#1).** Confirmed live: "car"
   was counted twice (once inside a longer word); the editor found one whole
   word and **Use** did nothing. `apply-change.ts` is identical in 1.23.0 and
   1.24.1.
2. **`tests/Support/FakeJobContext.php`** lacks `summary(string)` and
   `permissions(): list<string>` (both since 1.9.0), so tests using it fatal.
   The other fakes are complete.

## The editor's counting rules (`applyLink`, unchanged since 1.3.3)

- Each text node on its own, in document order, headings included.
- Skip nodes with a `link` or `code` mark, and nodes inside a `codeBlock`.
  Bold, italic and other marks still count.
- Fold both sides with `toLocaleLowerCase('en-US')`; map back through the
  original string so length-changing letters (İ) don't shift the link.
- A hit counts only on whole-word edges: the character before and after,
  inside the same node, must not be `\p{L}` or `\p{N}`. A node boundary is an
  edge.
- Resume at `at + phrase.length` after every hit, counted or not.
- A phrase split across formatting never matches (#538, closed as a limit).
- `SuggestedChange::link`: phrase 1–200 characters, occurrence 1–50.
- A match number past the last match shows "The phrase isn't in the article
  any more" (temecms/teme#1144).

## What changed since the 1.9.1 audit

| Audit point | On 1.24.1 |
|---|---|
| Hooks queue a debounced `read-item` job (`QueueOptions`) | Still the way; the job is sent after the save commits. |
| Delete the "no person" workaround (W3) | Still right, and now simpler: see `ItemBodyReader` below. |
| `summary()` / `JobFailed::permanently()` | Still right. Since 1.15.1 a one-try job cut off by an update runs again once (`attempt()` = 2), so `IndexSite` and `FindLinks` must be safe to run twice. |
| Panel rows, action fields with `saved` values | Still right. Action fields also take `items` and plugin-supplied choices. |
| Tools area (`menu: "tools"`, figures, actions, automatic Settings tab) | Still right. 1.23.1: buttons with `confirm` now ask first. |
| List filter, list actions, badge column | Still right (filter: 2–20 options, text columns, btree index leading with the filter column). |
| Schedule from settings (`enabledBy`, `everyFrom`) | Still right; intervals now include 2, 3, 6 and 12 hours. |

## Walls that are gone

- **Read a published body (W2, #855): closed in 1.11.0.**
  `ItemBodyReader::body($itemId)` returns the published revision's document
  with no person needed; it refuses drafts, private, scheduled, trashed and
  bodies over 1 MB with `ReadRefused`. Index targets with it instead of
  `draft()`; keep `draft()` for the article being edited. This also ends W3.
- **A plugin's own field on posts and pages (W5, #856): closed in 1.11.0.**
  `contributes.searchSection` with `types: ["*"]`; read and write as `own`.
  Target keywords are now buildable.
- **Hook titles (#847): fixed in 1.10.1.**
- **Folder plugin `vendor/` (#542): documented.**
- **Testing kit bodies (#857): closed 2026-12-11.** The kit is now Pest ^5.2
  on a real Teme site (`plugin()->panel($id)->view($item)`, `runJob()`,
  `runSchedules()`, `->area()`, `->statusChecks()`). Re-check W4 against it.

## Still open

- #540: the nth match moves when the person types between Find links and
  **Use**. Keep re-placing on save (`placeWaitingAgain`).
- #541: `applyLink` has tests in Teme (`apply-change.test.mjs`) but no shared
  fixtures for plugins; copy its cases into our tests.
- #1144: the misleading "phrase gone" message.
- #122: embeddings. 1.19.0's `meaning.read` (`SiteMeaning::nearItem()`,
  `nearText()`) is a route for topic-aware ranking, once an administrator
  switches Meaning on.

## Not in Teme (design work for us, postlinkly-for-teme#2)

No bulk "use selected" for panel suggestions, no link from a panel to the
plugin's settings, no index-progress UI beyond status checks. The Tools area
and panel rows cover the last two on our side.

## Found in the live test, outside this audit

- Off-topic suggestions from stem-only title matches (postlinkly-core#1):
  radiators → radiation, leather moisture → skin care.
- One index run reads at most 2,000 articles; a 6,654-article site needs four
  hourly runs for its first pass.

## Build order

1. `LinkLocator` counts exactly as above; tests from `apply-change.test.mjs`'s
   cases (cat/category, code block, İ, headings, bold). Fix `FakeJobContext`.
2. Index targets through `ItemBodyReader`; hooks only queue a debounced
   `read-item` job; delete the null-person path; make jobs safe to run twice.
3. `summary()` and `JobFailed::permanently()`.
4. Panel rows and action fields with saved values.
5. Tools area (index figures, Read site action, Settings tab) and settings-
   driven schedule.
6. List filter, bulk/row action, badge column.
7. Target keywords through `searchSection`.
8. Move feature tests to the real-site kit; keep fakes for unit tests.
9. Later: topic-aware ranking (`SiteMeaning` or engine work, postlinkly-core#1)
   and the UI/UX design pass (#2).
