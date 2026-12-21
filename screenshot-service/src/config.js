// All tunables in one place; every value has a safe default and is clamped.

const int = (env, name, def, min, max) => {
  const raw = env[name];
  const n = raw === undefined || raw === '' ? def : Number.parseInt(raw, 10);
  if (!Number.isFinite(n)) return def;
  return Math.min(max, Math.max(min, n));
};

export function loadConfig(env = process.env) {
  return Object.freeze({
      port: int(env, 'PORT', 3000, 1, 65535),
      host: env.HOST || '0.0.0.0',
      token: env.SCREENSHOT_SERVICE_TOKEN || '',
      // Chromium egress goes ONLY through this proxy (squid, which also denies private ranges). Empty = no proxy (tests/dev only).
      proxy: env.EGRESS_PROXY_URL || '',
      maxConcurrency: int(env, 'SCREENSHOT_MAX_CONCURRENCY', 2, 1, 8),
      queueWaitMs: int(env, 'SCREENSHOT_QUEUE_WAIT_MS', 3000, 0, 20000),
      navigationTimeoutMs: int(env, 'NAVIGATION_TIMEOUT_MS', 15000, 1000, 30000),
      requestBudgetMs: int(env, 'REQUEST_BUDGET_MS', 22000, 5000, 60000),
      maxResourceBytes: int(env, 'MAX_RESOURCE_BYTES', 10 * 1024 * 1024, 1024, 50 * 1024 * 1024),
      maxTotalBytes: int(env, 'MAX_TOTAL_BYTES', 25 * 1024 * 1024, 1024, 100 * 1024 * 1024),
      maxScreenshotBytes: int(env, 'MAX_SCREENSHOT_BYTES', 8 * 1024 * 1024, 1024, 12 * 1024 * 1024),
      maxHtmlBytes: int(env, 'MAX_HTML_BYTES', 4 * 1024 * 1024, 1024, 8 * 1024 * 1024),
      // Worst case a request spends: DNS pre-check (3s) + queue wait (3s) + budget (22s) = 28s, under the app's 30s timeout.
      maxRequestBodyBytes: 4096,
      // The Chromium sandbox is ON unless explicitly disabled (see docs/SCREENSHOTS.md for the one case that needs it off).
      sandbox: (env.CHROMIUM_SANDBOX ?? 'true') !== 'false',
  });
}

export const VIEWPORTS = Object.freeze({
  desktop: { width: 1440, height: 900, isMobile: false, hasTouch: false, deviceScaleFactor: 1 },
  mobile: { width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 1 },
});
