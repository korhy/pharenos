import { test, expect } from '@playwright/test';
import { adminAccount } from './support/admin-account.js';
import { runSql } from './support/console.js';
import { randomSiret } from './support/siret.js';
import { signedAccountUpdated } from './support/stripe-webhook.js';
import { createVerifiedAccount, verifiedAccountPassword } from './support/verified-account.js';

/* global document, URL */

async function expectNoHorizontalScroll(page) {
    const overflows = await page.evaluate(
        () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
    );
    expect(overflows).toBe(false);
}

async function logIn(page, email, password) {
    await page.goto('/login');
    await page.getByLabel('Adresse email').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.getByRole('button', { name: 'Se déconnecter' })).toBeVisible();
}

// A change of role may end the session: the candidate then logs in again (spec 007).
async function openProfile(page, email) {
    await page.goto('/collector/profile');
    if (new URL(page.url()).pathname === '/login') {
        await logIn(page, email, verifiedAccountPassword);
        await page.goto('/collector/profile');
    }
    await expect(page.getByRole('heading', { name: 'Mon profil collecteur' })).toBeVisible();
}

// Earlier runs may leave pending profiles: the new one, the most recent, can be on a later page.
async function openCandidate(page, name) {
    const row = page.getByRole('row', { name: new RegExp(name) });
    for (let number = 1; number <= 50; number += 1) {
        await page.goto(`/admin/collectors?page=${number}`);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        if ((await row.count()) > 0) {
            break;
        }
    }
    await expectNoHorizontalScroll(page);
    await row.getByRole('link').first().click();
    await expect(page).toHaveURL(/\/admin\/collectors\/\d+$/);
    await expectNoHorizontalScroll(page);
}

async function giveReason(page, action, reason) {
    await page.getByRole('main').getByRole('link', { name: action }).click();
    await expect(page).toHaveURL(/\/admin\/collectors\/\d+\/(reject|withdraw)$/);
    await expectNoHorizontalScroll(page);
    await page.getByLabel(/Motif/).fill(reason);
    await page
        .getByRole('main')
        .getByRole('button', { name: /Refuser|Retirer/ })
        .click();
    await expect(page).toHaveURL(/\/admin\/collectors\/\d+$/);
    await expect(page.getByRole('status')).toBeVisible();
}

// Spec 007, E1: refusal, correction, approval then withdrawal, on mobile and on desktop.
test('E1: an administrator reviews a candidate who corrects a refused application', async ({
    page,
    browser,
}, testInfo) => {
    const suffix = `${testInfo.project.name}${Date.now()}`;
    const email = `e2e.review.${suffix}@example.com`;
    const lastName = `Revue${suffix}`;
    createVerifiedAccount(email);
    runSql(`UPDATE \`user\` SET last_name = '${lastName}' WHERE email = '${email}'`);

    // 1. The candidate applies, then completes the payout account (signed webhook).
    await logIn(page, email, verifiedAccountPassword);
    await page.goto('/collector/apply');
    await page.getByLabel('Code postal').fill('75002');
    await page.getByLabel('Commune de départ').fill('Paris');
    await page.getByLabel('Rayon d’intervention').selectOption({ label: '10 km' });
    await page.getByLabel('Véhicule').selectOption({ label: 'Voiture' });
    await page.getByLabel('Numéro SIRET').fill(randomSiret());
    await page.getByLabel('J’accepte la charte du collecteur').check();
    await page.getByRole('button', { name: 'Envoyer ma candidature' }).click();
    await expect(page).toHaveURL(/\/collector\/profile$/);

    let accountId;
    await page.route('**/collector/payout-account', async (route) => {
        const response = await route.fetch({ maxRedirects: 0 });
        accountId = /onboarding\/(acct_test_\w+)$/.exec(response.headers()['location'] ?? '')?.[1];
        await route.fulfill({ status: 200, contentType: 'text/html', body: '<h1>Test</h1>' });
    });
    await page.getByRole('button', { name: 'Créer mon compte de paiement' }).click();
    await expect(page.getByRole('heading', { name: 'Test' })).toBeVisible();
    await page.unroute('**/collector/payout-account');
    const { payload, signature } = signedAccountUpdated(accountId);
    const webhook = await page.request.post('/webhook/stripe/connect', {
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': signature },
        data: payload,
    });
    expect(webhook.status()).toBe(200);

    // 2. The administrator refuses with a reason.
    const adminContext = await browser.newContext(testInfo.project.use);
    const admin = await adminContext.newPage();
    await logIn(admin, adminAccount.email, adminAccount.password);
    await admin.goto('/admin');
    const isMobile = testInfo.project.name === 'mobile';
    await admin
        .getByTestId(isMobile ? 'admin-mobile-nav' : 'admin-sidebar')
        .getByRole('link', { name: 'Collecteurs' })
        .click();
    await expect(admin).toHaveURL(/\/admin\/collectors/);
    await openCandidate(admin, lastName);
    await giveReason(admin, 'Refuser la candidature', 'Commune à corriger');

    // 3. The candidate reads it, corrects and sends again.
    await openProfile(page, email);
    await expect(page.getByText('Commune à corriger')).toBeVisible();
    await expectNoHorizontalScroll(page);
    await page.getByRole('link', { name: 'Corriger ma candidature' }).click();
    await expect(page).toHaveURL(/\/collector\/profile\/resubmit$/);
    await expectNoHorizontalScroll(page);
    await page.getByLabel('Commune de départ').fill('Lyon');
    await page.getByLabel('Code postal').fill('69002');
    await page.getByLabel('J’accepte la charte du collecteur').check();
    await page
        .getByRole('main')
        .getByRole('button', { name: /candidature/ })
        .click();
    await expect(page).toHaveURL(/\/collector\/profile$/);
    await expect(page.getByRole('main').getByText('En attente', { exact: true })).toBeVisible();

    // 4. Approval.
    await openCandidate(admin, lastName);
    await admin.getByRole('button', { name: 'Valider la candidature' }).click();
    await expect(admin.getByRole('status')).toBeVisible();
    await openProfile(page, email);
    await expect(page.getByRole('main').getByText('Validé', { exact: true })).toBeVisible();
    await expectNoHorizontalScroll(page);

    // 5. Withdrawal, from the page of the approved profile the administrator is on.
    await giveReason(admin, 'Retirer la validation', 'Assurance expirée');
    await openProfile(page, email);
    await expect(page.getByText('Assurance expirée')).toBeVisible();
    await expectNoHorizontalScroll(page);

    await adminContext.close();
});
