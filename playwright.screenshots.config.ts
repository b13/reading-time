import { defineConfig, devices } from '@playwright/test';

/**
 * Records the documentation images into Documentation/Images/.
 *
 *     ddev playwright test -c playwright.screenshots.config.ts
 *
 * What is recorded and why: Tests/playwright/screenshots/README.md.
 *
 * Recording, not testing: no retries (a retry would silently replace a good
 * image with a second attempt), one worker (the captures share one backend
 * user), and no failure artefacts.
 */
export default defineConfig({
    testDir: './Tests/playwright',
    workers: 1,
    fullyParallel: false,
    retries: 0,
    timeout: 60_000,
    expect: { timeout: 10_000 },
    reporter: [['list']],

    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://web',
        ignoreHTTPSErrors: true,
        screenshot: 'off',
        trace: 'off',
        video: 'off',
    },

    projects: [
        {
            name: 'setup',
            testMatch: /tests\/auth\.setup\.ts/,
            use: { ...devices['Desktop Chrome'] },
        },
        {
            name: 'screenshots',
            testMatch: /screenshots\/.*\.spec\.ts/,
            dependencies: ['setup'],
            use: {
                ...devices['Desktop Chrome'],
                storageState: 'Tests/playwright/.auth/admin.json',
                // One size for the whole set, 2x so the images stay sharp
                // when the website scales them down.
                viewport: { width: 1440, height: 900 },
                deviceScaleFactor: 2,
            },
        },
    ],
});
