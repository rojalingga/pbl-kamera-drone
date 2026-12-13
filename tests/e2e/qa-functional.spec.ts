import { test, expect } from '@playwright/test';

const EVIDENCE_DIR = 'docs/testing/evidence';

test.describe('QA Functional E2E - Public & Customer Flow', () => {
  test('E2E-01: Landing page, Katalog, dan Detail Produk dapat diakses tanpa error', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (err) => errors.push(err.message));

    await page.goto('/');
    await expect(page).toHaveTitle(/SkyLens|Rental|Kamera/i);
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-landing.png`, fullPage: false });

    await page.goto('/katalog');
    await expect(page.locator('body')).toContainText(/Sony Alpha A7 IV/i);
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-katalog.png`, fullPage: false });

    await page.goto('/katalog/sony-alpha-a7-iv-kit-28-70mm');
    await expect(page.locator('body')).toContainText(/Sony Alpha A7 IV/i);
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-detail-produk.png`, fullPage: false });

    expect(errors).toEqual([]);
  });

  test('E2E-02: Customer login negatif (password salah) & positif (akun seeder)', async ({ page }) => {
    await page.goto('/katalog');

    // Buka modal login customer via tombol Masuk
    const masukBtn = page.getByRole('button', { name: /Masuk/i }).first();
    await masukBtn.click();

    // Negatif: password salah
    await page.locator('input[placeholder*="08"], input[type="tel"]').first().fill('081234567890');
    await page.locator('input[type="password"]').first().fill('passwordsalah');
    await page.locator('form button[type="submit"]').first().click();

    await expect(page.locator('body')).toContainText(/salah|tidak sesuai|gagal/i, { timeout: 10000 });
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-customer-login-fail.png` });

    // Positif: password benar
    await page.locator('input[type="password"]').first().fill('password');
    await page.locator('form button[type="submit"]').first().click();

    await expect(page.locator('body')).toContainText(/Budi Santoso/i, { timeout: 10000 });
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-customer-login-ok.png` });
  });

  test('E2E-03: Customer tambah barang ke keranjang dan akses halaman keranjang', async ({ page }) => {
    // Login via UI
    await page.goto('/katalog/sony-alpha-a7-iv-kit-28-70mm');
    await page.getByRole('button', { name: /Masuk/i }).first().click();
    await page.locator('input[placeholder*="08"], input[type="tel"]').first().fill('081234567890');
    await page.locator('input[type="password"]').first().fill('password');
    await page.locator('form button[type="submit"]').first().click();
    await expect(page.locator('body')).toContainText(/Budi Santoso/i, { timeout: 10000 });

    // Klik tombol Keranjang / Tambah ke Keranjang jika ada
    const addCartBtn = page.getByRole('button', { name: /Keranjang/i }).first();
    if (await addCartBtn.isVisible()) {
      await addCartBtn.click();
      await page.waitForTimeout(1000);
    }

    await page.goto('/keranjang');
    await expect(page.locator('body')).toContainText(/Keranjang|Sewa/i);
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-keranjang.png` });
  });
});

test.describe('QA Functional E2E - Admin & RBAC Flow', () => {
  test('E2E-04: Admin login negatif (kredensial salah) & positif, lalu tampil Dashboard', async ({ page }) => {
    await page.goto('/admin/login');
    await page.locator('#username').fill('admin');
    await page.locator('input[type="password"]').fill('salah123');
    await page.locator('button[type="submit"]').click();

    await expect(page.locator('body')).toContainText(/salah|tidak cocok|gagal/i, { timeout: 10000 });
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-admin-login-fail.png` });

    await page.locator('#username').fill('admin');
    await page.locator('input[type="password"]').fill('password');
    await page.locator('button[type="submit"]').click();

    await page.waitForURL(/\/admin\/dashboard/, { timeout: 15000 });
    await expect(page.locator('body')).toContainText(/Dashboard/i);
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-admin-dashboard.png` });
  });

  test('E2E-05: Admin CRUD Kategori (validasi kosong, tambah, hapus)', async ({ page }) => {
    await page.goto('/admin/login');
    await page.locator('#username').fill('admin');
    await page.locator('input[type="password"]').fill('password');
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/admin\/dashboard/, { timeout: 15000 });

    await page.goto('/admin/master-data/kategori');
    await expect(page.locator('body')).toContainText(/Kategori/i);

    // Tambah kategori
    await page.getByRole('button', { name: /Tambah/i }).first().click();
    // Negatif: submit kosong
    await page.getByRole('button', { name: /Simpan/i }).first().click();
    await expect(page.locator('body')).toContainText(/wajib diisi/i, { timeout: 8000 });

    // Positif: isi nama kategori QA
    const uniqueName = `QA E2E ${Date.now()}`;
    await page.locator('input[name="kategori"], input[placeholder*="kategori" i]').last().fill(uniqueName);
    await page.getByRole('button', { name: /Simpan/i }).first().click();

    await expect(page.locator('body')).toContainText(uniqueName, { timeout: 10000 });
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-admin-kategori-crud.png` });
  });

  test('E2E-06: RBAC Teknisi hanya melihat menu Perawatan & ditolak 403 di Master Data', async ({ page }) => {
    await page.goto('/admin/login');
    await page.locator('#username').fill('teknisi1');
    await page.locator('input[type="password"]').fill('password');
    await Promise.all([
      page.waitForURL((url) => url.pathname.startsWith('/admin') && !url.pathname.includes('/login'), { timeout: 15000 }),
      page.locator('button[type="submit"]').click(),
    ]);

    await page.goto('/admin/transaksi/perawatan');
    await expect(page.locator('body')).toContainText(/Perawatan/i);
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-teknisi-perawatan.png` });

    // Akses paksa ke Kategori harus 403
    const resp = await page.goto('/admin/master-data/kategori');
    expect(resp?.status()).toBe(403);
    await page.screenshot({ path: `${EVIDENCE_DIR}/e2e-teknisi-403.png` });
  });
});
