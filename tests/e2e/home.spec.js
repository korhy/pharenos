import { test, expect } from '@playwright/test';

test('the public home page renders', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Pharenos');
});
