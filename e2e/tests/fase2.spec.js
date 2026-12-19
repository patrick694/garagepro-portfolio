import { test, expect } from '@playwright/test';
import { login, nav, apiIds, trackCreated, cleanupCreated } from './helpers.js';

// Fase-2 dekkingen: centraal uurtarief + lokale datum, betaaltoken
// via fragment, demo-mode 403 in de UI, filter+refresh, portaal-
// login en de volledige browserflow klant -> factuur -> betaling.
// Gemockt waar dat geen seed vervuilt; de volledige flow ruimt op
// via helpers.cleanupCreated (CI heeft sowieso een verse DB).

const stamp = Date.now().toString().slice(-6);
test.afterAll(async () => { await cleanupCreated(stamp); });

test('uurtarief: label gekoppeld en factuurdatum is lokale vandaag', async ({ page }) => {
  await login(page);
  await nav(page, 'Instellingen', 'instellingen');
  const tarief = page.getByLabel(/Uurtarief arbeid/);
  await expect(tarief).toBeVisible({ timeout: 15_000 });
  const waarde = parseFloat(await tarief.inputValue());
  expect(Number.isFinite(waarde)).toBeTruthy();
  expect(waarde).toBeGreaterThanOrEqual(0);

  await nav(page, 'Facturatie', 'facturatie');
  await page.getByRole('button', { name: '+ Nieuwe Factuur' }).click();
  await expect(page.locator('#mo-new-fact')).toBeVisible();
  // Lokale datum (Europe/Brussels), niet UTC: rond middernacht mag
  // de factuurdatum niet een dag achterlopen.
  const lokaleVandaag = await page.evaluate(() => {
    const d = new Date();
    const p = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
  });
  await expect(page.locator('#nfact-datum')).toHaveValue(lokaleVandaag);
});

test('betaalpagina: token via fragment (#token= en kaal) werkt', async ({ page }) => {
  const gezien = [];
  await page.route('**/api/v1/public/payment*', route => {
    gezien.push({
      method: route.request().method(),
      pathname: new URL(route.request().url()).pathname,
      body: route.request().postData() || '',
    });
    return route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          invoice_number: '2026-777', amount_due: 60.5, currency: 'EUR',
          structured_communication: '+++123/4567/89012+++',
          epc_payload: '', status: 'open', due_date: '2027-01-15',
          company_name: 'Garage Demo BV',
        },
      }),
    });
  });
  // Fragmentvorm: token lekt niet naar serverlogs/Referer.
  await page.goto('/app/payment.html#token=frag-token-1');
  await expect(page.locator('#pay-content')).toContainText('2026-777');
  await expect(page.locator('#pay-content')).toContainText('60,50');
  expect(gezien.some(p => p.method === 'POST'
    && p.pathname === '/api/v1/public/payment'
    && p.body.includes('frag-token-1'))).toBeTruthy();

  await page.goto('about:blank');
  await page.goto('/app/payment.html#frag-token-2');
  await expect(page.locator('#pay-content')).toContainText('2026-777');
  expect(gezien.some(p => p.method === 'POST'
    && p.body.includes('frag-token-2'))).toBeTruthy();
});

test('demo-mode guard: banner zichtbaar en 403 bij settings-save', async ({ page }) => {
  // Echt contract: settings/auth-me geven demo_mode, de server
  // blokkeert gevoelige mutaties met 403 DEMO_MODE (normale
  // garageflow blijft speelbaar). Hier gemockt op de settings-save.
  await page.route('**/api/v1/health/ping', async route => {
    const res = await route.fetch();
    const json = await res.json().catch(() => ({}));
    json.data = { ...(json.data || {}), demo_mode: true };
    return route.fulfill({ response: res, json });
  });
  await page.route('**/api/v1/settings', async route => {
    const method = route.request().method();
    if (method === 'GET') {
      const res = await route.fetch();
      const json = await res.json().catch(() => ({}));
      json.data = { ...(json.data || {}), demo_mode: true };
      return route.fulfill({ response: res, json });
    }
    return route.fulfill({
      status: 403,
      contentType: 'application/json',
      body: JSON.stringify({
        success: false,
        error: { code: 'DEMO_MODE', message: 'Credential/IBAN-instellingen zijn uitgeschakeld in de demo' },
      }),
    });
  });
  await login(page);
  const banner = page.locator('#gp-demo-banner');
  await expect(banner).toBeVisible({ timeout: 15_000 });
  await expect(banner).toContainText(/demo/i);

  await nav(page, 'Instellingen', 'instellingen');
  await expect(page.locator('#isp-btn')).toBeVisible({ timeout: 15_000 });
  await page.locator('#isp-btn').click();
  await expect(page.locator('#isp-msg')).toBeVisible();
  await expect(page.locator('#isp-msg')).toContainText(/demo/i);
  await expect(page.locator('#isp-msg')).not.toContainText('opgeslagen');
});

test('klantenfilter: filteren, wissen en refresh behoudt lijst', async ({ page }) => {
  await login(page);
  await nav(page, 'Klanten', 'klanten');
  const rijen = page.locator('#klanten-list .kl-item');
  await expect(rijen.first()).toBeVisible({ timeout: 15_000 });
  const aantalVoor = await rijen.count();
  expect(aantalVoor).toBeGreaterThan(0);

  const zoek = page.getByPlaceholder(/Zoek naam/);
  await zoek.fill(`zzz-bestaat-niet-${stamp}`);
  await expect(page.locator('#klanten-list')).not.toContainText(/@/, { timeout: 10_000 })
    .catch(() => {});
  await expect.poll(async () => rijen.count()).toBeLessThan(aantalVoor);

  await zoek.fill('');
  await expect.poll(async () => rijen.count()).toBeGreaterThanOrEqual(aantalVoor);

  await page.reload();
  await expect(page.locator('#dashboard')).toBeVisible();
  await nav(page, 'Klanten', 'klanten');
  await expect(page.locator('#klanten-list .kl-item').first()).toBeVisible({ timeout: 15_000 });
});

test('portaal: login met labels en dashboard zichtbaar', async ({ page }) => {
  await page.route('**/api/v1/portal/**', route => {
    const path = new URL(route.request().url()).pathname;
    const json = data => route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data }),
    });
    if (path.endsWith('/auth/login')) {
      return json({ token: 'portaal-test-token', customer: { name: 'Test Klant' } });
    }
    if (path.endsWith('/dashboard')) {
      return json({
        invoices: { total_invoices: 1, open_amount: 121 },
        quotes: { total_quotes: 0, awaiting_signature: 0 },
        vehicles: [{ license_plate: '1-TST-042', make: 'Testmerk', model: 'Model' }],
      });
    }
    return json({});
  });
  // Verse context zonder bestaande portaal-sessie.
  await page.addInitScript(() => {
    localStorage.removeItem('portal_token');
    localStorage.removeItem('portal_customer');
  });
  await page.goto('/app/portaal/');
  await page.getByLabel('E-mailadres').fill('klant@example.be');
  await page.getByLabel('Wachtwoord').fill('geheim1234');
  await page.getByRole('button', { name: 'Inloggen' }).click();
  await expect(page.locator('#app')).toContainText(/Dashboard|Mijn voertuig|1-TST-042/);
});

test('volledige flow: klant -> factuur -> betaling in browser', async ({ page }) => {
  const naam = `E2E Flow ${stamp} BV`;
  await login(page);

  // 1. Klant
  await nav(page, 'Klanten', 'klanten');
  await page.getByRole('button', { name: '+ Nieuwe Klant' }).click();
  await page.locator('#nkl-type').selectOption('zakelijk');
  await page.locator('#nkl-naam').fill(naam);
  await page.locator('#nkl-bedrijf').fill(naam);
  await page.locator('#nkl-email').fill(`flow${stamp}@example.be`);
  const klantenVoor = await apiIds(page, 'customers');
  await page.getByRole('button', { name: 'Klant aanmaken' }).click();
  // GP-081: succes + vervolgacties; sluiten via het vervolgpaneel.
  await expect(page.locator('#nkl-next')).toContainText('opgeslagen');
  await page.locator('#nkl-next').getByRole('button', { name: 'Sluiten' }).click();
  await expect(page.locator('#mo-new-klant')).toBeHidden();
  (await apiIds(page, 'customers')).filter(id => !klantenVoor.includes(id))
    .forEach(id => trackCreated('customers', id));

  // 2. Factuur voor precies deze klant
  await nav(page, 'Facturatie', 'facturatie');
  await page.getByRole('button', { name: '+ Nieuwe Factuur' }).click();
  await expect(page.locator('#mo-new-fact')).toBeVisible();
  const klantSelect = page.locator('#nfact-klant');
  await expect(klantSelect.locator('option', { hasText: naam })).toHaveCount(1, { timeout: 15_000 });
  const waarde = await klantSelect.locator('option', { hasText: naam }).getAttribute('value');
  await klantSelect.selectOption(waarde);
  await page.locator('#nfact-excl').fill('50');
  await page.locator('#nfact-btw').fill('21');
  const facturenVoor = await apiIds(page, 'invoices');
  await page.getByRole('button', { name: 'Factuur aanmaken' }).click();
  await expect(page.locator('#mo-new-fact')).toBeHidden();
  const nieuweFacturen = (await apiIds(page, 'invoices'))
    .filter(id => !facturenVoor.includes(id));
  nieuweFacturen.forEach(id => trackCreated('invoices', id));
  expect(nieuweFacturen.length).toBe(1);

  // 3. Betaling registreren via detail (concept -> open -> betaald
  //    of rechtstreeks betaald, afhankelijk van startstatus).
  const rij = page.locator('#fact-tbody tr', { hasText: naam }).first();
  await expect(rij).toBeVisible({ timeout: 15_000 });
  await rij.click();
  const fd = page.locator('#fd-content');
  await expect(fd).toBeVisible({ timeout: 15_000 });
  const openBtn = fd.getByRole('button', { name: 'Open', exact: true });
  if (await openBtn.count()) {
    await openBtn.first().click();
    await expect(fd.getByRole('button', { name: /Betaald/ }).first())
      .toBeVisible({ timeout: 15_000 });
  }
  page.on('dialog', d => d.accept());
  await fd.getByRole('button', { name: /Betaald/ }).first().click();
  await expect(fd).toContainText(/betaald/i, { timeout: 15_000 });
});
