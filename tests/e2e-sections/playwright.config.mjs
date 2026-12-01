import { defineConfig } from '@playwright/test';

// Standalone e2e against a LIVE Flute stack (default http://localhost:8080), not run in CI.
export default defineConfig({
  testDir: '.',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 90_000,
  reporter: 'list',
  use: {
    baseURL: process.env.FLUTE_URL || 'http://localhost:8080',
    headless: true,
    trace: 'off',
    // Pre-existing prefetch 404s (/pricing, /meet) show up in the console —
    // that is known noise, so this suite makes no console assertions.
  },
});
