# How It Works

## One Calculation Path

The value is always calculated from the page as the frontend really renders
it, and always in the same way:

1. A trigger fires: content on the page changes, an editor clicks
   **Recalculate**, or you run the `reading-time:recalculate` command.
2. TYPO3 sends a recalculation request for that page and language to its own
   frontend. The request carries a signed token that is valid for two minutes.
3. A middleware verifies the token and renders the page with the page cache
   disabled, as an anonymous visitor, in the live workspace.
4. A listener on `AfterCacheableContentIsGeneratedEvent` extracts the main
   content (see [Content Extraction](ContentExtraction.md)), counts the words,
   and converts them to minutes.
5. The result is written to the `pages` row of that language through a direct
   database connection, not the DataHandler, so there is no recursion and no
   history entry. If the minutes changed, the page cache of the page is flushed,
   so visitors see the new value right away.

Regular visits never calculate anything. A visitor cannot bypass the page
cache or cause a database write, and a workspace preview, a plugin detail view,
or a page rendered for a frontend user group never changes the stored value.

## Triggers

| Trigger | What happens |
|---|---|
| Content changes | A content element on an active page is created, changed, moved, copied, translated, deleted, or restored in the live workspace. When the DataHandler run is finished, one request per affected page and language is sent. A move recalculates both pages. Controlled by `readingTime.enableAutoOnSave` |
| Backend layout | The backend layout of an active page is changed. The page is recalculated in every language it exists in, because Page TSconfig may count other columns per layout. Controlled by `readingTime.enableAutoOnSave` |
| **Recalculate** button | Next to the minutes field. Sends the same request and shows the result in place |
| `reading-time:recalculate` | Recalculates all active pages, or the page ids you pass. Use it once after installation, after activating a page type, after changing a setting or Page TSconfig, or after changing the backend layout for subpages, which affects a whole subtree |

```bash
vendor/bin/typo3 reading-time:recalculate
vendor/bin/typo3 reading-time:recalculate 12 34
```

Changes in a workspace are not calculated; the value always describes the live
page and is recalculated when the workspace is published. Imports through the
DataHandler are skipped, too—run the command afterwards.

**The server must reach its own frontend.** The request goes to the absolute
URL of the page as configured in the site base. If the base has no host (`/`),
or the URL is not reachable from the server, nothing is calculated and a
warning is logged. See the
[production checklist](Installation.md#production-checklist).

## The Manual Override

The strongest guarantee of the extension:

- While **Set reading time manually** is off, the minutes field is read-only and
  the automatic calculation owns the value. It changes whenever the content
  changes. That is intended. Saving the page properties never writes the
  displayed value back.
- Switch it on and the field becomes editable. From then on **no automatic
  trigger** writes the minutes again—not even one that was already running
  when the switch was set. The counted words are still updated, so editors can
  see how far the content has drifted from their value.
- **Recalculate** still works on a manual page, but only suggests the computed
  value. It is applied after the editor confirms.

With the switch on, the field takes the editor's value, and the counted words
keep showing what the last calculation found:

![The "Reading Time" section of the page properties with "Set reading time manually" switched on. The minutes field is now editable and holds the editor's own value of 3 minutes, while "Counted words" still shows the 361 words of the last calculation. The "Recalculate" button next to the field only suggests the computed value.](Images/page-properties-reading-time-manual.png)

## Languages

Each language has its own value. The request renders the page in that
language and writes to the translated `pages` row, so a German page and its
English translation each carry their own minutes and word count. A content
element set to "all languages" recalculates every language of the page.

## Where It Applies

A page is active when

1. its page type is listed in Page TSconfig `tx_readingtime.doktypes`, **and**
2. if `readingTime.requirePerPageOptIn` is on for its site, its **Calculate
   reading time** checkbox is set.

Only active pages show the **Reading Time** section in the **Metadata** tab, and
only active pages are calculated. The database columns exist on every page.

![The "Reading Time" section on the "Metadata" tab of the page properties. The switch "Set reading time manually" is off, so the minutes field is read-only and shows the calculated value of 2 minutes, with a "Recalculate" button next to it. Below it are the read-only fields "Counted words" and "Last changed".](Images/page-properties-reading-time.png)

## Backend Fields

The **Reading Time** section in the page properties shows:

| Field | Purpose |
|---|---|
| Calculate reading time | Per-page opt-in. Shown only when `requirePerPageOptIn` is on |
| Set reading time manually | Off: automatic. On: the editor's value is protected |
| Reading time (minutes) | The value, with the **Recalculate** button once the page is saved |
| Counted words | Word count of the last calculation, read-only |
| Last changed | When minutes or word count last changed |

The **Recalculate** button requires the same rights as editing the page
properties: edit permission on the page, access to its language, and access to
the reading-time fields.

## Reading Times in Lists

A list of articles that shows the reading time of other pages is cached with
the list page, not with the articles. When a reading time changes, the
extension flushes the cache tag `tx_readingtime`. Add that tag to the cache of
such a list, for example on the TypoScript object that renders it:

```typoscript
lib.articleList.stdWrap.addPageCacheTags = tx_readingtime
```
