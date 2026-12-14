import { execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { type Page } from '@playwright/test';

export const MEMBER = { email: 'member@example.test', password: process.env.E2E_MEMBER_PASSWORD ?? 'dev-member-password' };
export const OWNER = { email: 'owner@example.test', password: process.env.E2E_OWNER_PASSWORD ?? 'dev-owner-password' };
export const PRODUCT_PATH = '/products/e2e-community-product';
export const PRODUCT_NAME = 'E2E Community Product';

/** Shared beforeAll of workflows B and C: built assets only, then a fresh fixture product (see docs/E2E.md). */
export function prepareCommunityFixture() {
    // The dev Vite server advertises http://0.0.0.0:5173, which Chromium refuses; run against the built assets instead.
    if (existsSync('public/hot')) {
        throw new Error('public/hot exists (Vite dev server running). Stop it and run `npm run build` first; see docs/E2E.md.');
    }
    execSync('docker compose exec -T app php artisan db:seed --class=DevSeeder', { stdio: 'inherit' });
    execSync('docker compose exec -T app php artisan e2e:seed-community', { stdio: 'inherit' });
}

export async function login(page: Page, user: { email: string; password: string }) {
    await page.goto('/login');
    await page.getByLabel('Email').fill(user.email);
    await page.getByLabel('Password').fill(user.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'), { waitUntil: 'domcontentloaded' });
}
