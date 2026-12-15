import { test, expect } from '@playwright/test';
import { runSql } from './support/console.js';
import { e2eCategory } from './support/device-category.js';
import { signedCheckoutCompleted } from './support/stripe-webhook.js';

function isoDate(daysFromNow) {
    const date = new Date();
    date.setDate(date.getDate() + daysFromNow);
    const pad = (value) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

// The option label carries the price: pick it by its name.
async function selectCategory(select) {
    const value = await select
        .getByRole('option', { name: new RegExp(e2eCategory.name) })
        .getAttribute('value');
    await select.selectOption(value);
}

// CDC §8 deliverable: a verified requester publishes a paid request, on mobile and on desktop.
test('E1: a verified requester publishes a paid request, finds it in "Mes demandes" and opens its detail', async ({ page }, testInfo) => {
    const email = `e2e.requester.${testInfo.project.name}.${Date.now()}@example.com`;
    const password = 'un-mot-de-passe-e2e';
    const slotDay = isoDate(7);

    // 1. Sign up, then mark the account as verified (the e-mail link is not reachable from here).
    await page.goto('/register');
    await page.getByLabel('Prénom').fill('Camille');
    await page.getByLabel('Nom', { exact: true }).fill('Martin');
    await page.getByLabel('Adresse email').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(password);
    await page.getByLabel('Confirmation du mot de passe').fill(password);
    await page.getByLabel('J’accepte les conditions générales d’utilisation').check();
    await page.getByRole('button', { name: 'Créer mon compte' }).click();
    await expect(page.getByRole('button', { name: 'Se déconnecter' })).toBeVisible();
    runSql(`UPDATE \`user\` SET is_verified = 1 WHERE email = '${email}'`);

    // 2. New request.
    await page.getByRole('link', { name: 'Nouvelle demande' }).click();
    await expect(page).toHaveURL(/\/requests\/new/);

    // 3. Step 1: two devices (the second row comes from the form-collection controller).
    await selectCategory(page.getByLabel('Catégorie').first());
    await page.getByLabel('Désignation').first().fill('Portable de bureau');
    await page.getByLabel('Quantité').first().fill('2');
    await page.getByLabel('État').first().selectOption({ label: 'Fonctionnel' });
    await page.getByRole('button', { name: 'Ajouter un appareil' }).click();
    await selectCategory(page.getByLabel('Catégorie').last());
    await page.getByLabel('Désignation').last().fill('Portable de secours');
    await page.getByLabel('Quantité').last().fill('1');
    await page.getByLabel('État').last().selectOption({ label: 'Hors service' });
    await page.getByRole('button', { name: 'Continuer' }).click();

    await expect(page).toHaveURL(/\/requests\/\d+\/location/);

    // 4. Step 2: address, access, phone, comment and two slots.
    await page.getByLabel('Voie').fill('10 rue de la Paix');
    await page.getByLabel('Code postal').fill('75002');
    await page.getByLabel('Commune').fill('Paris');
    await page.getByLabel('Informations d’accès').fill('Code 1234, 3e étage');
    await page.getByLabel('Téléphone').fill('0612345678');
    await page.getByLabel('Commentaire').fill('Merci de sonner deux fois');
    await page.getByLabel('Date').first().fill(slotDay);
    await page.getByLabel('Début').first().fill('09:00');
    await page.getByLabel('Fin').first().fill('12:00');
    await page.getByRole('button', { name: 'Ajouter un créneau' }).click();
    await page.getByLabel('Date').last().fill(slotDay);
    await page.getByLabel('Début').last().fill('14:00');
    await page.getByLabel('Fin').last().fill('18:00');
    await page.getByRole('button', { name: 'Continuer' }).click();

    // 5. Summary: both devices, the total, the address and the slots.
    await expect(page).toHaveURL(/\/requests\/(\d+)\/summary/);
    const requestId = /\/requests\/(\d+)\/summary/.exec(page.url())[1];
    await expect(page.getByText('Portable de bureau')).toBeVisible();
    await expect(page.getByText('Portable de secours')).toBeVisible();
    await expect(page.getByText('37,50 €').first()).toBeVisible();
    await expect(page.getByText('10 rue de la Paix')).toBeVisible();
    await expect(page.getByText(/09[:h]00/)).toBeVisible();
    await expect(page.getByText(/14[:h]00/)).toBeVisible();

    // Without the data-wipe box: the summary again, with an error on the box.
    await page.getByRole('button', { name: 'Payer' }).click();
    await expect(page.locator('#checkout_dataWipeConfirmed_error')).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/requests/${requestId}/(summary|checkout)`));

    // 6. With the box: the app answers 303 to the hosted payment page. The browser does not route
    // a navigation that follows a redirect to another host, so the app's own POST is intercepted:
    // the redirect is read (not followed) and a stub page is served instead.
    let sessionId = '';
    await page.route('**/requests/*/checkout', async (route) => {
        const response = await route.fetch({ maxRedirects: 0 });
        const location = response.headers()['location'] ?? '';
        expect(location).toMatch(/^https:\/\/checkout\.stripe\.test\/pay\/cs_test_\w+$/);
        sessionId = /\/pay\/(cs_test_\w+)$/.exec(location)[1];
        await route.fulfill({
            status: 200,
            contentType: 'text/html',
            body: '<html><body><h1>Paiement de test</h1></body></html>',
        });
    });
    await page.getByLabel(/effacé mes données personnelles/i).check();
    await page.getByRole('button', { name: 'Payer' }).click();
    await expect(page.getByRole('heading', { name: 'Paiement de test' })).toBeVisible();
    expect(sessionId).toMatch(/^cs_test_\w+$/);
    await page.unroute('**/requests/*/checkout');

    // 7. Back on the site before the webhook: the payment is being confirmed.
    await page.goto(`/requests/${requestId}/payment/return?session_id=${sessionId}`);
    await expect(page.getByText(/en cours de confirmation/)).toBeVisible();

    // 8. The signed webhook arrives.
    const { payload, signature } = signedCheckoutCompleted(sessionId);
    const response = await page.request.post('/webhook/stripe', {
        data: payload,
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': signature },
    });
    expect(response.status()).toBe(200);

    // 9. The request is published, with its reference.
    await page.reload();
    const reference = /PH-[0-9A-HJKMNP-TV-Z]{8}/.exec(await page.locator('main').innerText())?.[0];
    expect(reference).toBeTruthy();
    await expect(page.getByText(/en cours de confirmation/)).toBeHidden();

    // 10. "Mes demandes" from the header (which may wrap on a phone): the request is listed.
    await page.getByRole('link', { name: 'Mes demandes' }).click();
    await expect(page).toHaveURL(/\/requests$/);
    const row = page.getByRole('row').filter({ hasText: reference });
    await expect(row).toHaveCount(1);
    await expect(row).toContainText('Publiée');
    await expect(row).toContainText('3 appareils');
    await expect(row).toContainText('Paris');

    // 11. The list does not scroll horizontally.
    const overflows = await page.evaluate(
        () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
    );
    expect(overflows).toBe(false);

    // 12. Filter on the status.
    await page.getByLabel('Statut').selectOption({ label: 'Publiée' });
    await page.getByRole('button', { name: 'Filtrer' }).click();
    await expect(page).toHaveURL(/status=published/);
    await expect(page.getByRole('row').filter({ hasText: reference })).toHaveCount(1);

    // 13. The detail, outside the Turbo Frame.
    await page
        .getByRole('row')
        .filter({ hasText: reference })
        .getByRole('link', { name: 'Voir le détail' })
        .click();
    await expect(page).toHaveURL(new RegExp(`/requests/${requestId}$`));
    await expect(page.getByText(reference).first()).toBeVisible();
    await expect(page.getByText('Publiée').first()).toBeVisible();
    await expect(page.getByText('37,50 €').first()).toBeVisible();
    await expect(page.getByText('Portable de bureau')).toBeVisible();
    await expect(page.getByText('10 rue de la Paix')).toBeVisible();
    await expect(page.locator('[aria-current="step"]')).toContainText('Publiée');
});
