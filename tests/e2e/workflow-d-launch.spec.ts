import { execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

/**
 * Workflow D (Phase 5 gate): owner schedules a launch -> activation flips it to Live ->
 * member upvotes the launch and posts a comment -> owner replies -> daily ranking finalizes ->
 * finalized award badge renders and its SVG endpoint returns 200 image/svg+xml.
 */
const OWNER = { email: 'owner@example.test', password: process.env.E2E_OWNER_PASSWORD ?? 'dev-owner-password' };
const MEMBER = { email: 'member@example.test', password: process.env.E2E_MEMBER_PASSWORD ?? 'dev-member-password' };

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

test('owner schedules a launch, member votes and comments, and daily ranking awards an SVG badge', async ({ browser }) => {
    const stamp = Date.now().toString(36);
    const tagline = `E2E Launch Day ${stamp}`;
    const commentText = `Congrats on launching ${stamp}!`;
    const replyText = `Thank you for the support ${stamp}!`;

    // ---- owner: schedule a launch for today --------------------------------------------------------------------------
    const ownerCtx = await browser.newContext();
    const owner = await ownerCtx.newPage();
    await login(owner, OWNER);

    await owner.goto('/owner/launches/create');
    const launchDate = await owner.getByLabel(/Launch date/).inputValue();
    await owner.getByLabel('Launch tagline').fill(tagline);
    await owner.getByLabel('Launch notes (optional)').fill(`Launch notes for ${stamp}.`);
    await owner.getByRole('button', { name: /Schedule launch/i }).click();
    await owner.waitForURL('**/owner/launches', { waitUntil: 'domcontentloaded' });
    await expect(owner.getByText(tagline)).toBeVisible();

    // Activate scheduled launches via the scheduler command.
    execSync('docker compose exec -T app php artisan launches:activate', { stdio: 'inherit' });

    // ---- member: discover live launch, upvote, and comment -----------------------------------------------------------
    const memberCtx = await browser.newContext();
    const member = await memberCtx.newPage();
    await login(member, MEMBER);

    await member.goto('/launches');
    await expect(member.getByText(tagline)).toBeVisible();
    await member.getByRole('link', { name: 'E2E Community Product' }).first().click();
    await member.waitForURL(/\/launches\/e2e-community-product-/, { waitUntil: 'domcontentloaded' });
    const launchPath = new URL(member.url()).pathname;

    // Upvote launch (separate from product votes).
    const upvote = member.getByRole('button', { name: /Upvote launch \(0 votes\)/ });
    await expect(upvote).toBeVisible();
    await upvote.click();
    await expect(member.getByRole('button', { name: /Remove launch upvote \(1 vote\)/ })).toHaveAttribute('aria-pressed', 'true');

    // Post comment.
    await member.getByLabel('Add a comment').fill(commentText);
    await member.getByRole('button', { name: 'Post comment' }).click();
    await expect(member.getByText(commentText)).toBeVisible();
    await memberCtx.close();

    // ---- owner: reply to member's comment ----------------------------------------------------------------------------
    await owner.goto(launchPath);
    await expect(owner.getByText(commentText)).toBeVisible();
    await owner.getByRole('button', { name: 'Reply' }).first().click();
    await owner.getByPlaceholder('Write a reply...').fill(replyText);
    await owner.getByRole('button', { name: 'Post reply' }).click();
    await expect(owner.getByText(replyText)).toBeVisible();
    await ownerCtx.close();

    // ---- finalize daily ranking and verify award badge SVG -----------------------------------------------------------
    execSync(`docker compose exec -T app php artisan launches:finalize-daily --date=${launchDate}`, { stdio: 'inherit' });

    const guestCtx = await browser.newContext();
    const guest = await guestCtx.newPage();
    await guest.goto(launchPath);
    await expect(guest.getByText(/Product of the Day|Top 5/).first()).toBeVisible();

    const badgeLink = guest.getByRole('link', { name: 'Open embeddable SVG badge' });
    await expect(badgeLink).toBeVisible();
    const badgeHref = await badgeLink.getAttribute('href');
    expect(badgeHref).toMatch(/\/badges\/\d+\.svg$/);

    const svgResponse = await guest.request.get(badgeHref!);
    expect(svgResponse.status()).toBe(200);
    expect(svgResponse.headers()['content-type']).toContain('image/svg+xml');
    expect(await svgResponse.text()).toContain('<svg');
    await guestCtx.close();
});
