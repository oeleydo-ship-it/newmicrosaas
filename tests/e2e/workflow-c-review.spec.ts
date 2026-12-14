import { expect, test, type Page } from '@playwright/test';
import { login, MEMBER, OWNER, PRODUCT_NAME, PRODUCT_PATH, prepareCommunityFixture } from './helpers';

/**
 * Workflow C: a user logs in -> writes a review -> the review is saved -> the product rating recalculates -> the
 * product owner responds (and the review author is notified).
 *
 * Runs against the dev stack (docs/E2E.md) with the queue worker up (in-app notifications are queued). The fixture
 * product (no reviews) and its owner come from `php artisan e2e:seed-community`; the reviewer is the DevSeeder member.
 */
const BODY = `Playwright review ${Date.now().toString(36)}: setup took ten minutes and the team loves it.`;
const RESPONSE = 'Thanks for the kind words, more integrations are on the way.';

test.beforeAll(() => prepareCommunityFixture());

/** schema.org data of the page: aggregateRating exists only when there is at least one visible review. */
async function aggregateRating(page: Page) {
    const json = await page.locator('script[type="application/ld+json"]').first().textContent();
    return (JSON.parse(json ?? '{}') as { aggregateRating?: { ratingValue: number; reviewCount: number } }).aggregateRating;
}

async function expectNotification(page: Page, text: string) {
    await expect(async () => {
        await page.goto('/dashboard/notifications');
        await expect(page.getByText(text).first()).toBeVisible({ timeout: 2_000 });
    }).toPass({ timeout: 120_000, intervals: [2_000] });
}

test('a member reviews a product, the rating recalculates, and the owner responds', async ({ browser }) => {
    // ---- member: write a review --------------------------------------------------------------------------------------
    const memberCtx = await browser.newContext();
    const member = await memberCtx.newPage();
    await login(member, MEMBER);
    await member.goto(PRODUCT_PATH);

    await expect(member.getByText('No ratings yet')).toBeVisible();
    await expect(member.getByText('No reviews yet. Be the first to share your experience.')).toBeVisible();
    expect(await aggregateRating(member)).toBeUndefined();

    const form = member.getByRole('form', { name: 'Write a review' });
    await form.getByRole('radio', { name: '5 stars' }).click();
    await form.getByLabel('Title (optional)').fill('Great for teams');
    await form.getByLabel('Your review').fill(BODY);
    const created = member.waitForResponse((r) => r.url().endsWith(`${PRODUCT_PATH}/reviews`) && r.request().method() === 'POST');
    await form.getByRole('button', { name: 'Post review' }).click();
    expect((await created).status()).toBeLessThan(400);

    // ---- the review is saved and the rating recalculated -----------------------------------------------------------------
    const mine = member.getByRole('region', { name: 'Your review' });
    await expect(mine.getByText(BODY)).toBeVisible();
    await expect(member.getByText('5.0 (1 reviews)')).toBeVisible();
    await expect(member.getByText('1 review', { exact: true })).toBeVisible();

    await member.reload();
    await expect(member.getByText('5.0 (1 reviews)')).toBeVisible();
    await expect(member.getByRole('region', { name: 'Your review' }).getByText(BODY)).toBeVisible();
    expect(await aggregateRating(member)).toMatchObject({ ratingValue: 5, reviewCount: 1 });

    // A second review by the same user is not offered.
    await expect(member.getByRole('form', { name: 'Write a review' })).toHaveCount(0);

    // The review shows up in the member's dashboard.
    await member.goto('/dashboard/reviews');
    await expect(member.getByText(BODY)).toBeVisible();

    // ---- owner: sees the notification, responds ------------------------------------------------------------------------
    const ownerCtx = await browser.newContext();
    const owner = await ownerCtx.newPage();
    await login(owner, OWNER);
    await expectNotification(owner, `New 5-star review on "${PRODUCT_NAME}".`);

    await owner.goto(PRODUCT_PATH);
    // The owner cannot review their own product, but can respond to reviews.
    await expect(owner.getByRole('form', { name: 'Write a review' })).toHaveCount(0);
    await expect(owner.getByText('You own this product, so you cannot review it.')).toBeVisible();
    await owner.getByRole('button', { name: 'Respond' }).click();
    await owner.getByLabel('Your response as the owner').fill(RESPONSE);
    const responded = owner.waitForResponse((r) => /\/reviews\/\d+\/response$/.test(r.url()) && r.request().method() === 'PUT');
    await owner.getByRole('button', { name: 'Save response' }).click();
    expect((await responded).status()).toBeLessThan(400);
    await expect(owner.getByText(RESPONSE)).toBeVisible();
    await expect(owner.getByText('Response from the owner')).toBeVisible();
    await ownerCtx.close();

    // ---- member: the response is public and the author is notified -------------------------------------------------------
    await member.goto(PRODUCT_PATH);
    await expect(member.getByText(RESPONSE)).toBeVisible();
    await expectNotification(member, `The owner of "${PRODUCT_NAME}" responded to your review.`);
    await memberCtx.close();

    // ---- a guest sees the review, the rating and the response ------------------------------------------------------------
    const guestCtx = await browser.newContext();
    const guest = await guestCtx.newPage();
    await guest.goto(PRODUCT_PATH);
    await expect(guest.getByText(BODY)).toBeVisible();
    await expect(guest.getByText(RESPONSE)).toBeVisible();
    await expect(guest.getByText('5.0 (1 reviews)')).toBeVisible();
    await guestCtx.close();
});
