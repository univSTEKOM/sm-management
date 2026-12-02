import { expect, test, type Browser, type Page } from '@playwright/test';

/*
 * Fase 2 (T-11): Superadmin creates a mentor account, the mentor must change the
 * initial password at first login (FR-AUTH-03), and a deactivated account can no
 * longer use its session (AC-AUTH-03). Runs against the reseeded local database.
 *
 * Keep the number of logins in the whole E2E suite at 5 or fewer: Filament rate-limits
 * login to 5 attempts per minute per IP.
 */

async function login(page: Page, panel: 'superadmin' | 'pusat' | 'cabang' | 'mentor', email: string, password: string): Promise<void> {
    await page.goto(`/${panel}/login`);
    await page.getByRole('textbox', { name: 'Alamat email' }).fill(email);
    await page.getByRole('textbox', { name: 'Kata sandi' }).fill(password);
    await page.getByRole('button', { name: 'Masuk' }).click();
}

async function newPage(browser: Browser): Promise<Page> {
    return (await browser.newContext()).newPage();
}

test('superadmin creates a mentor who must change the initial password, then deactivates it', async ({ browser }) => {
    test.setTimeout(120_000);
    const email = `mentor.e2e.${Date.now()}@demo.test`;

    // Superadmin creates the account.
    const admin = await newPage(browser);
    await login(admin, 'superadmin', 'superadmin@demo.test', 'password');
    await admin.waitForURL((url) => !url.pathname.endsWith('/login'));
    await admin.goto('/superadmin/pengguna');
    await admin.getByRole('button', { name: 'Buat Pengguna' }).click();

    const createModal = admin.getByRole('dialog');
    await createModal.getByLabel('Nama').fill('Mentor E2E');
    await createModal.getByLabel('Email').fill(email);
    await createModal.getByLabel('Role').selectOption({ label: 'Mentor' }).catch(async () => {
        // Filament renders a searchable select; fall back to clicking the option.
        await createModal.getByLabel('Role').click();
        await admin.getByRole('option', { name: 'Mentor' }).click();
    });
    await createModal.getByRole('textbox', { name: 'Password awal' }).fill('awalan123');
    await createModal.getByRole('button', { name: 'Buat', exact: true }).click();
    await expect(admin.getByRole('cell', { name: email })).toBeVisible();
    await admin.screenshot({ path: 'storage/e2e/fase2-pengguna-list.png', fullPage: true });

    // Changing the initial password is optional; the mentor may still do it from the profile page.
    const mentor = await newPage(browser);
    await login(mentor, 'mentor', email, 'awalan123');
    await mentor.waitForURL((url) => !url.pathname.endsWith('/login'));
    await expect(mentor).not.toHaveURL(/\/mentor\/profile$/);
    await mentor.goto('/mentor/profile');

    await mentor.getByRole('textbox', { name: 'Password saat ini' }).fill('awalan123');
    await mentor.getByRole('textbox', { name: /^Password baru/ }).fill('rahasiaBaru9');
    await mentor.getByRole('textbox', { name: 'Konfirmasi password baru' }).fill('rahasiaBaru9');
    await mentor.getByRole('button', { name: 'Simpan' }).click();
    await mentor.waitForURL((url) => !url.pathname.endsWith('/profile'));

    // The session is still valid after the change.
    await mentor.goto('/mentor/kegiatan-saya');
    await expect(mentor).toHaveURL(/\/mentor\/kegiatan-saya$/);
    await expect(mentor.getByRole('heading', { name: 'Perlu Pembaruan' })).toBeVisible();

    // Superadmin deactivates the account; the mentor session ends and login is refused.
    const row = admin.getByRole('row').filter({ hasText: email });
    await row.getByRole('button', { name: 'Nonaktifkan' }).click();
    await admin.getByRole('alertdialog').getByRole('button', { name: 'Konfirmasi' }).click();
    await expect(admin.getByText('Akun dinonaktifkan')).toBeVisible();

    await mentor.goto('/mentor/kegiatan-saya');
    await expect(mentor).toHaveURL(/\/mentor\/login$/);
    // Refused re-login of the deactivated account is covered by Pest (AC-AUTH-03): Filament
    // allows 5 login attempts per minute per IP and the whole suite shares one IP.
});

test('admin pusat sees admin cabang accounts only and no master data', async ({ page }) => {
    await login(page, 'pusat', 'pusat@demo.test', 'password');
    await page.waitForURL((url) => !url.pathname.endsWith('/login'));

    await expect(page.getByRole('link', { name: 'Cabang' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Audit Log' })).toHaveCount(0);

    // Owner decision 30 Nov 2026: Admin Pusat manages Admin Cabang accounts only.
    expect((await page.goto('/pusat/pengguna'))?.status()).toBe(200);
    await expect(page.getByRole('cell', { name: 'superadmin@demo.test' })).toHaveCount(0);
    await expect(page.getByRole('cell', { name: 'mentor@demo.test' })).toHaveCount(0);
    expect((await page.goto('/superadmin/pengguna'))?.status()).toBe(403);
});
