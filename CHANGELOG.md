# Changelog

All notable changes to Postlinkly for Teme. Versions follow semantic versioning.

## 1.2.0 (2026-12-12)

The site's internal links, as the WordPress plugin shows them: what links
where, what is orphaned, what is broken.

### Added

- Postlinkly records the links in every published article while it scans
  it: to other articles, and to other sites.
- **Postlinkly** in the Content menu:
  - **Overview**: internal links, orphaned posts, broken links and links per
    post, a chart of internal links over time, and **Scan the whole site**.
  - **Link report**: each post's links in, links out and links to other
    sites, most linked first; open a post to see each link and its words.
  - **Orphaned posts**: published posts no other post links to.
  - **Broken links**: links readers can't open, each with why.
  - **Settings**.
- In the Posts and Pages lists: **Links in**, **Links out** and **Link
  health** (Linked, Orphaned, Not scanned yet, Not included), a **Link
  health** filter, and **Suggest links** and **Scan for links** actions.
- Each suggestion in the editor says how strong a match it is: Strong, Good
  or Fair.

### Changed

- The editor panel's button is **Load suggestions**, and the panel says what
  it does and what it leaves out, in place of the reading figures.
- "Read" is now "Scan" throughout, and the Tools card with reading figures
  is replaced by Postlinkly's own pages.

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
