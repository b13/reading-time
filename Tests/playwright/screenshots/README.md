# Documentation images

The screenshots in `Documentation/Images/` are recorded, not taken by hand:

```bash
ddev start
ddev playwright test -c playwright.screenshots.config.ts
```

`ddev start` sets up a TYPO3 v14 instance under `Build/ddev/` with
EXT:reading_time from this checkout, imports the seed from
`Tests/playwright/fixtures/seed.sql` (one page with four text elements) and
calculates its reading time with `reading-time:recalculate`, through the
frontend like in any installation. The Playwright run then writes each image as
one PNG plus a `<name>.alt.txt` holding its alt text. Both are committed. A run
takes about 15 seconds once the instance is up.

The DDEV setup exists for this alone. Unit and functional tests run without it,
as in `.github/workflows/ci.yml`.

## What is recorded

| File | Shows | Used in |
|---|---|---|
| `page-properties-reading-time` | The "Reading Time" section of the page properties, automatic: read-only minutes with the Recalculate button, counted words, last changed | `HowItWorks.md`, Where It Applies |
| `page-properties-reading-time-manual` | The same section with "Set reading time manually" switched on and an editor's value in the minutes field | `HowItWorks.md`, The Manual Override |

This table is the register of what the run owns. The run writes exactly these
files and never clears the directory, so an image added to
`Documentation/Images/` by hand survives every run. List such an image here
too, with a note where it came from, so the next person knows which files a
rerun overwrites. Give it an `.alt.txt` as well.

| File | Shows | Where it came from |
|---|---|---|
| *(none at the moment)* | | |

## Rules the captures follow

**Placeholders only.** The seed is invented content on an empty instance.
Nothing from a real installation goes into these images.

**An alt text per image, written with the image.** The alt text lives in the
spec, next to the capture, and is written to the `.alt.txt` in the same step.
The documentation repeats it in the Markdown image.

**Elements, not viewports, at 2×.** A viewport capture brings the backend top
bar with the installation name and the logged-in user. Each spec captures the
"Reading Time" section of the form instead. The form is opened at 1200 × 2000,
narrow enough that the fields do not stretch and tall enough that the section
never slides under the sticky docheader.

**Byte-identical between runs.** Fixed seed, transitions switched off, the
element has to render identically for a while before the shutter opens. The
"Last changed" time of the calculation is pinned by the setup script. If a
rerun changes a file, the backend changed.

**Nothing left behind.** The manual image needs the switch saved, because the
form only reloads after a save. The spec switches it back afterwards, and the
next `ddev start` imports the seed again anyway.

## When to regenerate

After a change to the fields, their labels or the Recalculate button, and after
a TYPO3 major upgrade. Regenerate, look at the images, commit them, then tag.

Renaming a file means fixing its references in `Documentation/` as well; a
site that imports the documentation keys images by file name, so a renamed
image is a new image there.
