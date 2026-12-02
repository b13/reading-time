# Configuration

## Site Settings

All calculation settings are resolved **per site**, from the settings of the
site set `b13/reading-time`. Edit them in the *Sites* backend module or in
`config/sites/<identifier>/settings.yaml`.

| Setting | Default | Purpose |
|---|---|---|
| `readingTime.wordsPerMinute` | `200` | Reading speed used to convert words into minutes |
| `readingTime.minMinutes` | `1` | Lower bound for a page that contains any text. A page without text stays at 0 |
| `readingTime.imageSeconds` | `0` | Seconds added per image (0 ignores images) |
| `readingTime.extractionMode` | `typoscript` | `typoscript`, `selector`, or `fields`—see [Content Extraction](ContentExtraction.md) |
| `readingTime.cssSelector` | `main` | Element for the `selector` mode |
| `readingTime.colPosList` | `0` | Main-content columns for the `typoscript` and `fields` modes. Page TSconfig `tx_readingtime.colPosList` overrides it per page |
| `readingTime.enableAutoOnSave` | `true` | Recalculate when a content element is saved |
| `readingTime.requirePerPageOptIn` | `false` | Additionally require the per-page **Calculate reading time** checkbox |

Example:

```yaml
readingTime:
  wordsPerMinute: 230
  colPosList: '1,0'
```

### What Matters Most

**`colPosList`** decides whether the number is right at all. The default `0`
fits the standard backend layout. If your main column is a different `colPos`,
every page is counted from the wrong column—usually 0 minutes or the sidebar
only. If the main column differs by page type or backend layout, set it per page
in Page TSconfig—see [Choosing the Columns](ContentExtraction.md#choosing-the-columns).

**`wordsPerMinute`** decides whether readers believe the number. 200 is a
conservative value for screen reading; 230–250 suits an audience that reads
fast.

## Installation-Wide Fallback

*Settings → Extension Configuration → reading_time* holds the same keys as the
site settings. They are used only for sites that do not include the site set.
A site with the site set always uses its own settings, including the set's
defaults—so switching off `enableAutoOnSave` in the extension configuration
has no effect on such a site. Change the site setting instead.

## Page TSconfig

| Key | Purpose |
|---|---|
| `tx_readingtime.doktypes` | Comma-separated page types reading time applies to. Empty or missing: active nowhere |
| `tx_readingtime.colPosList` | Comma-separated main-content columns for this page. Overrides `readingTime.colPosList`. Empty or missing: the site setting applies |

See [Choose the Page Types](Installation.md#3-choose-the-page-types).

## Database Fields

Added to `pages`:

| Field | Type | Purpose |
|---|---|---|
| `tx_readingtime_enable` | check | Per-page opt-in, used only with `requirePerPageOptIn` |
| `tx_readingtime_manual` | check | Manual override—see [The Manual Override](HowItWorks.md#the-manual-override) |
| `tx_readingtime_minutes` | int | Reading time in whole minutes |
| `tx_readingtime_words` | int | Word count of the last calculation |
| `tx_readingtime_calculated_at` | int | Timestamp of the last change to minutes or words |

## Cache Tag

| Tag | Flushed when |
|---|---|
| `pageId_<uid>` | The minutes of that page changed (core tag of the page itself) |
| `tx_readingtime` | The minutes of any page changed. Add it to lists that show reading times of other pages |
