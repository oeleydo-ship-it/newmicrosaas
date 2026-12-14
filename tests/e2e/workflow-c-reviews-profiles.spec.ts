import { execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

/**
 * Workflow C: reviews, owner response, notifications, and public/private profiles.
 *
 * Member writes a review -> owner sees notification and responds -> member sees response notification and
 * marks it read -> member updates public profile, verifies /u/{username} as guest, then switches profile
 * to private and verifies bio/reviews are hidden from guests.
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

test('member writes a review, owner responds with notifications, and profile privacy hides details', async ({ browser }) => {
    const stamp = Date.now().toString(36);
    const reviewTitle = `Great E2E tool ${stamp}`;
    const reviewBody = `This product saved our whole engineering team hours every week (${stamp}).`;
    const ownerReply = `Thanks so much for the thoughtful feedback (${stamp})!`;
    const bioText = `E2E bio text ${stamp}`;

    // ---- member: write a 5-star review -------------------------------------------------------------------------------
    const memberCtx = await browser.newContext();
    const member = await memberCtx.newPage();
    await login(member, MEMBER);

    await member.goto(`/products/${SLUG}`);
    await member.getByRole('radio', { name: '5 stars' }).click();
    await member.getByLabel('Title (optional)').fill(reviewTitle);
    await member.getByLabel('Your review').fill(reviewBody);
    await member.getByRole('button', { name: 'Post review' }).click();

    await expect(member.getByText(reviewTitle)).toBeVisible();
    await expect(member.getByText(reviewBody)).toBeVisible();

    // ---- owner: sees notification and responds to the review ---------------------------------------------------------
    const ownerCtx = await browser.newContext();
    const owner = await ownerCtx.newPage();
    await login(owner, OWNER);

    await expect(async () => {
        await owner.goto('/dashboard/notifications');
        await expect(owner.getByText(/E2E Community Product/).first()).toBeVisible({ timeout: 2_000 });
    }).toPass({ timeout: 90_000, intervals: [3_000] });

    await owner.goto(`/products/${SLUG}`);
    await expect(owner.getByText(reviewTitle)).toBeVisible();
    await owner.getByRole('button', { name: 'Respond' }).click();
    await owner.getByLabel('Your response as the owner').fill(ownerReply);
    await owner.getByRole('button', { name: 'Save response' }).click();
    await expect(owner.getByText(ownerReply)).toBeVisible();
    await ownerCtx.close();

    // ---- member: sees response notification and marks notifications read ---------------------------------------------
    await expect(async () => {
        await member.goto('/dashboard/notifications');
        await expect(member.getByText(/responded/i).first()).toBeVisible({ timeout: 2_000 });
    }).toPass({ timeout: 90_000, intervals: [3_000] });
    const markAll = member.getByRole('button', { name: /Mark all as read/ });
    if (await markAll.isVisible()) {
        await markAll.click();
        await expect(markAll).toHaveCount(0);
    }

    // ---- member: sets public profile bio, verifies guest view, then switches to private ------------------------------
    await member.goto('/dashboard/settings');
    const usernameInput = member.getByLabel('Username');
    const username = await usernameInput.inputValue();
    await member.getByLabel('Bio').fill(bioText);
    const privateToggle = member.getByLabel('Private profile');
    if (await privateToggle.isChecked()) {
        await privateToggle.uncheck();
    }
    await member.getByRole('button', { name: 'Save public profile' }).click();
    await expect(member.getByText('Public profile saved.', { exact: true }).first()).toBeVisible();

    // Guest sees public bio and review.
    const guestCtx = await browser.newContext();
    const guest = await guestCtx.newPage();
    await guest.goto(`/u/${username}`);
    await expect(guest.getByText(bioText)).toBeVisible();
    await expect(guest.getByText(reviewTitle)).toBeVisible();

    // Member switches profile to private.
    await member.goto('/dashboard/settings');
    await member.getByLabel('Private profile').check();
    await member.getByRole('button', { name: 'Save public profile' }).click();
    await expect(member.getByText('Public profile saved.', { exact: true }).first()).toBeVisible();

    // Guest now sees private notice and no bio or reviews.
    await guest.goto(`/u/${username}`);
    await expect(guest.getByText('This profile is private')).toBeVisible();
    await expect(guest.getByText(bioText)).toHaveCount(0);
    await expect(guest.getByText(reviewTitle)).toHaveCount(0);

    // Restore member profile to public so future runs start clean.
    await member.goto('/dashboard/settings');
    await member.getByLabel('Private profile').uncheck();
    await member.getByRole('button', { name: 'Save public profile' }).click();

    await guestCtx.close();
    await memberCtx.close();
});
