import type { FrameLocator, Page } from '@playwright/test';
import { capture, expect, hideTransientChrome, test } from '../support/screenshots';

/**
 * The documentation images of the page properties.
 *
 * These specs record rather than test, but they assert enough to fail loudly
 * instead of writing a wrong picture: a section without a calculated value,
 * or a switch in the wrong state, would otherwise land in Documentation/Images
 * looking perfectly plausible.
 *
 * Content: Tests/playwright/fixtures/seed.sql, one page whose reading time is
 * calculated by .ddev/scripts/setup-typo3.sh.
 */

const MANUAL = 'data[pages][1][tx_readingtime_manual]';

/** The page properties of the seeded page, on the "Metadata" tab. */
async function openMetadataTab(page: Page): Promise<FrameLocator> {
    // Tall enough that the section is in view without scrolling: scrolled to
    // the top, it would slide under the sticky docheader of the form.
    // Narrower than the default, so the two-column row of the section does
    // not stretch into wide empty fields.
    await page.setViewportSize({ width: 1200, height: 2000 });
    await page.goto('/typo3/record/edit?edit[pages][1]=edit');
    const frame = page.frameLocator('#typo3-contentIframe');
    await frame.getByRole('tab', { name: 'Metadata' }).click();
    await hideTransientChrome(page, frame);
    return frame;
}

/** The "Reading Time" section: the palette that holds the switch. */
function readingTimeSection(frame: FrameLocator) {
    return frame.locator('fieldset.form-section', {
        has: frame.locator(`[data-formengine-input-name="${MANUAL}"]`),
    });
}

test.describe('documentation images — page properties', () => {
    test('reading time section, automatic', async ({ page }) => {
        const frame = await openMetadataTab(page);
        const section = readingTimeSection(frame);

        await expect(section).toBeVisible();
        await expect(section.getByRole('switch')).not.toBeChecked();
        await expect(section.getByRole('button', { name: /Recalculate/ })).toBeVisible();

        await capture(section, {
            name: 'page-properties-reading-time',
            alt: 'The "Reading Time" section on the "Metadata" tab of the page properties. The switch '
                + '"Set reading time manually" is off, so the minutes field is read-only and shows the calculated '
                + 'value of 2 minutes, with a "Recalculate" button next to it. Below it are the read-only fields '
                + '"Counted words" and "Last changed".',
        });
    });

    test('reading time section, manual', async ({ page }) => {
        let frame = await openMetadataTab(page);

        // The switch reloads the form, and the form only reloads after a
        // save. So the manual state is saved for the picture and switched
        // back afterwards; the next start re-imports the seed anyway.
        await setManual(page, frame, true);
        frame = await openMetadataTab(page);
        const section = readingTimeSection(frame);
        await expect(section.getByRole('switch')).toBeChecked();

        // The editor's own value, typed but not saved.
        const minutes = section.getByRole('spinbutton', { name: 'Reading time (minutes)' });
        await expect(minutes).toBeEditable();
        await minutes.fill('3');
        await minutes.blur();

        try {
            await capture(section, {
                name: 'page-properties-reading-time-manual',
                alt: 'The "Reading Time" section of the page properties with "Set reading time manually" switched on. The minutes '
                    + 'field is now editable and holds the editor\'s own value of 3 minutes, while "Counted words" '
                    + 'still shows the 361 words of the last calculation. The "Recalculate" button next to the '
                    + 'field only suggests the computed value.',
            });
        } finally {
            // Discard the typed value, then switch back to automatic.
            await setManual(page, await openMetadataTab(page), false);
        }
    });
});

/** Flip the switch and confirm the "Refresh required" dialog with a save. */
async function setManual(page: Page, frame: FrameLocator, on: boolean): Promise<void> {
    const toggle = readingTimeSection(frame).getByRole('switch');
    await expect(toggle).toBeChecked({ checked: !on });
    await toggle.click();
    const dialog = page.getByRole('dialog', { name: 'Refresh required' });
    await dialog.getByRole('button', { name: 'Save and refresh' }).click();
    await expect(dialog).toBeHidden();
    await expect(frame.getByRole('tab', { name: 'Metadata' })).toBeVisible();
}
