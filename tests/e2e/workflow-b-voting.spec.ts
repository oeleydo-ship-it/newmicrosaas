import { expect, test } from '@playwright/test';
import { login, MEMBER, PRODUCT_NAME, PRODUCT_PATH, prepareCommunityFixture } from './helpers';

/**
 * Workflow B: a user logs in -> visits a product -> upvotes -> the vote count updates -> removes the vote -> the count
 * updates correctly (and the server agrees after a reload).
 *
 * Runs against the dev stack (docs/E2E.md). The fixture product (no votes) and its owner come from
 * `php artisan e2e:seed-community`; the voter is the DevSeeder member.
 */
test.beforeAll(() => prepareCommunityFixture());

test('a member upvotes a product and then removes the vote', async ({ page }) => {
    await login(page, MEMBER);
    await page.goto(PRODUCT_PATH);
    await expect(page.getByRole('heading', { level: 1, name: PRODUCT_NAME })).toBeVisible();

    // The header button (the fixture product has no category, so there are no similar-product cards with their own buttons).
    const upvote = page.getByRole('button', { name: /upvote/i });
    await expect(upvote).toHaveCount(1);
    await expect(upvote).toHaveAccessibleName('Upvote (0 votes)');
    await expect(upvote).toHaveAttribute('aria-pressed', 'false');

    // ---- upvote: the count goes 0 -> 1 and the server persists it --------------------------------------------------
    const voted = page.waitForResponse((r) => r.url().endsWith(`${PRODUCT_PATH}/vote`) && r.request().method() === 'POST');
    await upvote.click();
    expect((await voted).status()).toBe(200);
    await expect(upvote).toHaveAccessibleName('Remove upvote (1 vote)');
    await expect(upvote).toHaveAttribute('aria-pressed', 'true');
    await expect(upvote).toContainText('1');

    await page.reload();
    await expect(upvote).toHaveAccessibleName('Remove upvote (1 vote)');
    await expect(upvote).toHaveAttribute('aria-pressed', 'true');

    // ---- remove the vote: 1 -> 0 ---------------------------------------------------------------------------------
    await page.goto(PRODUCT_PATH);
    const again = page.getByRole('button', { name: /upvote/i });
    const removed = page.waitForResponse((r) => r.url().endsWith(`${PRODUCT_PATH}/vote`) && r.request().method() === 'DELETE');
    await again.click();
    expect((await removed).status()).toBe(200);
    await expect(again).toHaveAccessibleName('Upvote (0 votes)');
    await expect(again).toHaveAttribute('aria-pressed', 'false');
    await expect(again).toContainText('0');

    await page.reload();
    await expect(page.getByRole('button', { name: /upvote/i })).toHaveAccessibleName('Upvote (0 votes)');
});

test('a guest who clicks upvote is sent to log in and nothing is counted', async ({ page }) => {
    await page.goto(PRODUCT_PATH);
    await page.getByRole('button', { name: /upvote/i }).click();
    await page.waitForURL('**/login');
    await page.goto(PRODUCT_PATH);
    await expect(page.getByRole('button', { name: /upvote/i })).toHaveAccessibleName('Upvote (0 votes)');
});
