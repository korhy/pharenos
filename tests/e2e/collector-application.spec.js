import { test, expect } from '@playwright/test';
import { randomSiret } from './support/siret.js';
import { createVerifiedAccount, verifiedAccountPassword } from './support/verified-account.js';

async function expectNoHorizontalScroll(page) {
    const overflows = await page.evaluate(
        () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
    );
    expect(overflows).toBe(false);
}

// Spec 004: a verified requester applies as a collector, on mobile and on desktop.
test('E1: a verified requester applies as a collector, then changes the radius', async ({
    page,
}, testInfo) => {
    const email = `e2e.applicant.${testInfo.project.name}.${Date.now()}@example.com`;

    // 1. A verified account logs in.
    createVerifiedAccount(email);
    await page.goto('/login');
    await page.getByLabel('Adresse email').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(verifiedAccountPassword);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.getByRole('button', { name: 'Se déconnecter' })).toBeVisible();

    // 2. The collector space, from the header.
    await page.getByRole('link', { name: 'Espace collecteur' }).click();
    await expect(page).toHaveURL(/\/collector\/apply$/);
    await expect(page.getByRole('heading', { name: 'Devenir collecteur' })).toBeVisible();
    await expectNoHorizontalScroll(page);

    // 3. The reference application.
    await page.getByLabel('Code postal').fill('75002');
    await page.getByLabel('Commune de départ').fill('Paris');
    await page.getByLabel('Rayon d’intervention').selectOption({ label: '10 km' });
    await page.getByLabel('Véhicule').selectOption({ label: 'Voiture' });
    await page.getByLabel('Numéro SIRET').fill(randomSiret());
    await page.getByLabel('J’accepte la charte du collecteur').check();
    await page.getByRole('button', { name: 'Envoyer ma candidature' }).click();

    await expect(page).toHaveURL(/\/collector\/profile$/);
    await expect(page.getByRole('heading', { name: 'Mon profil collecteur' })).toBeVisible();
    await expect(page.getByText('En attente')).toBeVisible();
    await expect(page.getByText('10 km')).toBeVisible();
    await expectNoHorizontalScroll(page);

    // 4. A new radius: the status does not change.
    await page.getByRole('link', { name: 'Modifier' }).click();
    await expect(page).toHaveURL(/\/collector\/profile\/edit$/);
    await expectNoHorizontalScroll(page);
    await page.getByLabel('Rayon d’intervention').selectOption({ label: '20 km' });
    await page.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(page).toHaveURL(/\/collector\/profile$/);
    await expect(page.getByText('20 km')).toBeVisible();
    await expect(page.getByText('En attente')).toBeVisible();
});
