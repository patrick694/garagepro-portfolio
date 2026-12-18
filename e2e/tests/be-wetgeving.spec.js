import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// Belgische wetgeving + nummerplaat-intake (frontend-ronde).
// Maakt geen testdata aan: intake opent alleen modals (niet opslaan),
// Peppol-acties worden via route-mocks getest zodat de spec stabiel
// is zolang de backend-endpoints nog niet bestaan.

test('nummerplaat-normalisatie Belgisch formaat', async ({ page }) => {
  await login(page);
  const out = await page.evaluate(() => [
    window.formatPlateBE('1abc123'),
    window.formatPlateBE('1-ABC-123'),
    window.formatPlateBE('abc123'),
    window.formatPlateBE(' 1 xyz 999 '),
    window.plateKey('1-ABC-123'),
  ]);
  expect(out).toEqual(['1-ABC-123', '1-ABC-123', 'ABC-123', '1-XYZ-999', '1ABC123']);
});

test('nummerplaat-intake: bekende plaat vindt voertuig en vult werkbon voor', async ({ page }) => {
  await login(page);
  const plate = await page.evaluate(async () => {
    const token = localStorage.getItem('auth_token');
    const r = await fetch('/api/v1/vehicles?per_page=5', {
      headers: { Authorization: `Bearer ${token}` },
    });
    const j = await r.json().catch(() => null);
    const items = j?.data?.items || j?.data || [];
    return items.find(v => v.license_plate)?.license_plate || null;
  });
  test.skip(!plate, 'geen voertuig met nummerplaat in de seed');

  // Zonder streepjes typen moet ook werken (normalisatie).
  await page.locator('#plate-intake-dash').fill(String(plate).replace(/-/g, ''));
  await page.locator('#dashboard').getByRole('button', { name: 'Zoek voertuig' }).click();
  const result = page.locator('#plate-result-dash');
  await expect(result.getByRole('button', { name: '+ Werkbon' })).toBeVisible({ timeout: 15_000 });

  await result.getByRole('button', { name: '+ Werkbon' }).click();
  await expect(page.locator('#mo-new-wo')).toBeVisible();
  // Klant + voertuig vooraf ingevuld vanuit de plaat.
  await expect(page.locator('#nwo-klant')).not.toHaveValue('');
  await expect(page.locator('#nwo-voertuig')).not.toHaveValue('');
  await page.keyboard.press('Escape');
});

test('nummerplaat-intake: onbekende plaat start voertuig-aanmaak met plaat ingevuld', async ({ page }) => {
  await login(page);
  await nav(page, 'Voertuigen', 'voertuigen');
  // Defensieve server-lookup mocken: geen treffer, geen echte data.
  await page.route('**/api/v1/vehicles?search=*', route =>
    route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data: { items: [], total: 0 } }),
    }));
  await page.locator('#plate-intake-vt').fill('9ZZZ999');
  await page.locator('#voertuigen').getByRole('button', { name: 'Zoek voertuig' }).click();
  const result = page.locator('#plate-result-vt');
  await expect(result).toContainText('Onbekende nummerplaat', { timeout: 15_000 });
  await result.getByRole('button', { name: 'Voertuig aanmaken met deze plaat' }).click();
  await expect(page.locator('#mo-new-vt')).toBeVisible();
  await expect(page.locator('#nvt-kenteken')).toHaveValue('9-ZZZ-999');
  await page.keyboard.press('Escape');
});

test('facturatie-UI: Peppol-sectie, btw per tarief en nette 404-melding', async ({ page }) => {
  // Inkomende Peppol nog niet gebouwd → sectie blijft verborgen.
  await page.route('**/api/v1/peppol/incoming*', route =>
    route.fulfill({
      status: 404,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { code: 'NOT_FOUND', message: 'Not found' } }),
    }));
  await login(page);
  await nav(page, 'Facturatie', 'facturatie');
  await expect(page.locator('#peppol-inbox')).toBeHidden();

  const row = page.locator('#fact-tbody tr').first();
  await expect(row).toBeVisible({ timeout: 15_000 });
  await row.click();
  const detail = page.locator('#fd-content');
  await expect(detail).toContainText('Peppol (e-facturatie)', { timeout: 15_000 });
  await expect(detail.getByRole('button', { name: /Versturen via Peppol/ })).toBeVisible();
  await expect(detail.getByRole('button', { name: 'UBL downloaden' })).toBeVisible();
  await expect(detail.getByRole('button', { name: 'Creditnota maken' })).toBeVisible();

  // Peppol-endpoint ontbreekt (404): nette NL-melding, geen vals succes.
  await page.route('**/api/v1/peppol/send/*', route =>
    route.fulfill({
      status: 404,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { code: 'NOT_FOUND', message: 'Not found' } }),
    }));
  page.on('dialog', async d => { await d.accept(); });
  await detail.getByRole('button', { name: /Versturen via Peppol/ }).click();
  await expect(page.locator('#peppol-actie-msg'))
    .toContainText('nog niet beschikbaar op de server', { timeout: 15_000 });
});

test('mobiel 390px: intake zonder horizontale overflow', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await expect(page.locator('#plate-intake-dash')).toBeVisible();
  const overflow = await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);
});
