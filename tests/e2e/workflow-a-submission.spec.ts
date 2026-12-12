import { execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

/**
 * Workflow A: submit a URL -> extraction progress -> edit the preview -> submit for review -> admin approves ->
 * the product is on the homepage and in the directory.
 *
 * Runs against the dev stack with AI_DRIVER=fake, SCREENSHOT_DRIVER=null, E2E_ALLOW_HOSTS=fixture.e2e.example.com,
 * the `e2e` compose profile (fixture site) and the queue worker up. The users are the DevSeeder ones (local only).
 */
const FIXTURE_URL = 'http://fixture.e2e.example.com/full.html';
const NAME = `E2E Acme Notes ${Date.now().toString(36)}`;

const MEMBER = { email: 'member@example.test', password: process.env.E2E_MEMBER_PASSWORD ?? 'dev-member-password' };
const ADMIN = { email: 'superadmin@example.test', password: process.env.E2E_ADMIN_PASSWORD ?? 'dev-super-admin-password' };

test.beforeAll(() => {
    // The dev Vite server advertises http://0.0.0.0:5173, which Chromium refuses; run against the built assets instead.
    if (existsSync('public/hot')) {
        throw new Error('public/hot exists (Vite dev server running). Stop it and run `npm run build` first; see docs/E2E.md.');
    }
    // Remove leftovers from a previous run so the duplicate check does not block this one.
    execSync('docker compose exec -T app php artisan e2e:reset', { stdio: 'inherit' });
});

async function login(page: Page, user: { email: string; password: string }) {
    await page.goto('/login');
    await page.getByLabel('Email').fill(user.email);
    await page.getByLabel('Password').fill(user.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'), { waitUntil: 'domcontentloaded' });
}

test('a member submits a site, an admin approves it, and it goes live', async ({ browser }) => {
    // ---- member: submit and watch progress ---------------------------------------------------------------------------
    const memberCtx = await browser.newContext();
    const member = await memberCtx.newPage();
    await login(member, MEMBER);

    await member.goto('/submit');
    await member.getByLabel('Enter your website URL').fill(FIXTURE_URL);
    await member.getByRole('button', { name: 'Analyze Website' }).click();

    await member.waitForURL(/\/submissions\/\d+\/progress$/, { waitUntil: 'domcontentloaded' });
    const submissionId = member.url().match(/submissions\/(\d+)\/progress/)![1];

    const review = member.getByRole('link', { name: 'Review and edit your listing' });
    await expect(review).toBeVisible({ timeout: 240_000 }); // polling reaches "ready"
    await review.click();

    // ---- member: edit a field and submit for review -----------------------------------------------------------------
    await member.waitForURL(`**/submissions/${submissionId}/preview`, { waitUntil: 'domcontentloaded' });
    await member.getByLabel('Name').fill(NAME);
    await member.getByRole('button', { name: 'Submit for review' }).click();
    await member.waitForURL(`**/submissions/${submissionId}/progress`, { waitUntil: 'domcontentloaded' });
    await expect(member.getByText(/in review|waiting for review|submitted/i).first()).toBeVisible();

    // Not public yet.
    await member.goto('/products');
    await expect(member.getByText(NAME)).toHaveCount(0);
    await memberCtx.close();

    // ---- admin: approve ---------------------------------------------------------------------------------------------
    const adminCtx = await browser.newContext();
    const admin = await adminCtx.newPage();
    admin.on('pageerror', (e) => console.log('admin pageerror:', e.message));
    admin.on('console', (m) => m.type() === 'error' && console.log('admin console:', m.text()));
    await login(admin, ADMIN);
    await admin.goto(`/admin/submissions/${submissionId}`);
    await expect(admin.getByText(NAME).first()).toBeVisible();
    await admin.getByRole('button', { name: 'Approve', exact: true }).click();
    await admin.getByRole('dialog').getByRole('button', { name: 'Approve', exact: true }).click();
    await expect(admin.getByText(/It is now live/).first()).toBeVisible();
    await adminCtx.close();

    // ---- public: visible on / and /products -------------------------------------------------------------------------
    const publicCtx = await browser.newContext();
    const visitor = await publicCtx.newPage();
    await visitor.goto('/products');
    await expect(visitor.getByText(NAME).first()).toBeVisible();
    await visitor.goto('/');
    await expect(visitor.getByText(NAME).first()).toBeVisible();
    await publicCtx.close();
});
