import { randomBytes } from 'node:crypto';
import { test, expect } from '@playwright/test';
import { runSql } from './support/console.js';
import { e2eCategory } from './support/device-category.js';
import { signedRefundUpdated } from './support/stripe-webhook.js';
import { createVerifiedAccount, verifiedAccountPassword } from './support/verified-account.js';

/* global document */

async function expectNoHorizontalScroll(page) {
    const overflows = await page.evaluate(
        () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
    );
    expect(overflows).toBe(false);
}

// A published request and its paid payment, inserted directly: publishing is the subject of publish-request.spec.js.
function insertPaidRequest(email, reference, paymentIntentId) {
    const requestId = `(SELECT id FROM pickup_request WHERE reference = '${reference}')`;
    runSql(
        `INSERT INTO pickup_request (reference, status, street, postal_code, city, latitude, longitude, contact_phone, created_at, published_at, requester_id) SELECT '${reference}', 'published', '10 rue de la Paix', '75002', 'Paris', 48.8690000, 2.3310000, '0612345678', NOW(), NOW(), id FROM \`user\` WHERE email = '${email}'`,
    );
    runSql(
        `INSERT INTO pickup_item (label, quantity, \`condition\`, unit_price_cents, pickup_request_id, device_category_id) SELECT 'Portable de bureau', 1, 'working', ${e2eCategory.priceCents}, ${requestId}, id FROM device_category WHERE name = '${e2eCategory.name}'`,
    );
    runSql(
        `INSERT INTO status_history (from_status, to_status, created_at, pickup_request_id) VALUES ('draft', 'published', NOW(), ${requestId})`,
    );
    runSql(
        `INSERT INTO payment (amount_cents, platform_fee_cents, collector_amount_cents, status, checkout_session_id, payment_intent_id, paid_at, pickup_request_id) VALUES (${e2eCategory.priceCents}, 250, 1000, 'paid', 'cs_${paymentIntentId}', '${paymentIntentId}', NOW(), ${requestId})`,
    );
}

test('008 E1: a requester cancels a published request and reads the refund once Stripe confirms it', async ({
    page,
}, testInfo) => {
    const unique = `${Date.now()}${randomBytes(3).toString('hex')}`;
    const email = `e2e.cancel.${testInfo.project.name}.${unique}@example.com`;
    const alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    const reference = `PH-${Array.from(randomBytes(8), (byte) => alphabet[byte % 32]).join('')}`;
    const paymentIntentId = `pi_e2e_${unique}`;
    const reason = 'Je garde finalement mon appareil';
    createVerifiedAccount(email);
    insertPaidRequest(email, reference, paymentIntentId);

    await page.goto('/login');
    await page.getByLabel('Adresse email').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(verifiedAccountPassword);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.getByRole('button', { name: 'Se déconnecter' })).toBeVisible();

    await page.goto('/requests');
    await page
        .getByRole('row')
        .filter({ hasText: reference })
        .getByRole('link', { name: 'Voir le détail' })
        .click();
    await expect(page.getByRole('heading', { name: reference })).toBeVisible();
    await expectNoHorizontalScroll(page);

    await page.getByRole('link', { name: 'Annuler la demande' }).click();
    await expect(page).toHaveURL(/\/requests\/\d+\/cancel$/);
    await expectNoHorizontalScroll(page);
    await page.getByRole('textbox').fill(reason);
    await page.getByRole('button', { name: 'Confirmer l’annulation' }).click();

    await expect(page).toHaveURL(/\/requests\/\d+$/);
    const main = page.locator('main');
    await expect(main.getByText('Annulée').first()).toBeVisible();
    await expect(main.getByText(reason)).toBeVisible();
    await expect(main.getByText(/Remboursement en cours/)).toBeVisible();
    await expectNoHorizontalScroll(page);

    // The worker does not run here: the signed webhook alone confirms the refund.
    const { payload, signature } = signedRefundUpdated(
        paymentIntentId,
        `re_e2e_${unique}`,
        e2eCategory.priceCents,
    );
    const response = await page.request.post('/webhook/stripe', {
        data: payload,
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': signature },
    });
    expect(response.status()).toBe(200);
    await page.reload();

    await expect(main.getByText(/Remboursement en cours/)).toBeHidden();
    const refunded = main
        .getByRole('alert')
        .or(main.getByRole('status'))
        .filter({ hasText: /rembours/i });
    await expect(refunded).toContainText('12,50 €');
    await expectNoHorizontalScroll(page);
});
