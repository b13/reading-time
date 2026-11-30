# Reading Time for TYPO3

Reading Time calculates a per-page reading time on the server from the main
content of the page as TYPO3 renders it, and stores it in the page properties.
It recalculates when content is saved, works per language and per site, and
respects a manual value an editor has locked in.

The extension only produces the number. How it appears in the frontend is up to
your templates.

## Compatibility

TYPO3 v13.4 LTS and v14, PHP 8.2+.

Release notes live in the [changelog](../CHANGELOG.md).

## Contents

| Chapter | What It Covers |
|---|---|
| [Installation](Installation.md) | Setup, site set, activation, frontend output, checklist |
| [How It Works](HowItWorks.md) | Triggers, the manual override, languages, backend fields |
| [Content Extraction](ContentExtraction.md) | What counts as "the content", the three extraction modes |
| [Configuration](Configuration.md) | Site settings, installation-wide fallback, Page TSconfig, database fields |

## Where to Start

**Setting it up for the first time?** Read [Installation](Installation.md) end
to end. The one step people miss is the Page TSconfig list—without it, nothing
happens.

**The number looks wrong?** Read [Content Extraction](ContentExtraction.md). In
almost every case the wrong columns are counted, and `readingTime.colPosList`
or `lib.readingTimeContent` fixes it.

**An editor's value was "overwritten"?** Read
[The Manual Override](HowItWorks.md#the-manual-override). Automatic values are
meant to change; only manual ones are protected.
