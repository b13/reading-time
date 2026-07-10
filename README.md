# Reading Time for TYPO3

Calculate and persist a reading time for every content page — straight from the
rendered main content, with a manual override editors can lock in.

The reading time is computed server-side from the actual main column of the
page (so sidebars, headers, footers and navigation never count), written into
a field on `pages`, and shown in the page properties. Editors can flip a switch
to set the value by hand — and once they do, no automatic recalculation will
ever touch it again.

## Requirements

- TYPO3 v13.4+ or v14.0+
- PHP 8.2+

## Installation

```bash
composer require b13/reading-time
```

Then set up the database fields:

```bash
vendor/bin/typo3 extension:setup -e reading_time
```

The extension adds five fields to the `pages` table; TYPO3's schema migrator
picks them up via `extension:setup` or Install Tool → Analyze database.

### Add the site set

The TypoScript and page TSconfig for the default extraction (mode A) ship as a
**site set** `b13/reading-time` rather than being injected globally. Add it as a
dependency of your sitepackage's set in its `Configuration/Sets/<YourSet>/config.yaml`:

```yaml
name: my-vendor/my-sitepackage
label: My Sitepackage
dependencies:
  - b13/reading-time
```

Alternatively, select **Reading Time** directly in the site configuration's
*Sets* field. Until the set is active for a site, mode A finds no
`lib.readingTimeContent` and computes nothing — modes B and C work without it.

## Quick Start

1. Open **Settings → Extension Configuration → reading_time** and enter your
   article page type(s) under **Enabled doktypes** (e.g. `1` for standard pages,
   or a dedicated article doktype). The extension is inactive everywhere until
   you do this.
2. Open an article page → **Reading Time** tab. After saving content on the
   page, the estimated minutes appear automatically.
3. To set a fixed value, switch on **Set reading time manually** and type a
   number. The automatic calculation will no longer overwrite it.

## How It Works

The frontend render is the single source of truth. The value is computed in one
place and reused by every trigger:

1. A trigger fires — content is saved, the **Recalculate** button is clicked, or
   the page cache is rebuilt.
2. On frontend render, the `AfterCacheableContentIsGeneratedEvent` listener
   extracts the main content, counts the words, and converts them to minutes.
3. The result is written to `pages` via a direct DB connection (not the
   DataHandler) — only when the manual flag is off and the value actually
   changed. No recursion, no write on an unchanged cache hit.

A content save in the backend triggers a cache-bypassing internal frontend
subrequest for the affected page and language, so the fresh value is in the
backend right after saving — and there is still only one calculation path.

## What counts as "the content"

This is the central design decision: the extension does **not** scrape the
finished page HTML and try to cut away the sidebar heuristically. Instead the
main content is the source of truth, via one of three extraction modes:

### Mode A — TypoScript content object (default, recommended)

Renders the configurable TypoScript object `lib.readingTimeContent` — by default
a `CONTENT` object rendering the `tt_content` of the main column (`colPos = 0`).
It ships in the `b13/reading-time` site set. The actual main column(s) are
resolved at runtime from the per-site `readingTime.colPosList` setting (see
[Configuration](#configuration) below).

- Sidebar (other `colPos`), header, footer and navigation are different objects
  and simply never appear.
- Plugin and record output (News, FAQ, …) of the main column **is** included,
  because the object is rendered for real.
- Adjustable per project via TypoScript, including backend-layout conditions:

  ```typoscript
  [page["backend_layout"] == "pagets__landingpage"]
    lib.readingTimeContent.select.where = colPos in (0,3)
  [END]
  ```

### Mode B — CSS selector on the rendered page HTML

A configurable selector (`main`, `article`, `.main-content`, …) is applied to
the fully rendered page HTML and the text of that node is extracted. Maximum
theme control without TypoScript, but it relies on a reliable markup
convention.

### Mode C — Backend field concatenation (lightweight fallback)

Concatenates `header` + `subheader` + `bodytext` of the main-column
`tt_content` records straight from the database. Fast, but misses plugin and
record output — fallback only.

Every mode ends in the same normalization: drop `<script>`/`<style>`, strip
tags, decode entities, collapse whitespace. Then the calculator takes over.

## The manual override

The hardest invariant of the extension:

- While **Set reading time manually** is off, the minutes field is read-only and
  the automatic calculation owns the value.
- Switch it on and the field becomes editable — from then on no automatic
  trigger (save, FE render, cache rebuild) ever touches it again.
- The **Recalculate** button still computes a fresh suggestion on a manual page,
  but only applies it after you confirm.

## Configuration

The behaviour is configured **per site** through the site set settings
(`readingTime.*`) — editable in the *Sites* backend module or in
`config/sites/<identifier>/settings.yaml`. This is what makes a multisite
installation work: each site (and its editors) can have its own reading speed,
content columns and enabled doktypes.

| Site setting | Default | Description |
|---|---|---|
| `readingTime.wordsPerMinute` | `200` | Reading speed used to convert words to minutes |
| `readingTime.minMinutes` | `1` | Lower bound when a page has any text |
| `readingTime.imageSeconds` | `0` | Seconds added per image in the main content (0 = ignore) |
| `readingTime.extractionMode` | `typoscript` | `typoscript` (A), `selector` (B) or `fields` (C) |
| `readingTime.cssSelector` | `main` | DOM selector for mode B |
| `readingTime.colPosList` | `0` | Main-content columns for modes A/C (e.g. `0` or `1,0`) |
| `readingTime.enableAutoOnSave` | `true` | Recalculate automatically when content is saved |
| `readingTime.requirePerPageOptIn` | `false` | Also require the per-page "Calculate" checkbox |
| `readingTime.enabledDoktypes` | *(empty)* | Doktypes the calculation runs on for this site; empty inherits the global list below |

Example `config/sites/main/settings.yaml`:

```yaml
readingTime:
  wordsPerMinute: 200
  colPosList: '1,0'
  enabledDoktypes: '11,24'
```

`colPosList` values are a comma-separated list; their order does not matter —
all words of the listed columns are summed.

### Global fallback and field registration (Extension Configuration)

TYPO3's Extension Configuration (Settings → Extension Configuration →
reading_time) holds the **installation-wide fallback** for every setting above,
used for sites that do not ship the site set. It additionally owns one thing
that cannot be per-site: **`enabledDoktypes` governs the TCA field
registration** — which page types carry the reading-time fields at all. TCA is
built globally and has no site context, so this list is set once here (and can
be adjusted in a project TCA override). The per-site `readingTime.enabledDoktypes`
then only narrows *which of those* actually get calculated per site; left empty
it inherits this global list.

### Activation gate

A page is active when its doktype is in the (per-site) enabled list **and** — if
`requirePerPageOptIn` is on — its `tx_readingtime_enable` flag is set. Only then
do the listeners calculate or write. In many setups the homepage shares doktype
`1` with blog posts; a dedicated article doktype, the per-page opt-in, or a
backend-layout discriminator keeps them apart.

## Fields on `pages`

| Field | Type | Purpose |
|---|---|---|
| `tx_readingtime_enable` | check | Optional per-page opt-in |
| `tx_readingtime_manual` | check | "Set reading time manually" switch |
| `tx_readingtime_minutes` | int | Reading time in minutes |
| `tx_readingtime_words` | int | Last counted word count (transparency) |
| `tx_readingtime_calculated_at` | datetime | Timestamp of the last calculation |

## Frontend output

The extension only produces the value — rendering is left to your theme. The
minutes live in `pages.tx_readingtime_minutes` and are available in Fluid via
the page record, for example:

```html
<f:if condition="{data.tx_readingtime_minutes}">
    <span class="reading-time">{data.tx_readingtime_minutes} min read</span>
</f:if>
```

## Multi-Language

Calculation and persistence happen per translation: the save-triggered
subrequest hits the correct language URL, and hidden or time-restricted content
is handled correctly because the value comes from the real frontend render.

## License

GPL-2.0-or-later — see the [LICENSE](LICENSE) file for details.

## Related Extensions

- **[Container](https://github.com/b13/container)** — custom container content
  elements; nested columns are covered via their colPos in the main column.

## Background, authors & maintenance

This extension was created by David Steeb in 2026 for [b13 GmbH, Stuttgart](https://b13.com).

[Find more TYPO3 extensions we have developed](https://b13.com/useful-typo3-extensions-from-b13-to-you)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
