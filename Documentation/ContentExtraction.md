# Content Extraction

## What Counts as "the Content"

The extension does not take the finished page HTML and try to cut away the
sidebar with heuristics. It reads the main content directly, in one of three
modes, chosen per site with `readingTime.extractionMode`.

| Mode | Value | Reads | Use when |
|---|---|---|---|
| A | `typoscript` (default) | The TypoScript object `lib.readingTimeContent` | Almost always |
| B | `selector` | One element of the rendered page HTML | Your theme has a reliable main element and you prefer not to touch TypoScript |
| C | `fields` | `header`, `subheader`, `bodytext` of `tt_content` | Lightweight fallback |

Every mode ends in the same normalization: `<script>` and `<style>` are
dropped, tags are stripped, entities decoded, and whitespace collapsed. Words
are counted by splitting on whitespace, so the count suits languages that
separate words with spaces. For Chinese, Japanese, or Korean text it is far too
low.

**If the main content cannot be determined at all**—no
`lib.readingTimeContent`, an unsupported selector, or no matching element—the
stored value is kept and a message is logged. A page is never set to 0 because
of a configuration problem.

## Mode A—TypoScript Content Object

Renders `lib.readingTimeContent`, shipped in the site set as a `CONTENT` object
for the `tt_content` records of the main column.

- Sidebar, header, footer, and navigation are separate objects and never reach
  the count.
- Plugin and record output in the main column—news, FAQ, container
  children—**is** counted, because the object is really rendered.
- The columns come from Page TSconfig `tx_readingtime.colPosList` or the site
  setting `readingTime.colPosList` (see [Choosing the Columns](#choosing-the-columns)):
  the shipped object selects `{#colPos} IN (###READING_TIME_COLPOS###)`, and the
  extension replaces the placeholder at runtime.

You can change the object per project. A `where` clause without the
placeholder is used exactly as you wrote it, for example per backend layout:

```typoscript
[page["backend_layout"] == "pagets__landingpage"]
  lib.readingTimeContent.select.where = {#colPos} IN (0,3)
[END]
```

You can also replace the object entirely, for example with a `COA` of several
objects. Requires the site set, or your own definition of
`lib.readingTimeContent`.

## Mode B—CSS Selector

Applies `readingTime.cssSelector` to the rendered page HTML and counts the text
of the **first** matching element.

The selector is a single simple selector:

| Form | Example |
|---|---|
| Element name | `main`, `article` |
| One class | `.main-content` |
| An id | `#content` |

Combined or nested selectors (`main .text`, `article.blog`, `main > div`) are
not supported; such a selector is rejected with a warning in the log, and the
stored value is kept. The same applies if nothing matches.

## Mode C—Database Fields

Concatenates `header`, `subheader`, and `bodytext` of the content elements in
`readingTime.colPosList` for the page and language—including elements set to
"all languages"—straight from the database with frontend restrictions. Hidden
headers are skipped. Fast and independent of the theme, but plugin and record
output is missing entirely. Use it only when the other modes do not fit.

## Images

With `readingTime.imageSeconds` above 0, each `<img>` element **in the main
content** adds that many seconds before the result is rounded up to whole
minutes. Logos, navigation, and footer images do not count.

## Choosing the Columns

`readingTime.colPosList` is a comma-separated list of column positions, for
example `0` or `1,0`. Order does not matter; all words of the listed columns are
added up. Content in [Container](https://github.com/b13/container) children is
reached through the container element in the main column in mode A; in mode C,
list the children's columns as well.

### Different Columns per Page Type or Backend Layout

Page TSconfig `tx_readingtime.colPosList` overrides the site setting for a page.
Page TSconfig is resolved for the page itself, so conditions on its page type
or backend layout work:

```
tx_readingtime.colPosList = 0

[page["backend_layout"] == "pagets__landingpage"]
  tx_readingtime.colPosList = 0,3
[END]

[page["doktype"] == 137]
  tx_readingtime.colPosList = 1
[END]
```

`page["backend_layout"]` matches only a layout set on the page itself. For a
layout inherited from a parent page (*Backend Layout (subpages of this page)*),
use `tree.pagelayout` instead.

Without a value in Page TSconfig, `readingTime.colPosList` of the site applies.
The override works in modes A and C and in the backend **Recalculate** button.

Changing the backend layout of a page recalculates that page. Changing Page
TSconfig or the backend layout for subpages does not; run
`reading-time:recalculate` afterwards.
A project that wrote its own `select.where` without the placeholder keeps it;
Page TSconfig then has no effect in mode A.
