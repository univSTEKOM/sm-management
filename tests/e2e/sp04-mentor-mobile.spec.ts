import { expect, test, type Page } from '@playwright/test';

/*
 * SP-04: the mentor work page is comfortable on a 360px phone.
 * Criteria: no horizontal scroll, touch targets >= 44px, status update in
 * at most 3 taps (plus typing the mandatory note), no foreign data shown.
 */

async function loginAsMentor(page: Page): Promise<void> {
    await page.goto('/mentor/login');
    await page.getByRole('textbox', { name: 'Alamat email' }).fill('mentor@demo.test');
    await page.getByRole('textbox', { name: 'Kata sandi' }).fill('password');
    await page.getByRole('button', { name: 'Masuk' }).click();
    await page.waitForURL((url) => !url.pathname.endsWith('/login'));
}

async function hasNoHorizontalScroll(page: Page): Promise<boolean> {
    return page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
}

test('Kegiatan Saya is usable on a 360px phone', async ({ page }) => {
    await loginAsMentor(page);
    await page.goto('/mentor/kegiatan-saya');

    // Redesign 2 Dec 2026: Perlu Tindakan, an agenda with one entry per programme, then a compact history.
    await expect(page.getByRole('heading', { name: 'Perlu Tindakan' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Agenda Hari Ini & Mendatang' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Riwayat Kegiatan' })).toBeVisible();
    expect(await hasNoHorizontalScroll(page)).toBe(true);

    // Another mentor's Sekolah Mantap session and meeting link never appear.
    await expect(page.getByTestId('agenda-program').filter({ hasText: 'SMKN 2 Surakarta' })).toHaveCount(0);
    expect(await page.content()).not.toContain('rahasia-solo');
    // Mentors report progress only; Admin Pusat changes schedules.
    await expect(page.getByRole('button', { name: 'Jadwal Ulang' })).toHaveCount(0);

    // A required action, or else a session inside an expanded programme entry.
    let row = page.getByTestId('tindakan-sesi').first();
    if ((await page.getByTestId('tindakan-sesi').count()) === 0) {
        const entry = page.getByTestId('agenda-program').first();
        await entry.getByRole('button', { name: /Lihat Seluruh Sesi/ }).click();
        row = entry.getByTestId('daftar-sesi').locator('li').filter({ has: page.getByRole('button', { name: 'Perbarui Status' }) }).first();
    }
    const statusButton = row.getByRole('button', { name: 'Perbarui Status' });
    await expect(statusButton).toBeVisible();
    const box = await statusButton.boundingBox();
    expect(box?.height ?? 0).toBeGreaterThanOrEqual(44);
    expect(await hasNoHorizontalScroll(page)).toBe(true);

    await page.screenshot({ path: 'storage/e2e/sp04-kegiatan-saya-360.png', fullPage: true });

    // Tap 1: open the modal.
    await statusButton.click();
    const modal = page.getByRole('dialog');
    await expect(modal.getByText('Perbarui Status Kegiatan')).toBeVisible();
    expect(await hasNoHorizontalScroll(page)).toBe(true);

    // Tap 2: choose the status.
    await modal.getByText('Sedang Berlangsung', { exact: true }).click();
    await modal.getByLabel('Catatan').fill('Pelatihan sedang berlangsung di kampus pusat.');
    await page.screenshot({ path: 'storage/e2e/sp04-modal-status-360.png' });

    // Tap 3: save.
    await modal.getByRole('button', { name: 'Simpan' }).click();

    await expect(page.getByText('Status kegiatan diperbarui')).toBeVisible();

    // Initial training of every school has its own read-only page (1 Dec 2026).
    await page.goto('/mentor/pelatihan-awal');

    await expect(page.getByRole('heading', { name: 'Pelatihan Awal', level: 1 })).toBeVisible();
    await expect(page.getByText('Status diatur Admin Pusat')).toBeVisible();
    // The demo initial training (2 days ago, not started) waits for Admin Pusat; the demo mentor executes it.
    const row = page.getByTestId('baris-pelatihan-awal').filter({ hasText: 'SMAN 1 Semarang' });
    await expect(row).toBeVisible();
    await expect(row.getByText('Anda pelaksana')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Perbarui Status' })).toHaveCount(0);
    expect(await hasNoHorizontalScroll(page)).toBe(true);
    await page.screenshot({ path: 'storage/e2e/sp04-pelatihan-awal-360.png', fullPage: true });
});
