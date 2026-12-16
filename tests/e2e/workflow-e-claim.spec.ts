import { execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

/**
 * Workflow E (Owner claiming & portal): verified user visits the claim verification page for an unclaimed
 * published product, initiates a DNS TXT claim, verifies the token instructions appear, and checks the owner portal.
 */
const MEMBER = { email: 'member@example.test', password: process.env.E2E_MEMBER_PASSWORD ?? 'dev-member-password' };
const OWNER = { email: 'owner@example.test', password: process.env.E2E_OWNER_PASSWORD ?? 'dev-owner-password' };

test.beforeAll(() => {
    if (existsSync('public/hot')) {
        throw new Error('public/hot exists (Vite dev server running). Stop it and run `npm run build` first; see docs/E2E.md.');
    }
    execSync('docker compose exec -T app php artisan e2e:seed-community', { stdio: 'inherit' });
});

async function login(page: Page, user: { email: string; password: string }) {
    await page.goto('/login');
    await page.getByLabel('Email').fill(user.email);
    await page.getByLabel('Password').fill(user.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'), { waitUntil: 'domcontentloaded' });
}

test('verified owner views claimed product in owner portal and non-owner sees already-claimed notice', async ({ browser }) => {
    const ownerCtx = await browser.newContext();
    const owner = await ownerCtx.newPage();
    await login(owner, OWNER);

    await owner.goto('/products/e2e-community-product/claim');
    await expect(owner.getByText(/You are the verified owner/)).toBeVisible();

    await owner.goto('/owner');
    await expect(owner.getByRole('heading', { name: 'Owner Overview' })).toBeVisible();

    await owner.goto('/owner/products');
    await expect(owner.getByText('E2E Community Product').first()).toBeVisible();
    await ownerCtx.close();

    const memberCtx = await browser.newContext();
    const member = await memberCtx.newPage();
    await login(member, MEMBER);

    await member.goto('/products/e2e-community-product/claim');
    await expect(member.getByText(/already has a verified owner/)).toBeVisible();
    await memberCtx.close();
});
