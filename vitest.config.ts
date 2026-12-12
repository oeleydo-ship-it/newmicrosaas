import react from '@vitejs/plugin-react';
import path from 'node:path';
import { defineConfig } from 'vitest/config';

// Unit/component tests only (tests/js). Playwright specs in tests/e2e are never picked up.
export default defineConfig({
    plugins: [react()],
    resolve: { alias: { '@': path.resolve(__dirname, 'resources/js') } },
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.{ts,tsx}'],
        exclude: ['tests/e2e/**', 'node_modules/**'],
        setupFiles: ['tests/js/setup.ts'],
        css: false,
        restoreMocks: true,
    },
});
