# Installation

## 1 Install the Package

```bash
composer require b13/reading-time
vendor/bin/typo3 extension:setup -e reading_time
```

`extension:setup` adds five fields to the `pages` table (see
[Database Fields](Configuration.md#database-fields)). Install Tool → *Analyze
Database Structure* does the same.

## 2 Add the Site Set

The TypoScript for the default extraction mode ships as the site set
`b13/reading-time`. Add it as a dependency of your sitepackage's set in
`Configuration/Sets/<YourSet>/config.yaml`:

```yaml
name: my-vendor/my-sitepackage
label: My Sitepackage
dependencies:
  - b13/reading-time
```

Alternatively, select **Reading Time** in the *Sets* field of the site
configuration.

**Site still uses a `sys_template` record?** A template record with *Clear
setup* replaces the TypoScript of the site sets. Import the file in the
template instead:

```typoscript
@import 'EXT:reading_time/Configuration/Sets/ReadingTime/setup.typoscript'
```

Without the set, the default mode finds no `lib.readingTimeContent`, nothing is
calculated, and a notice is logged. The other two
[extraction modes](ContentExtraction.md) work without it.

## 3 Choose the Page Types

Reading time applies only to page types listed in Page TSconfig:

```
tx_readingtime.doktypes = 1
```

Ship this in your sitepackage or site set (`page.tsconfig`). Page TSconfig is
merged per page tree, so each site contributes its own page types—there is no
central list that has to know the page types of every sitepackage.

**An empty or missing list means reading time is active nowhere** for that tree:
the backend fields stay hidden and nothing is calculated.

## 4 Output the Value

The minutes are stored in `pages.tx_readingtime_minutes`. In a Fluid page
template that receives the page record as `data`:

```html
<f:if condition="{data.tx_readingtime_minutes}">
    <span class="reading-time">{data.tx_readingtime_minutes} min read</span>
</f:if>
```

For translated pages, the overlaid page record already carries the value of
that language—see [Languages](HowItWorks.md#languages).

## 5 Fill Existing Pages

Values are calculated when content changes. Give pages that already exist
their first value once:

```bash
vendor/bin/typo3 reading-time:recalculate
```

## Smoke Test

Save a content element on a page of a listed type, then open the page
properties → **Metadata** tab → **Reading Time** section. The minutes and the
counted words are filled in. If they stay at 0, check the TYPO3 log first: an
unreachable site URL and a missing site set both leave a message there. Then
check the column list in [Content Extraction](ContentExtraction.md).

## Production Checklist

- [ ] Site set `b13/reading-time` active for every site that uses the default
      mode
- [ ] `tx_readingtime.doktypes` set for every page tree that should show a
      reading time
- [ ] `readingTime.colPosList` matches the main column of your backend layouts;
      the default `0` is wrong for layouts whose main column is not `colPos = 0`
- [ ] **The server reaches its own frontend** under the site base URL, with an
      absolute base (`https://www.example.com/`, not `/`). Behind a load
      balancer, basic auth, or in a container, this is the step that silently
      breaks: the save still works, but no value is calculated. A request that
      cannot connect gives up after 3 seconds and blocks the save at most 10
      seconds
- [ ] Existing pages filled once with `reading-time:recalculate`
- [ ] Lists that show the reading time of other pages carry the cache tag
      `tx_readingtime`—see [Reading Times in Lists](HowItWorks.md#reading-times-in-lists)
- [ ] Frontend template handles `0` (no text, or not yet calculated)
