# Changelog

All notable changes to `b13/reading-time` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.2] — 2026-12-10

### Changed

- **Set documentation, repository and issue links in TER.** The publish
  workflow updates them from `composer.json` after each release, and on
  manual dispatch.
- **TER upload comment from the GitHub release.** The publish workflow takes
  the notes of the GitHub release for the tag as the comment on TER.
- **New extension icon.**

### Documentation

- **Updated screenshots** of the **Reading Time** section in the page
  properties.

## [1.0.1] — 2026-12-07

### Documentation

- **Screenshots in How It Works.** The chapter now shows the **Reading Time**
  section of the page properties, once with the calculated value and once with
  the manual override switched on.
- **Documentation on b13.com.** The README links the rendered documentation
  with screenshots and changelog at
  [b13.com/typo3-extensions/reading-time](https://b13.com/typo3-extensions/reading-time/documentation).
  `Documentation/` in this repository stays the complete source.

## [1.0.0] — 2026-12-03

First public release.

### Added

- **Reading time calculated from the rendered main content.** A listener on the
  frontend render counts the words of the page's main content and stores the
  minutes in `pages.tx_readingtime_minutes`. Sidebar, header, footer, and
  navigation are never counted.
- **Three extraction modes.** A TypoScript content object for the main column
  (default, shipped in the `b13/reading-time` site set), a CSS selector on the
  rendered HTML, or the `tt_content` text fields straight from the database.
- **Recalculation when content changes.** Creating, changing, moving, copying,
  translating, deleting, or restoring a content element on an active page sends
  one recalculation request per page and language when the DataHandler run is
  finished, so the fresh value is in the page properties right after saving.
  Changing the backend layout of a page recalculates it in every language it
  exists in. Workspace changes and imports are skipped.
- **Calculation only on signed requests.** A middleware recognizes the
  recalculation request by a token bound to page, language, and a two-minute
  expiry, and renders it without the page cache. Regular visits never
  calculate or write, and cannot bypass the page cache.
- **Fresh frontend output.** When the minutes change, the page cache of the
  page and the cache tag `tx_readingtime` are flushed. Add the tag to lists that
  show the reading time of other pages.
- **`reading-time:recalculate` command** to fill existing pages after
  installation, or to recalculate selected page ids.
- **Manual override.** Editors can switch a page to manual; from then on no
  automatic trigger writes the minutes again. The **Recalculate** button offers
  the computed value as a suggestion that is applied only after confirmation.
- **Per-language values.** Each translation carries its own minutes and word
  count on its translated `pages` row.
- **Per-site settings.** Reading speed, minimum minutes, image surcharge,
  extraction mode, CSS selector, main-content columns, save trigger, and per-page
  opt-in are site settings, with the extension configuration as an
  installation-wide fallback for sites without the site set.
- **Activation by Page TSconfig.** `tx_readingtime.doktypes` decides per page
  tree which page types show the fields and are calculated.
- **Main-content columns per page type or backend layout.** Page TSconfig
  `tx_readingtime.colPosList` overrides the site setting for a page, so a
  condition on `page["doktype"]` or `page["backend_layout"]` can count other
  columns. Works in the `typoscript` and `fields` modes.
- **Backend fields** as a **Reading Time** section in the **Metadata** tab of
  the page properties, with an in-place **Recalculate** button that refreshes
  minutes, word count, and the time of the last change. The button requires
  the same rights as editing the page properties.
- **Backend labels in English and German.**
- **Writes only on change.** A recalculation writes only when the word count or
  the minutes actually changed.
- **Configuration problems never zero a page.** A missing TypoScript object, an
  unsupported CSS selector, or no matching element keeps the stored value and
  logs a message.
- Support for TYPO3 v13.4 LTS and v14.

### Documentation

- README and `Documentation/` chapters on installation, how it works, content
  extraction, and configuration, plus `SECURITY.md`.

### Known Limitations

- Values always describe the live workspace; changes in a workspace are
  recalculated when they are published.
- Words are counted by splitting on whitespace, which undercounts Chinese,
  Japanese, and Korean text.
- Calculation needs the server to reach its own frontend under an absolute site
  base URL.
