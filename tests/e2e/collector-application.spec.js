import { test, expect } from '@playwright/test';
import { randomSiret } from './support/siret.js';
import { signedAccountUpdated } from './support/stripe-webhook.js';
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

    // 5. The payout account (spec 006): Stripe's hosted page is replaced, only its address is checked.
    const payoutAccount = page.locator('#payout-account');
    await expect(payoutAccount.getByText('À créer')).toBeVisible();
    let accountId;
    await page.route('**/collector/payout-account', async (route) => {
        const response = await route.fetch({ maxRedirects: 0 });
        const location = response.headers()['location'] ?? '';
        accountId = /^https:\/\/connect\.stripe\.test\/onboarding\/(acct_test_\w+)$/.exec(
            location,
        )?.[1];
        expect(accountId).toBeTruthy();
        await route.fulfill({
            status: 200,
            contentType: 'text/html',
            body: '<html><body><h1>Inscription de test</h1></body></html>',
        });
    });
    await payoutAccount.getByRole('button', { name: 'Créer mon compte de paiement' }).click();
    await expect(page.getByRole('heading', { name: 'Inscription de test' })).toBeVisible();
    await page.unroute('**/collector/payout-account');

    // 6. Back on the site before the webhook: nothing is ready yet.
    await page.goto('/collector/payout-account/return');
    await expect(page.getByText(/Stripe vérifie vos informations/)).toBeVisible();
    await expect(payoutAccount.getByText('À compléter')).toBeVisible();
    await expectNoHorizontalScroll(page);

    // 7. The signed webhook arrives.
    const { payload, signature } = signedAccountUpdated(accountId);
    const response = await page.request.post('/webhook/stripe/connect', {
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': signature },
        data: payload,
    });
    expect(response.status()).toBe(200);
    await page.reload();
    await expect(payoutAccount.getByText('Prêt', { exact: true })).toBeVisible();
    await expect(
        payoutAccount.getByRole('button', { name: 'Ouvrir mon espace Stripe' }),
    ).toBeVisible();
    await expectNoHorizontalScroll(page);
});
