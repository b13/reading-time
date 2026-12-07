# Reading Time for TYPO3—Accurate Minutes From the Real Main Content

> 📖 **Full documentation with screenshots and changelog:**
> [b13.com/typo3-extensions/reading-time/documentation](https://b13.com/typo3-extensions/reading-time/documentation?utm_source=readme&utm_medium=referral&utm_campaign=reading-time)

"5 min read" next to an article is a small promise, and it is usually wrong.
Either an editor typed a guess once and never touched it again, or a script
counted every word on the page, including navigation, sidebar teasers, and the
cookie banner.

Reading Time calculates the value on the server from the main content of the
page as TYPO3 actually renders it, and stores it in the page properties. It
updates itself when content changes, works per language and per site, and
leaves your frontend markup to you.

What sets it apart from a word counter in the template: editors can switch a
page to **manual**, and from then on no automatic recalculation ever touches
that value again.

## Compatibility

TYPO3 v13.4 LTS and v14, PHP 8.2+.

Release notes live in [CHANGELOG.md](CHANGELOG.md).

## Installation

```bash
composer require b13/reading-time
vendor/bin/typo3 extension:setup -e reading_time
```

Add the site set `b13/reading-time` as a dependency of your sitepackage's set
(or select **Reading Time** in the site configuration), then tell the extension
which page types it applies to, in Page TSconfig:

```
tx_readingtime.doktypes = 1
```

**Without this list the extension does nothing.** It is inactive on every page
type that is not listed. Then give existing pages their first value:

```bash
vendor/bin/typo3 reading-time:recalculate
```

The server calculates by requesting its own frontend, so the site base must be
an absolute URL the server can reach.

Smoke test: save a content element on a page of a listed type, then open the
page properties → **Metadata** → **Reading Time**. The minutes are filled in.

Output the value in your Fluid template from the page record:

```html
<f:if condition="{data.tx_readingtime_minutes}">
    <span class="reading-time">{data.tx_readingtime_minutes} min read</span>
</f:if>
```

## Documentation

Read it [on b13.com](https://b13.com/typo3-extensions/reading-time/documentation?utm_source=readme&utm_medium=referral&utm_campaign=reading-time) with screenshots and changelog,
or start at [Documentation/Index.md](Documentation/Index.md) in this repository.

| Chapter | What It Covers |
|---|---|
| [Installation](Documentation/Installation.md) | Setup, site set, activation, frontend output |
| [How It Works](Documentation/HowItWorks.md) | Triggers, the manual override, languages, caching |
| [Content Extraction](Documentation/ContentExtraction.md) | What counts as "the content", three modes |
| [Configuration](Documentation/Configuration.md) | Site settings, fallback, Page TSconfig, fields |

## Issues and Contributions

Bug reports and pull requests are welcome on
[GitHub](https://github.com/b13/reading-time/issues). Please include your TYPO3
and extension version and the extraction mode you use.

## Security

Please report security issues to [security@b13.com](mailto:security@b13.com),
not to the public issue tracker. See [SECURITY.md](SECURITY.md) for the
reporting process and what to expect.

## License

GPL-2.0-or-later—see [LICENSE](LICENSE).

## Credits

Reading Time was created by David Steeb and is maintained by
[b13 GmbH](https://b13.com/?utm_source=readme&utm_medium=referral&utm_campaign=reading-time), Stuttgart, Germany.

[Read the Reading Time documentation on b13.com](https://b13.com/typo3-extensions/reading-time/documentation?utm_source=readme&utm_medium=referral&utm_campaign=reading-time) or
[find more TYPO3 extensions we have developed](https://b13.com/typo3-extensions?utm_source=readme&utm_medium=referral&utm_campaign=reading-time)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
