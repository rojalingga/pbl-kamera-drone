import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: '.',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 45000,
  reporter: [['list'], ['json', { outputFile: '../../docs/testing/evidence/playwright-results.json' }]],
  use: {
    baseURL: 'http://127.0.0.1:8011',
    trace: 'off',
    screenshot: 'only-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      testMatch: /qa-functional\.spec\.ts/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'compat-chromium',
      testMatch: /qa-responsive\.spec\.ts/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'compat-msedge',
      testMatch: /qa-responsive\.spec\.ts/,
      use: { ...devices['Desktop Edge'], channel: 'msedge' },
    },
  ],
});
