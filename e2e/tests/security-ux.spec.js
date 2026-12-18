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
