# Changelog

All notable changes to `b13/reading-time` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- The reading-time fields now live as a **Reading Time** section in the core
  **Metadata** tab instead of a dedicated tab inserted after the page title.
  The dedicated tab split the General tab wherever a project had added its own
  fields there; placing the palette in the shared Metadata tab avoids that.
- The per-page opt-in checkbox (`tx_readingtime_enable`) is shown **only when
  per-page opt-in is required** for the page's site (`requirePerPageOptIn`).
  Where it is not required the checkbox did nothing, so editors now see only the
  "Set reading time manually" switch (off = automatic, on = manual).

- **Activation is now driven by Page TSconfig** `tx_readingtime.doktypes`
  instead of a doktype list in the extension configuration. The reading-time
  fields are registered on all page types and shown only where a `displayCond`
  finds the page's doktype in that list; the same list gates the calculation.
  Because Page TSconfig merges per page tree, each site / sitepackage
  contributes its own doktypes — no central list in `settings.php` that must
  know doktypes from several sitepackages. `enabledDoktypes` is removed from the
  extension configuration and the site set settings; an empty/absent list means
  active nowhere. Adds `PageDoktypeActivation` and a `ReadingTimeDisplayCondition`
  TCA displayCond.

- **Per-site configuration.** All behaviour settings (`wordsPerMinute`,
  `minMinutes`, `imageSeconds`, `extractionMode`, `cssSelector`, `colPosList`,
  `enableAutoOnSave`, `requirePerPageOptIn`, `enabledDoktypes`) are now resolved
  per site from the `b13/reading-time` **site set settings** (`readingTime.*`),
  editable in the Sites module / `config/sites/<id>/settings.yaml`. This makes
  the extension multisite-aware — different sites can use different reading
  speeds, content columns and doktypes. The Extension Configuration keeps the
  same keys as the installation-wide **fallback**.
- New `ReadingTimeSettings` value object and `SettingsFactory` resolve the
  effective settings from a site, page id or request; the calculator, content
  extractor, activation service, listeners and recalculate controller now
  operate on the resolved per-site settings instead of the global config.
- `enabledDoktypes` keeps a dual role: the **global** Extension Configuration
  value drives the TCA field registration (which page types show the fields —
  a global, TCA-build-time decision), while the **per-site** value narrows
  which of those are actually calculated (empty inherits the global list).

### Removed

- The unimplemented `readingTime.contentSource` page-TSconfig cascade and its
  placeholder set `page.tsconfig`; main-content columns are set per site via
  `readingTime.colPosList`.

## [0.1.0] – 2026-06

Initial alpha release.

### Added

- Five fields on `pages`: `tx_readingtime_enable`, `tx_readingtime_manual`,
  `tx_readingtime_minutes`, `tx_readingtime_words`, `tx_readingtime_calculated_at`.
- `ReadingTimeCalculator` — multibyte-safe word counting, configurable words
  per minute, minimum-minutes floor, optional per-image surcharge.
- `ContentExtractor` with three extraction modes: TypoScript content object
  (default), CSS selector on rendered HTML, and backend field concatenation —
  plus shared normalization (strip script/style, strip tags, decode entities,
  collapse whitespace).
- `CalculateReadingTimeOnPageRender` listener on
  `AfterCacheableContentIsGeneratedEvent` as the single source of truth.
- `RecalculateOnContentChange` DataHandler hook firing a cache-bypassing
  internal frontend subrequest when content on an active page is saved.
- `ReadingTimePersister` writing via a direct DB connection, honouring the
  manual flag and only writing the minutes when they changed.
- `ActivationService` gate (doktype + optional per-page opt-in) governing both
  field visibility and the calculation listeners.
- `InternalRequestService` — token-signed, cache-bypassing FE subrequest per
  page and language.
- Backend FormEngine render type `readingTimeRecalculateButton` and AJAX route
  `reading_time_recalculate` for in-place recalculation without saving the form.
- Extension Configuration (`ext_conf_template.txt`) for words per minute,
  minimum minutes, image seconds, extraction mode, CSS selector, colPos list,
  auto-on-save, enabled doktypes, and per-page opt-in.
- `b13/reading-time` **site set** shipping `lib.readingTimeContent` and the
  `readingTime.contentSource` page TSconfig cascade. Sitepackages add it as a
  set dependency (or via the site config), following the TYPO3 v13/v14
  convention instead of globally injecting TypoScript.
- `ResultCache` bridging the frontend render and the backend AJAX recalculation
  so the **Recalculate** button can surface the freshly computed value — even on
  a manual page, where the persister does not write the minutes.
- Unit tests for the calculator, content normalization and the result cache;
  functional tests for the persister's manual-flag and change-detection
  behavior and for the recalculate controller's suggestion mapping.

### Fixed

- **500 error when saving records.** The DataHandler save-trigger hook
  (`RecalculateOnContentChange`) is instantiated by TYPO3 via
  `GeneralUtility::makeInstance()` with no arguments, so it must be a public
  service for the container to supply its dependencies — otherwise saving any
  record failed with "Too few arguments to …::__construct()". Added a
  functional regression test that resolves the hook (and the other
  makeInstance-built classes) through the container.

### Changed

- The persister no longer writes on a cache rebuild when neither the word count
  nor the minutes changed — the transparency timestamp is only refreshed when
  something actually changed. Combined with the listener running only on a cache
  miss, a page render causes zero database writes for unchanged content, so a
  full cache flush on a high-traffic site does not create write load.
- Added a description to the "Counted words" field so it lines up with the
  minutes field (which already had one) in the form.

### Changed (backend UX)

- The reading-time fields now render as a **Reading Time** section inside the
  core **Metadata** tab (via the field labels, mirroring the core elements) so
  the minutes field has its own label aligned with "Counted words".
- The recalculate control is now a compact **icon button** (`actions-refresh`,
  as used by the slug field) instead of a wide text button.
- The recalculated value is no longer echoed as redundant "X min" text below
  the field — it already shows in the field itself.

### Fixed (multilingual)

- **Multilingual persistence.** The reading time for a translation is now
  written to the translated `pages` row (`l10n_parent` + `sys_language_uid`)
  instead of always to the default-language row. Previously translations kept
  0 min / 0 words while the default language overwrote its own row on every
  language render. The persister and the recalculate controller resolve the
  localized row via `ActivationService::fetchLocalizedPage()`.
- TYPO3 v14 compatibility: the `AfterCacheableContentIsGeneratedEvent` listener
  no longer calls the removed `getController()` (it reads the rendered content
  via `getContent()` on v14 and falls back to the controller on v13) and the
  page id is resolved from the `frontend.page.information` request attribute.
- `createNamedParameter()` now uses `Doctrine\DBAL\ParameterType::INTEGER`
  instead of the `\PDO::PARAM_*` constants rejected by DBAL on v14, and the
  field-mode IN() query uses `Connection::PARAM_INT_ARRAY`.

### Known limitations

- Workspace-aware calculation is out of scope for this release; values are
  computed against Live.
