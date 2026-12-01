import { defineConfig } from '@playwright/test';

// Standalone browser e2e (NOT in CI): global-setup migrates the DB and starts the dev server when none runs.
export default defineConfig({
  testDir: 'specs',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 120_000,
  expect: { timeout: 30_000 },
  reporter: 'list',
  globalSetup: './global-setup.mjs',
  globalTeardown: './global-teardown.mjs',
  outputDir: 'test-results',
  use: {
    baseURL: process.env.FLUTE_URL || 'http://localhost:8088',
    headless: true,
    storageState: '.auth/admin.json',
    screenshot: 'only-on-failure',
    trace: 'off',
  },
});
