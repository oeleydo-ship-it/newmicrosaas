import { defineConfig, devices } from '@playwright/test';

// Workflow A end-to-end run against the local dev stack. See docs/E2E.md.
export default defineConfig({
    testDir: './tests/e2e',
    timeout: 420_000,
    expect: { timeout: 60_000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        navigationTimeout: 90_000,
        actionTimeout: 60_000,
        baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8010' /* default = APP_URL of the dev stack: http://localhost:${FORWARD_APP_PORT} */,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: {
        navigationTimeout: 90_000,
        actionTimeout: 60_000, ...devices['Desktop Chrome'] } }],
});
