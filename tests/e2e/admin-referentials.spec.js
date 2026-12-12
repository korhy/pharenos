import { test, expect } from '@playwright/test';
import { adminAccount } from './support/admin-account.js';

// Admin journey (CDC §7.IV): create a category, then a collection point that accepts it.
test('E1: an administrator creates a category then a collection point that accepts it', async ({
    page,
}, testInfo) => {
    const suffix = `${testInfo.project.name}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
    const categoryName = `Ordinateur E2E ${suffix}`;
    const pointName = `Déchetterie E2E ${suffix}`;
    const isMobile = testInfo.project.name === 'mobile';

    await page.goto('/login');
    await page.getByLabel('Adresse email').fill(adminAccount.email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(adminAccount.password);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.getByRole('button', { name: 'Se déconnecter' })).toBeVisible();

    await page.getByRole('link', { name: 'Administration' }).click();
    await expect(page).toHaveURL(/\/admin\/categories/);
    await expect(
        page.getByRole('heading', { level: 1, name: 'Catégories d’appareils' }),
    ).toBeVisible();

    // Sidebar on desktop, horizontal navigation on mobile.
    const navigation = page.getByTestId(isMobile ? 'admin-mobile-nav' : 'admin-sidebar');
    await expect(navigation).toBeVisible();
    await expect(page.getByTestId(isMobile ? 'admin-sidebar' : 'admin-mobile-nav')).toBeHidden();
    await expect(navigation.getByRole('link', { name: 'Catégories' })).toHaveAttribute(
        'aria-current',
        'page',
    );
    await expect(navigation.getByRole('link', { name: 'Points de collecte' })).toBeVisible();

    await page.getByRole('link', { name: 'Ajouter une catégorie' }).click();
    await expect(page).toHaveURL(/\/admin\/categories\/new/);
    await expect(page.getByRole('heading', { level: 1, name: 'Nouvelle catégorie' })).toBeVisible();
    await page.getByLabel('Nom', { exact: true }).fill(categoryName);
    await page.getByLabel('Description').fill('Portables et ultraportables');
    await page.getByLabel('Prix').fill('12,50');
    await page.getByLabel('Encombrant').check();
    await page.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(page).toHaveURL(/\/admin\/categories$/);
    await expect(page.getByRole('status')).toBeVisible();
    await page.getByLabel(/Rechercher/).fill(categoryName);
    await page.getByLabel(/Rechercher/).press('Enter');
    // The search is a Turbo frame visit: let it finish before clicking anything else.
    await expect(page).toHaveURL(new RegExp('[?&]q='));
    await expect(page.locator('html')).not.toHaveAttribute('aria-busy', /.*/);
    const categoryRow = page.getByRole('row', { name: new RegExp(categoryName) });
    await expect(categoryRow).toContainText('12,50 €');

    await navigation.getByRole('link', { name: 'Points de collecte' }).click();
    await expect(page).toHaveURL(/\/admin\/collection-points/);
    await expect(page.getByRole('heading', { level: 1, name: 'Points de collecte' })).toBeVisible();
    await page.getByRole('link', { name: 'Ajouter un point de collecte' }).click();
    await expect(page).toHaveURL(/\/admin\/collection-points\/new/);
    await expect(
        page.getByRole('heading', { level: 1, name: 'Nouveau point de collecte' }),
    ).toBeVisible();
    await page.getByLabel('Nom', { exact: true }).fill(pointName);
    await page.getByLabel('Type').selectOption({ label: 'Déchetterie' });
    await page.getByLabel('Voie').fill('10 rue de la Paix');
    await page.getByLabel('Code postal').fill('75002');
    await page.getByLabel('Commune').fill('Paris');
    await page.getByLabel('Horaires').fill('Lun-Sam 9h-18h');
    await page.getByLabel(categoryName).check();
    await page.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(page).toHaveURL(/\/admin\/collection-points$/);
    await expect(page.getByRole('status')).toBeVisible();
    await page.getByLabel(/Rechercher/).fill(pointName);
    await page.getByLabel(/Rechercher/).press('Enter');
    // The search is a Turbo frame visit: let it finish before clicking anything else.
    await expect(page).toHaveURL(new RegExp('[?&]q='));
    await expect(page.locator('html')).not.toHaveAttribute('aria-busy', /.*/);
    const pointRow = page.getByRole('row', { name: new RegExp(pointName) });
    await expect(pointRow).toContainText('Déchetterie');
    await expect(pointRow).toContainText('Paris');
    await expect(page).toHaveURL(/\/admin\//);
});
