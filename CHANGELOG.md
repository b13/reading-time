# Changelog

All notable changes to `b13/reading-time` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/).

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
