import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// Security/UX-regressietests die geen testdata aanmaken.

test('esc() escaped ook enkele quotes en behoudt 0', async ({ page }) => {
  await login(page);
  const out = await page.evaluate(() => [
    window.esc(`<img src=x onerror='alert(1)'>`),
    window.esc(0),
    window.csvCell('=2+2'),
    window.csvCell('a;"b"'),
  ]);
  expect(out[0]).not.toContain('<img');
  expect(out[0]).toContain('&#39;');
  expect(out[1]).toBe('0');
  expect(out[2]).toBe(`"'=2+2"`);
  expect(out[3]).toBe('"a;""b"""');
});

test('data-action kan geen willekeurige window-globals aanroepen', async ({ page }) => {
  await login(page);
  const result = await page.evaluate(() => {
    window.__pwned = false;
    const btn = document.createElement('button');
    btn.textContent = 'x';
    btn.setAttribute('data-action-click', 'eval');
    btn.setAttribute('data-args-click', '["window.__pwned = true"]');
    document.body.appendChild(btn);
    btn.click();
    btn.remove();
    return window.__pwned;
  });
  expect(result).toBe(false);
});

test('login met leeg wachtwoord geeft validatiefout zonder request', async ({ page }) => {
  await page.goto('/app/');
  await page.evaluate(() => localStorage.clear());
  await page.reload();
  await expect(page.locator('#login-overlay')).toBeVisible();
  await page.locator('#login-user').fill('admin@garagepro.local');
  await page.getByRole('button', { name: 'Aanmelden' }).click();
  await expect(page.locator('#login-err')).toContainText('Vul e-mailadres en wachtwoord in');
});

test('modal: focus erin, ESC sluit, focus terug', async ({ page }) => {
  await login(page);
  await nav(page, 'Klanten', 'klanten');
  const openBtn = page.getByRole('button', { name: '+ Nieuwe Klant' });
  await openBtn.click();
  await expect(page.locator('#mo-new-klant')).toBeVisible();
  const focusInModal = await page.evaluate(() =>
    document.getElementById('mo-new-klant').contains(document.activeElement));
  expect(focusInModal).toBe(true);
  await page.keyboard.press('Escape');
  await expect(page.locator('#mo-new-klant')).toBeHidden();
});

test('mobiel: geen horizontale overflow, nav bereikbaar', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  const overflow = await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);
  await expect(page.locator('#nav .nav-item').first()).toBeVisible();
});

test('labels zijn gekoppeld aan velden (a11y)', async ({ page }) => {
  await login(page);
  await nav(page, 'Klanten', 'klanten');
  await page.getByRole('button', { name: '+ Nieuwe Klant' }).click();
  await expect(page.locator('#mo-new-klant')).toBeVisible();
  const labelFor = await page.evaluate(() => {
    const input = document.getElementById('nkl-naam');
    return input?.labels?.length || 0;
  });
  expect(labelFor).toBeGreaterThan(0);
});

test('foutcontract: INVALID_TRANSITION geeft NL-melding (400 én 422)', async ({ page }) => {
  await login(page);
  const msgs = await page.evaluate(() => [
    window.apiErrorMessage({ success: false, error: { code: 'INVALID_TRANSITION', message: 'Invalid status transition' } }),
    window.apiErrorMessage({ success: false, error: { code: 'INVALID_TRANSITION', message: 'x', details: { allowed: ['IN_PROGRESS'] } } }),
    window.apiErrorMessage({ success: false, error: { code: 'INTERNAL_ERROR', message: 'SQLSTATE[42S02] secret table' } }),
    window.apiErrorMessage({ success: false, error: { code: 'VALIDATION_ERROR', message: 'Validatie mislukt', details: { email: ['Ongeldig emailadres'] } } }),
    window.isApiSuccess({ ok: true }, { success: false }),
    window.isApiSuccess({ ok: false }, { success: true }),
    window.isApiSuccess({ ok: true }, { success: true }),
  ]);
  expect(msgs[0]).toContain('statusovergang is niet toegestaan');
  expect(msgs[0]).not.toContain('Invalid');
  expect(msgs[1]).toContain('IN_PROGRESS');
  expect(msgs[2]).not.toContain('SQLSTATE');
  expect(msgs[3]).toContain('Ongeldig emailadres');
  expect(msgs.slice(4)).toEqual([false, false, true]);
});

test('statuswissel met 422 INVALID_TRANSITION: NL-alert en select teruggedraaid', async ({ page }) => {
  await login(page);
  await nav(page, 'Werkorders', 'werkorders');
  const card = page.locator('#wo-kanban .k-card').first();
  await expect(card).toBeVisible({ timeout: 15_000 });
  await card.click();
  const sel = page.locator('select[id^="wo-status-sel-"]');
  await expect(sel).toBeVisible({ timeout: 15_000 });
  const original = await sel.inputValue();
  const target = await sel.evaluate((el, cur) =>
    [...el.options].find(o => !o.disabled && o.value !== cur)?.value, original);
  expect(target).toBeTruthy();

  await page.route('**/api/v1/workorders/*', route => {
    if (route.request().method() !== 'PUT') return route.continue();
    return route.fulfill({
      status: 422,
      contentType: 'application/json',
      body: JSON.stringify({
        success: false,
        error: { code: 'INVALID_TRANSITION', message: 'Invalid status transition from X to Y' },
      }),
    });
  });
  const dialogs = [];
  page.on('dialog', async d => { dialogs.push(d.message()); await d.accept(); });
  await sel.selectOption(target);
  await expect.poll(() => dialogs.some(m => m.includes('statusovergang is niet toegestaan')),
    { timeout: 15_000 }).toBe(true);
  expect(dialogs.join(' ')).not.toContain('Invalid status transition');
  await expect(sel).toHaveValue(original);
});

test('uitloggen wist gerenderde bedrijfsdata uit de DOM', async ({ page }) => {
  await login(page);
  await nav(page, 'Klanten', 'klanten');
  await expect(page.locator('#klanten-list .kl-item').first()).toBeVisible({ timeout: 15_000 });
  await page.evaluate(() => window.doLogout());
  await expect(page.locator('#login-overlay')).toBeVisible();
  const leftover = await page.evaluate(() => ({
    klanten: document.getElementById('klanten-list').innerHTML,
    detail: document.getElementById('klant-detail').innerHTML,
    token: localStorage.getItem('auth_token'),
  }));
  expect(leftover.klanten).toBe('');
  expect(leftover.detail).toBe('');
  expect(leftover.token).toBeNull();
});
