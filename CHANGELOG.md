# Changelog

All notable changes to Postlinkly for Teme. Versions follow semantic versioning.

## 1.1.0 (2026-12-11)

Brought up to date with what Teme offers plugins since 1.11, after the first
test on a site with thousands of articles. Needs Teme 1.11 or later.

### Fixed

- A suggested link no longer does nothing when its words also appear inside
  a longer word ("car" in "care") or in a code block. Matches are counted
  exactly as Teme's editor counts them: whole words, outside code, with
  letters such as "İ" kept in place.

### Added

- **Link suggestions** under Tools: how many articles it can link to, how
  many are read and how many still wait, and how many suggested links people
  used, with **Read the whole site again** and the settings beside them.
  Editors can open it.
- Rows in the editor panel: the articles it can link to, whether the site is
  still being read, when links were last looked for, and what was used or
  discarded in this article.
- Two fields on **Find links**, starting from the site's settings: how many
  suggestions to find, and how many paragraphs to leave alone.
- A **Link suggestions** column and filter in the Posts and Pages lists
  (Read, Waiting, Not a target), and **Read again for link suggestions** for
  one post or several.
- Settings for whether, and how often, the whole site is checked for changes
  publishing didn't report.

### Changed

- Articles are read from their published text, the words visitors see,
  rather than their latest draft. Saving a draft no longer changes them, and
  a scheduled publication is read as soon as it goes live.
- Publishing, and saving an article with suggestions waiting, now hand the
  work to the background, so saving never waits for it.
- Reading the whole site keeps going until every article is read, instead of
  reading 2,000 an hour.
- Each job ends with a plain summary of what it did, and a job that can
  never work stops without offering a retry.

## 1.0.0 (2026-11-18)

First version: Find links in the editor suggests internal links to published
articles, from words already in the text, and each suggestion is used or
discarded by the person.
