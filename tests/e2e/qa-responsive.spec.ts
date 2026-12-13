import { test, expect } from '@playwright/test';

const EVIDENCE_DIR = 'docs/testing/evidence';

const VIEWPORTS = [
  { name: 'desktop', width: 1440, height: 900 },
  { name: 'tablet', width: 768, height: 1024 },
  { name: 'mobile', width: 390, height: 844 },
];

const PAGES = [
  { key: 'landing', path: '/' },
  { key: 'katalog', path: '/katalog' },
  { key: 'admin-login', path: '/admin/login' },
];

for (const vp of VIEWPORTS) {
  for (const pg of PAGES) {
    test(`Responsive & Compat [${vp.name} ${vp.width}x${vp.height}] - ${pg.key}`, async ({ page }, testInfo) => {
      const consoleErrors: string[] = [];
      const pageErrors: string[] = [];

      page.on('console', (msg) => {
        if (msg.type() === 'error') consoleErrors.push(msg.text());
      });
      page.on('pageerror', (err) => pageErrors.push(err.message));

      await page.setViewportSize({ width: vp.width, height: vp.height });
      const response = await page.goto(pg.path, { waitUntil: 'networkidle' });
      expect(response?.status()).toBeLessThan(400);

      // Cek horizontal overflow
      const metrics = await page.evaluate(() => ({
        scrollWidth: document.documentElement.scrollWidth,
        clientWidth: document.documentElement.clientWidth,
      }));

      await page.screenshot({
        path: `${EVIDENCE_DIR}/compat-${testInfo.project.name}-${pg.key}-${vp.name}.png`,
        fullPage: false,
      });

      expect(pageErrors, `Page errors pada ${pg.path}`).toEqual([]);
      expect(
        metrics.scrollWidth,
        `Horizontal overflow terdeteksi: scrollWidth=${metrics.scrollWidth} > clientWidth=${metrics.clientWidth}`
      ).toBeLessThanOrEqual(metrics.clientWidth + 2);
    });
  }
}
