import type { Locator, Page } from '@playwright/test';

/**
 * Rounded corners come out transparent instead of filled with whatever is
 * behind the element.
 *
 * An element capture is a rectangle, and a card, a widget or a modal with a
 * border radius does not fill its rectangle. The four small areas outside the
 * curve show what the browser painted behind the element: the dark backdrop
 * behind a modal, the backend shell's purple behind the content frame, the
 * grey of the page behind a card. On the product pages and in the
 * documentation that reads as dark or grey wedges in the corners of an image
 * that is otherwise placed on white.
 *
 * Why the pixels are fixed afterwards instead of rendering onto a
 * transparent page (hide everything else, `omitBackground: true`): a
 * transparent root makes Chromium drop LCD subpixel text for the whole page,
 * which would change every glyph in every image at once, and the backend's
 * iframes paint an opaque canvas as soon as their color scheme differs from
 * the shell's. Both would have to be fought per product. Fixing the corners
 * touches nothing but the corners, and an image without rounded corners is
 * not even re-encoded.
 *
 * How it works:
 *
 *  1. `cornerRadii()` asks the DOM which corners of the captured box are
 *     rounded. Four sources count: the element itself; an ancestor that
 *     clips it and shares the corner; a descendant that fills the corner
 *     while everything above it is transparent there (a panel inside a form
 *     field); and a masked pseudo-element of an ancestor that paints a curve
 *     over the corner. The last one is the module frame: TYPO3 does not
 *     round the content frame with `border-radius`, it draws the shell's
 *     colour over its top-left corner with `.scaffold-content::before` and a
 *     `radial-gradient` mask — one document further out than the module.
 *  2. `clearCorners()` makes everything outside the curve transparent and
 *     un-blends the antialiased edge. An edge pixel is a mix of the element
 *     and the background, the background colour is known (it is the colour
 *     in the very corner), so the element's own colour can be recovered.
 *     Without that step the edge keeps a dark seam that shows on white.
 *
 * Deterministic: the geometry comes from computed styles and the arithmetic
 * is fixed, so identical input gives an identical file and the rule
 * "byte-identical between runs" is not touched.
 */

/** Radius of one corner in CSS pixels, horizontal and vertical. Zero means square. */
export interface Radius {
    x: number;
    y: number;
}

/** Top-left, top-right, bottom-right, bottom-left — the order CSS uses. */
export type Radii = [Radius, Radius, Radius, Radius];

/** Which corners lie on the edge of the image, in the same order. */
export type Corners = [boolean, boolean, boolean, boolean];

/**
 * The radius of each corner of `target`'s box as it ends up on screen.
 *
 * A corner counts, within a pixel, when it is rounded by
 *
 *  - the element itself;
 *  - an ancestor that clips its content (overflow other than visible, or an
 *    iframe) and has a rounded corner at the same spot;
 *  - a descendant whose box meets the corner and that paints something
 *    (background or border), provided the target and everything between
 *    the two is transparent there — otherwise the area outside the curve
 *    belongs to the target and stays;
 *  - a `::before` or `::after` of an ancestor that masks a square with
 *    `radial-gradient(circle at …)` whose centre sits one radius inside the
 *    corner — the way the TYPO3 backend rounds the content frame.
 *
 * The walk up follows the composed tree (slots, shadow roots) and crosses
 * same-origin frame boundaries. Shadow roots are recognised by node type,
 * not with `instanceof`: past a frame boundary the nodes belong to another
 * window, and `instanceof` against this window's classes is always false.
 */
export async function cornerRadii(target: Locator): Promise<Radii> {
    return target.evaluate((el) => {
        type R = { x: number; y: number };
        type Box = { left: number; top: number; right: number; bottom: number };
        const TOLERANCE = 1;
        const DEPTH = 8;
        const names = ['top-left', 'top-right', 'bottom-right', 'bottom-left'];
        const near = (a: number, b: number) => Math.abs(a - b) <= TOLERANCE;
        const area = (r: R) => r.x * r.y;
        const transparent = (color: string) =>
            color === 'transparent' || /^rgba\(.*,\s*0\)$/.test(color) || /\/\s*0\)$/.test(color);

        // CSS radii are resolved per corner, then scaled down together when
        // adjacent ones would overlap (CSS Backgrounds 3, "corner overlap").
        const resolve = (node: Element, width: number, height: number): R[] => {
            const style = getComputedStyle(node);
            const length = (value: string, basis: number) =>
                value.endsWith('%') ? (parseFloat(value) / 100) * basis : parseFloat(value) || 0;
            const raw = names.map((name) => {
                const parts = style.getPropertyValue(`border-${name}-radius`).trim().split(/\s+/);
                return { x: length(parts[0] ?? '0', width), y: length(parts[1] ?? parts[0] ?? '0', height) };
            });
            const [tl, tr, br, bl] = raw;
            const sums = [tl.x + tr.x, tr.y + br.y, br.x + bl.x, bl.y + tl.y];
            const sides = [width, height, width, height];
            const factor = Math.min(1, ...sums.map((sum, i) => (sum > 0 ? sides[i] / sum : 1)));
            return raw.map((r) => ({ x: r.x * factor, y: r.y * factor }));
        };

        // Which corners of `r` coincide with the corners of `box`.
        const meets = (r: Box, box: Box) => [
            near(r.left, box.left) && near(r.top, box.top),
            near(r.right, box.right) && near(r.top, box.top),
            near(r.right, box.right) && near(r.bottom, box.bottom),
            near(r.left, box.left) && near(r.bottom, box.bottom),
        ];

        const box = el.getBoundingClientRect();
        const result = resolve(el, box.width, box.height);
        const take = (i: number, radius: R) => {
            if (area(radius) > area(result[i])) {
                result[i] = radius;
            }
        };

        // Descendants. Only when the target itself is transparent: an opaque
        // target owns what is outside the descendant's curve.
        const paints = (node: Element) => {
            const style = getComputedStyle(node);
            return !transparent(style.backgroundColor) || parseFloat(style.borderTopWidth) > 0;
        };
        const down = (node: Element, corner: number, depth: number) => {
            for (const child of Array.from(node.children)) {
                const r = child.getBoundingClientRect();
                if (r.width === 0 || r.height === 0 || !meets(r, box)[corner]) {
                    continue;
                }
                if (paints(child)) {
                    take(corner, resolve(child, r.width, r.height)[corner]);
                } else if (depth < DEPTH) {
                    down(child, corner, depth + 1);
                }
            }
        };
        if (!paints(el)) {
            names.forEach((_, corner) => down(el, corner, 1));
        }

        // The target's box, kept in the coordinates of whichever document
        // the walk has reached.
        let rect: Box = { left: box.left, top: box.top, right: box.right, bottom: box.bottom };

        const clips = (node: Element) => {
            const style = getComputedStyle(node);
            return node.tagName === 'IFRAME' || style.overflowX !== 'visible' || style.overflowY !== 'visible';
        };

        // A pseudo-element masked to a quarter circle around one of the
        // target's corners: `radial-gradient(circle at X Y, transparent …)`
        // on a square, centre one radius inside the corner.
        const masked = (node: Element) => {
            for (const pseudo of ['::before', '::after']) {
                const style = getComputedStyle(node, pseudo);
                const mask = style.getPropertyValue('mask-image') || style.getPropertyValue('-webkit-mask-image');
                const at = /radial-gradient\(\s*circle at ([\d.]+)% ([\d.]+)%/.exec(mask);
                if (style.content === 'none' || style.display === 'none' || !at) {
                    continue;
                }
                const width = parseFloat(style.width);
                const height = parseFloat(style.height);
                if (!(width > 0) || !near(width, height)) {
                    continue;
                }
                // Positioned against the node's padding box.
                const r = node.getBoundingClientRect();
                const left = r.left + node.clientLeft + parseFloat(style.left);
                const top = r.top + node.clientTop + parseFloat(style.top);
                const cx = left + (parseFloat(at[1]) / 100) * width;
                const cy = top + (parseFloat(at[2]) / 100) * height;
                const radius = width / 2;
                const centres = [
                    [rect.left + radius, rect.top + radius],
                    [rect.right - radius, rect.top + radius],
                    [rect.right - radius, rect.bottom - radius],
                    [rect.left + radius, rect.bottom - radius],
                ];
                centres.forEach(([x, y], i) => {
                    if (near(cx, x) && near(cy, y)) {
                        take(i, { x: radius, y: radius });
                    }
                });
            }
        };

        let node: Element | null = el;
        while (node) {
            let parent: Element | null = node.assignedSlot ?? node.parentElement;
            if (!parent) {
                const root = node.getRootNode() as Node & { host?: Element };
                if (root.nodeType === Node.DOCUMENT_FRAGMENT_NODE && root.host) {
                    parent = root.host;
                } else {
                    // Leaving the document: continue in the embedding one,
                    // shifted by where the frame's content starts.
                    const frame: Element | null = node.ownerDocument.defaultView?.frameElement ?? null;
                    if (!frame) {
                        break;
                    }
                    const f = frame.getBoundingClientRect();
                    const style = getComputedStyle(frame);
                    const dx = f.left + frame.clientLeft + (parseFloat(style.paddingLeft) || 0);
                    const dy = f.top + frame.clientTop + (parseFloat(style.paddingTop) || 0);
                    rect = {
                        left: rect.left + dx,
                        top: rect.top + dy,
                        right: rect.right + dx,
                        bottom: rect.bottom + dy,
                    };
                    parent = frame;
                }
            }
            if (parent) {
                if (clips(parent)) {
                    const r = parent.getBoundingClientRect();
                    const hit = meets(r, rect);
                    resolve(parent, r.width, r.height).forEach((radius, i) => hit[i] && take(i, radius));
                }
                masked(parent);
            }
            node = parent;
        }
        return result;
    }) as Promise<Radii>;
}

/**
 * Make the area outside each rounded corner transparent.
 *
 * `scale` is device pixels per CSS pixel. `corners` drops corners that are
 * not at the edge of the image: a capture cut short at the bottom has no
 * bottom corners, whatever the element says.
 *
 * The pixel work runs in a blank page of the same browser: it has a canvas
 * and a PNG encoder, and unlike the backend page no Content Security Policy
 * that could object to decoding an image from memory. Returns the input
 * unchanged when there is nothing to do, so a square capture keeps the
 * browser's own encoding.
 */
export async function clearCorners(
    page: Page,
    png: Buffer,
    radii: Radii,
    scale: number,
    corners: Corners = [true, true, true, true],
): Promise<Buffer> {
    const device = radii.map((r, i) => (corners[i] ? { x: r.x * scale, y: r.y * scale } : { x: 0, y: 0 }));
    if (!device.some((r) => r.x >= 1 && r.y >= 1)) {
        return png;
    }

    const scratch = await page.context().newPage();
    try {
        const result = await scratch.evaluate(async ({ data, radii }) => {
            const bytes = Uint8Array.from(atob(data), (c) => c.charCodeAt(0));
            const bitmap = await createImageBitmap(new Blob([bytes], { type: 'image/png' }), {
                premultiplyAlpha: 'none',
                colorSpaceConversion: 'none',
            });
            const { width, height } = bitmap;
            const canvas = new OffscreenCanvas(width, height);
            const context = canvas.getContext('2d')!;
            context.drawImage(bitmap, 0, 0);
            const image = context.getImageData(0, 0, width, height);
            const px = image.data;

            // 4×4 samples per pixel: 16 coverage steps along a curve that is
            // a few pixels long is finer than the eye resolves, and the
            // count is fixed, so the result depends on the radius alone.
            const N = 4;

            radii.forEach((r, corner) => {
                if (r.x < 1 || r.y < 1) {
                    return;
                }
                const w = Math.min(Math.ceil(r.x), width);
                const h = Math.min(Math.ceil(r.y), height);
                const right = corner === 1 || corner === 2;
                const bottom = corner === 2 || corner === 3;
                // Offset of the pixel dx/dy steps in from this corner.
                const at = (dx: number, dy: number) =>
                    ((bottom ? height - 1 - dy : dy) * width + (right ? width - 1 - dx : dx)) * 4;

                // What the browser painted behind the element, read from
                // the one pixel that is outside the curve for any radius.
                const b = at(0, 0);
                const background = [px[b], px[b + 1], px[b + 2]];

                for (let dy = 0; dy < h; dy++) {
                    for (let dx = 0; dx < w; dx++) {
                        let inside = 0;
                        for (let sy = 0; sy < N; sy++) {
                            for (let sx = 0; sx < N; sx++) {
                                const ex = (r.x - (dx + (sx + 0.5) / N)) / r.x;
                                const ey = (r.y - (dy + (sy + 0.5) / N)) / r.y;
                                if (ex <= 0 || ey <= 0 || ex * ex + ey * ey <= 1) {
                                    inside++;
                                }
                            }
                        }
                        if (inside === N * N) {
                            continue;
                        }
                        const i = at(dx, dy);
                        if (inside === 0) {
                            px[i] = px[i + 1] = px[i + 2] = px[i + 3] = 0;
                            continue;
                        }
                        // pixel = a·element + (1 − a)·background, solved for
                        // the element's colour.
                        const a = inside / (N * N);
                        for (let c = 0; c < 3; c++) {
                            const value = (px[i + c] - (1 - a) * background[c]) / a;
                            px[i + c] = Math.max(0, Math.min(255, Math.round(value)));
                        }
                        px[i + 3] = Math.round(a * px[i + 3]);
                    }
                }
            });

            context.putImageData(image, 0, 0);
            const blob = await canvas.convertToBlob({ type: 'image/png' });
            const out = new Uint8Array(await blob.arrayBuffer());
            let binary = '';
            for (let i = 0; i < out.length; i += 0x8000) {
                binary += String.fromCharCode(...out.subarray(i, i + 0x8000));
            }
            return btoa(binary);
        }, { data: png.toString('base64'), radii: device });
        return Buffer.from(result, 'base64');
    } finally {
        await scratch.close();
    }
}
