import { execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

/**
 * Workflow B: product upvoting and private bookmarking.
 *
 * Member upvotes a product, reloads to verify persistence, toggles the upvote off and back on;
 * bookmarks the product, verifies it in /dashboard/bookmarks, confirms another user cannot see
 * the bookmark, then removes it.
 */
const SLUG = 'e2e-community-product';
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

test('a member upvotes and bookmarks a product, and bookmarks stay private', async ({ browser }) => {
    const memberCtx = await browser.newContext();
    const member = await memberCtx.newPage();
    await login(member, MEMBER);

    // ---- upvote and verify persistence -------------------------------------------------------------------------------
    await member.goto(`/products/${SLUG}`);
    const upvote = member.getByRole('button', { name: /Upvote \(0 votes\)/ });
    await expect(upvote).toBeVisible();
    await upvote.click();

    const upvoted = member.getByRole('button', { name: /Remove upvote \(1 vote\)/ });
    await expect(upvoted).toBeVisible();
    await expect(upvoted).toHaveAttribute('aria-pressed', 'true');

    await member.reload({ waitUntil: 'domcontentloaded' });
    await expect(member.getByRole('button', { name: /Remove upvote \(1 vote\)/ })).toHaveAttribute('aria-pressed', 'true');

    // Remove upvote and verify count returns to 0.
    await member.getByRole('button', { name: /Remove upvote \(1 vote\)/ }).click();
    await expect(member.getByRole('button', { name: /Upvote \(0 votes\)/ })).toHaveAttribute('aria-pressed', 'false');

    // ---- bookmark and verify in /dashboard/bookmarks -----------------------------------------------------------------
    const bookmark = member.getByRole('button', { name: 'Bookmark', exact: true });
    await bookmark.click();
    await expect(member.getByRole('button', { name: 'Remove bookmark', exact: true })).toHaveAttribute('aria-pressed', 'true');

    await member.goto('/dashboard/bookmarks');
    await expect(member.getByText('E2E Community Product').first()).toBeVisible();

    // ---- another user does not see the member's bookmark -------------------------------------------------------------
    const otherCtx = await browser.newContext();
    const other = await otherCtx.newPage();
    await login(other, OWNER);
    await other.goto(`/products/${SLUG}`);
    await expect(other.getByRole('button', { name: 'Bookmark', exact: true })).toHaveAttribute('aria-pressed', 'false');
    await other.goto('/dashboard/bookmarks');
    await expect(other.getByText('E2E Community Product')).toHaveCount(0);
    await otherCtx.close();

    // ---- remove bookmark and confirm it leaves the dashboard ---------------------------------------------------------
    await member.goto(`/products/${SLUG}`);
    await member.getByRole('button', { name: 'Remove bookmark', exact: true }).click();
    await expect(member.getByRole('button', { name: 'Bookmark', exact: true })).toHaveAttribute('aria-pressed', 'false');

    await member.goto('/dashboard/bookmarks');
    await expect(member.getByText('E2E Community Product')).toHaveCount(0);
    await memberCtx.close();
});
