import { test, expect } from '@playwright/test';

// Base of every journey: a visitor creates an account, logs out, logs back in (CDC §7.I).
test('a visitor signs up, logs out and logs back in', async ({ page }, testInfo) => {
    const email = `e2e.${testInfo.project.name}.${Date.now()}@example.com`;
    const password = 'un-mot-de-passe-e2e';

    await page.goto('/register');
    await page.getByLabel('Prénom').fill('Camille');
    await page.getByLabel('Nom', { exact: true }).fill('Martin');
    await page.getByLabel('Adresse email').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(password);
    await page.getByLabel('Confirmation du mot de passe').fill(password);
    await page.getByLabel('J’accepte les conditions générales d’utilisation').check();
    await page.getByRole('button', { name: 'Créer mon compte' }).click();

    await expect(page.getByText('Vérifiez votre adresse email')).toBeVisible();

    await page.getByRole('button', { name: 'Se déconnecter' }).click();
    await expect(page.getByRole('link', { name: 'Se connecter' })).toBeVisible();

    await page.getByRole('link', { name: 'Se connecter' }).click();
    await page.getByLabel('Adresse email').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Se connecter' }).click();

    await expect(page.getByRole('button', { name: 'Se déconnecter' })).toBeVisible();
});
