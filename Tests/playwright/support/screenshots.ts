import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import type { FrameLocator, Locator, Page } from '@playwright/test';
import { clearCorners, cornerRadii } from './transparent-corners';

/**
 * Writing the documentation images.
 *
 * Three rules hold every capture together:
 *
 *  1. **The alt text is written with the image, not after it.** The sidecar
 *     `<name>.alt.txt` sits next to the PNG under the same stem, so a missing
 *     one is visible in a directory listing.
 *  2. **Never a viewport capture, always an element.** A viewport shot drags
 *     in the backend top bar with the installation name and the logged-in
 *     user. Capturing the form section keeps the frame tight and
 *     nothing has to be cropped by hand afterwards.
 *  3. **Byte-identical between runs.** Fixed seed, no transitions, the element
 *     settled before the shutter opens. If a rerun changes a file, the backend
 *     changed.
 */

export { expect, test } from '@playwright/test';

/** Repository root, seen from Tests/playwright/support/. ESM: no __dirname. */
const HERE = path.dirname(fileURLToPath(import.meta.url));
export const IMAGE_DIR = path.resolve(HERE, '../../../Documentation/Images');

export interface Capture {
    /** File stem: `page-module-container` becomes `page-module-container.png`. */
    name: string;
    /** Written to `<name>.alt.txt` beside the PNG. */
    alt: string;
}

export async function capture(target: Locator, { name, alt }: Capture): Promise<void> {
    fs.mkdirSync(IMAGE_DIR, { recursive: true });

    // Where the element sits in its scroll container decides how its text is
    // rasterised; half a pixel of offset changes every glyph. Snapping it to
    // the top pins that position.
    await target.evaluate((el) => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
    await waitUntilStable(target);

    const radii = await cornerRadii(target);
    const scale = await target.page().evaluate(() => window.devicePixelRatio);
    const png = await target.screenshot({ animations: 'disabled', caret: 'hide' });

    fs.writeFileSync(path.join(IMAGE_DIR, `${name}.png`), await clearCorners(target.page(), png, radii, scale));
    fs.writeFileSync(path.join(IMAGE_DIR, `${name}.alt.txt`), `${alt}\n`, 'utf-8');
}

const STABLE_STREAK = 10;
const SETTLE_MS = 150;

/**
 * Wait until the element has rendered identically for about a second and a
 * half. A webfont that arrives a frame late or an icon swapped in by a web
 * component leaves the picture looking the same and every glyph rasterised
 * slightly differently; asking the element itself is the only check that
 * covers all of them.
 */
async function waitUntilStable(target: Locator, attempts = 40): Promise<void> {
    const options = { animations: 'disabled', caret: 'hide' } as const;
    let previous = await target.screenshot(options);
    let streak = 0;

    for (let attempt = 0; attempt < attempts; attempt++) {
        await target.page().waitForTimeout(SETTLE_MS);
        const current = await target.screenshot(options);
        streak = current.equals(previous) ? streak + 1 : 0;
        if (streak >= STABLE_STREAK) {
            return;
        }
        previous = current;
    }

    throw new Error(
        `Element did not render identically ${STABLE_STREAK} times in a row within ${attempts} attempts `
        + '— the capture would not be reproducible.',
    );
}

/**
 * Chrome that is real but misleading in a still image. Anything hidden here
 * must be chrome: the extension's own output stays in the picture.
 */
const TRANSIENT_CHROME = `
    /* The loading bar keeps its part-filled state after navigation; frozen in
       a still image it reads as "stuck". Drawn by the shell and by the
       module, so both go. */
    .module-loading-indicator,
    typo3-backend-progress-bar { display: none !important; }

    /* Nothing may still be moving, and nothing may sit on a compositing layer
       of its own: either makes the text rasterise differently from run to
       run. */
    *, *::before, *::after {
        transition-duration: 0s !important;
        transition-delay: 0s !important;
        animation-duration: 0s !important;
        animation-delay: 0s !important;
        will-change: auto !important;
    }
`;

/** Into both documents: an element capture is a clipped page capture. */
export async function hideTransientChrome(page: Page, frame: FrameLocator): Promise<void> {
    await page.addStyleTag({ content: TRANSIENT_CHROME });
    await frame.locator('body').evaluate((body, css) => {
        const style = body.ownerDocument.createElement('style');
        style.textContent = css;
        body.ownerDocument.head.appendChild(style);
    }, TRANSIENT_CHROME);
}
