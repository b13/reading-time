import { expect, test as setup } from '@playwright/test';

/**
 * Logs the admin of the local instance in once per run and stores the
 * session, so the captures start authenticated. The account is created by
 * .ddev/scripts/setup-typo3.sh; it exists only in that throwaway database.
 */
setup('authenticate as admin', async ({ page }) => {
    await page.goto('/typo3/login');
    await page.locator('input[name="username"]').fill('admin');
    await page.locator('input[name="p_field"]').fill('Password.1');
    await page.locator('button[type="submit"]').click();

    // The backend shell only renders once the login took.
    await expect(page.locator('#modulemenu')).toBeVisible();
    await page.context().storageState({ path: 'Tests/playwright/.auth/admin.json' });
});
