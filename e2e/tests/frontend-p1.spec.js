import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// Frontend P1-batch (master audit): FE-02 betaalpagina eindstatussen
// + IBAN-fallback, FE-03 factuur-eindstatus-confirms + eerlijke
// deelbetaling-waarschuwing, FE-06 mobiele logout, must-change
// frontend en i18n settings.backupPassword. Alles gemockt waar het
// kan: geen seed-mutatie.

const EPC = [
  'BCD', '002', '1', 'SCT', '', 'Garage Demo BV', 'BE68539007547034',
  'EUR123.45', '', '123456789012',
].join('\n');
const IBAN_FORMATTED = 'BE68 5390 0754 7034';

function mockPayment(page, data) {
  return page.route('**/api/v1/public/payment*', route =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data }),
    }));
}
const PAY_BASE = {
  invoice_number: '2026-001', amount_due: 123.45, currency: 'EUR',
  structured_communication: '+++123/4567/89012+++', epc_payload: EPC,
  status: 'open', due_date: '2027-01-15', company_name: 'Garage Demo BV',
};

test('FE-02 betaalpagina: geannuleerd/concept niet betaalbaar, geen QR/IBAN/mededeling', async ({ page }) => {
  for (const [status, tekst] of [
    ['geannuleerd', 'geannuleerd en kan niet meer betaald worden'],
    ['concept', 'nog een concept en kan nog niet betaald worden'],
  ]) {
    // Zelfs als een oude link nog bedrag + EPC meekrijgt.
    await mockPayment(page, { ...PAY_BASE, status });
    await page.goto(`/app/payment.html?case=${status}#token=oud-token`);
    const content = page.locator('#pay-content');
    await expect(content).toContainText(tekst);
    await expect(content).toContainText('2026-001');
    await expect(page.locator('#pay-qr')).toHaveCount(0);
    await expect(page.locator('#pay-iban')).toHaveCount(0);
    await expect(page.locator('#pay-structured')).toHaveCount(0);
    await expect(content).not.toContainText(IBAN_FORMATTED);
    await expect(content).not.toContainText('123,45');
    await page.unroute('**/api/v1/public/payment*');
  }
});

test('FE-02 betaalpagina: IBAN + begunstigde als fallback uit EPC en uit API-veld', async ({ page }) => {
  await mockPayment(page, PAY_BASE);
  await page.goto('/app/payment.html#token=goed-token');
  await expect(page.locator('#pay-qr')).toBeVisible();
  await expect(page.locator('#pay-iban')).toContainText(IBAN_FORMATTED);
  await expect(page.locator('#pay-content')).toContainText('Begunstigde');
  await expect(page.locator('#pay-content')).toContainText('Garage Demo BV');
  await expect(page.locator('#pay-copy-iban')).toBeVisible();
  await page.unroute('**/api/v1/public/payment*');

  // Geen EPC, wel API-iban: fallback tonen, geen QR verzinnen.
  await mockPayment(page, {
    ...PAY_BASE, epc_payload: null,
    iban: 'BE68539007547034', beneficiary_name: 'Garage Demo BV',
  });
  await page.goto('/app/payment.html?case=api-iban#token=goed-token-2');
  await expect(page.locator('#pay-iban')).toContainText(IBAN_FORMATTED);
  await expect(page.locator('#pay-qr')).toHaveCount(0);
  await page.unroute('**/api/v1/public/payment*');

  // Ongeldige IBAN: nooit als fallback tonen.
  await mockPayment(page, {
    ...PAY_BASE, epc_payload: null, iban: 'BE00000000000000',
    beneficiary_name: 'Garage Demo BV',
  });
  await page.goto('/app/payment.html?case=bad-iban#token=goed-token-3');
  await expect(page.locator('#pay-content')).toContainText('2026-001');
  await expect(page.locator('#pay-iban')).toHaveCount(0);
});

const INVOICE = {
  id: 31, invoice_number: 'FACT-TEST-31', customer_name: 'Test Klant',
  payment_status: 'open', type: 'factuur', subtotal: '100.00',
  vat_amount: '21.00', total: '121.00',
  issue_date: '2099-01-01', due_date: '2099-01-31',
};

test('FE-03 factuur: eindstatus-confirm met bedrag/betaalmiddel, annuleren = geen request', async ({ page }) => {
  const puts = [];
  await page.route(/\/api\/v1\//, async route => {
    const req = route.request();
    const path = new URL(req.url()).pathname.replace('/api/v1/', '');
    if (path === 'invoices' && req.method() === 'GET') {
      return route.fulfill({ contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { items: [INVOICE], total: 1 } }) });
    }
    if (path === 'invoices/31' && req.method() === 'GET') {
      return route.fulfill({ contentType: 'application/json',
        body: JSON.stringify({ success: true, data: INVOICE }) });
    }
    if (path === 'invoices/31' && req.method() === 'PUT') {
      puts.push(req.postDataJSON());
      return route.fulfill({ contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { id: 31 } }) });
    }
    if (path.startsWith('invoices/') && path.endsWith('/legal')) {
      return route.fulfill({ status: 404, contentType: 'application/json',
        body: JSON.stringify({ success: false, error: { message: 'no' } }) });
    }
    if (path === 'invoice-lines') {
      return route.fulfill({ contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { items: [], total: 0 } }) });
    }
    return route.continue();
  });

  let dialogMode = 'dismiss';
  const dialogs = [];
  page.on('dialog', async d => {
    dialogs.push(d.message());
    if (dialogMode === 'accept') await d.accept(); else await d.dismiss();
  });

  await login(page);
  await nav(page, 'Facturatie', 'facturatie');
  await page.locator('#fact-tbody tr', { hasText: 'FACT-TEST-31' }).click();
  const fd = page.locator('#fd-content');
  await expect(fd.locator('#fd-pay-type')).toBeVisible();
  // Eerlijke deelbetaling-waarschuwing staat zichtbaar in de UI.
  await expect(fd.locator('#fd-partial-warning')).toContainText('geen deelbedrag geregistreerd');

  await fd.locator('#fd-pay-type').selectOption('cash');

  // Deels betaald: confirm waarschuwt dat er geen deelbedrag wordt
  // geregistreerd; annuleren stuurt niets.
  await fd.getByRole('button', { name: /Gedeeltelijk/ }).click();
  await expect.poll(() => dialogs.length).toBe(1);
  expect(dialogs[0]).toContain('121');
  expect(dialogs[0]).toContain('Cash');
  expect(dialogs[0]).toContain('geen deelbedrag geregistreerd');
  expect(puts).toEqual([]);

  // Geannuleerd: confirm met bedrag; annuleren stuurt niets.
  await fd.getByRole('button', { name: 'Geannuleerd', exact: true }).click();
  await expect.poll(() => dialogs.length).toBe(2);
  expect(dialogs[1]).toContain('FACT-TEST-31');
  expect(dialogs[1]).toContain('121');
  expect(dialogs[1]).toContain('eindstatus');
  expect(puts).toEqual([]);

  // Betaald: confirm met bedrag + betaalmiddel + datum; accepteren
  // stuurt exact de bestaande payload.
  dialogMode = 'accept';
  await fd.locator('#fd-paid-date').fill('2099-01-20');
  await fd.getByRole('button', { name: /Betaald/ }).first().click();
  await expect.poll(() => puts.length).toBe(1);
  expect(dialogs[2]).toContain('121');
  expect(dialogs[2]).toContain('Cash');
  expect(puts[0]).toEqual({
    payment_status: 'betaald', payment_type: 'cash', paid_date: '2099-01-20',
  });
});

test('FE-06 mobiel/tablet: logout bereikbaar in topbar, geen overflow', async ({ page }) => {
  await login(page);
  // Desktop: topbar-logout verborgen (sidebar-footer volstaat).
  await expect(page.locator('#topbar-logout')).toBeHidden();
  for (const width of [900, 390]) {
    await page.setViewportSize({ width, height: 844 });
    await expect(page.locator('#topbar-logout')).toBeVisible();
    const overflow = await page.evaluate(() =>
      document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, `breedte ${width}`).toBeLessThanOrEqual(0);
  }
  await page.locator('#topbar-logout').click();
  await expect(page.locator('#login-overlay')).toBeVisible();
  await expect(page.locator('#login-form-wrap')).toBeVisible();
});

test('must-change: password_change_required blokkeert tot wachtwoord gewijzigd is', async ({ page }) => {
  await page.goto('/app/');
  await page.evaluate(() => localStorage.clear());
  await page.reload();
  await expect(page.locator('#login-overlay')).toBeVisible();

  await page.route('**/api/v1/auth/login', route =>
    route.fulfill({ contentType: 'application/json',
      body: JSON.stringify({ success: true, data: {
        token: 'restricted-test-token', refresh_token: null,
        must_change_password: true, password_change_required: true,
        user: { user_id: 1, email: 'admin@garagepro.local', role: 'admin',
          must_change_password: true },
      } }) }));
  let changeReq = null;
  await page.route('**/api/v1/auth/change-password', async route => {
    changeReq = {
      auth: route.request().headers().authorization,
      body: route.request().postDataJSON(),
    };
    await route.fulfill({ contentType: 'application/json',
      body: JSON.stringify({ success: true, data: {
        message: 'Wachtwoord gewijzigd. Log opnieuw in.',
        must_change_password: false,
      } }) });
  });

  await page.locator('#login-user').fill('admin@garagepro.local');
  await page.locator('#login-pass').fill('Tijdelijk1');
  await page.locator('#login-btn').click();

  await expect(page.locator('#login-pwdchange-wrap')).toBeVisible();
  await expect(page.locator('#login-form-wrap')).toBeHidden();
  await expect(page.locator('#login-overlay')).toBeVisible();

  // Mismatch: geen request.
  await page.locator('#pwdchange-current').fill('Tijdelijk1');
  await page.locator('#pwdchange-new').fill('NieuwWachtwoord1');
  await page.locator('#pwdchange-confirm').fill('Anders1');
  await page.locator('#pwdchange-btn').click();
  await expect(page.locator('#login-err')).toContainText('komen niet overeen');
  expect(changeReq).toBeNull();

  await page.locator('#pwdchange-confirm').fill('NieuwWachtwoord1');
  await page.locator('#pwdchange-btn').click();
  await expect.poll(() => changeReq).not.toBeNull();
  expect(changeReq.auth).toBe('Bearer restricted-test-token');
  expect(changeReq.body).toEqual({
    current_password: 'Tijdelijk1', new_password: 'NieuwWachtwoord1',
  });
  // Daarna opnieuw inloggen: formulier terug, tokens weg, melding zichtbaar.
  await expect(page.locator('#login-form-wrap')).toBeVisible();
  await expect(page.locator('#login-pwdchange-wrap')).toBeHidden();
  await expect(page.locator('#login-ok')).toContainText('Wachtwoord gewijzigd');
  const stored = await page.evaluate(() => localStorage.getItem('auth_token'));
  expect(stored).toBeNull();
});

test('must-change: herladen met restricted sessie (auth/me) toont verplicht scherm', async ({ page }) => {
  await page.route('**/api/v1/auth/me', route =>
    route.fulfill({ contentType: 'application/json',
      body: JSON.stringify({ success: true, data: {
        id: 1, email: 'admin@garagepro.local', role: 'admin',
        must_change_password: true, password_change_required: true,
      } }) }));
  await page.goto('/app/');
  await expect(page.locator('#login-pwdchange-wrap')).toBeVisible();
  await expect(page.locator('#login-overlay')).toBeVisible();
});

test('must-change dev/demo: alleen must_change_password informeert, blokkeert niet', async ({ page }) => {
  await page.goto('/app/');
  const realToken = await page.evaluate(() => localStorage.getItem('auth_token'));
  expect(realToken).toBeTruthy();
  await page.evaluate(() => localStorage.clear());
  await page.reload();
  await page.route('**/api/v1/auth/login', route =>
    route.fulfill({ contentType: 'application/json',
      body: JSON.stringify({ success: true, data: {
        token: realToken, refresh_token: null,
        must_change_password: true, password_change_required: false,
        user: { user_id: 1, email: 'admin@garagepro.local', role: 'admin',
          must_change_password: true },
      } }) }));
  await page.locator('#login-user').fill('admin@garagepro.local');
  await page.locator('#login-pass').fill('demo1234');
  await page.locator('#login-btn').click();
  await expect(page.locator('#login-overlay')).toBeHidden();
  await expect(page.locator('#dashboard')).toBeVisible();
  await expect(page.locator('#gp-pwdchange-banner')).toBeVisible();
  await expect(page.locator('#gp-pwdchange-banner')).toContainText('niet verplicht');
  await expect(page.locator('#login-pwdchange-wrap')).toBeHidden();
});

test('i18n: settings.backupPassword in NL/FR/EN (geen dubbele NL-key)', async ({ page }) => {
  await page.goto('/app/payment.html');
  const values = await page.evaluate(async () => {
    const m = await import('/app/js/i18n.js');
    const out = {};
    for (const lang of ['nl', 'fr', 'en']) {
      m.setLang(lang);
      out[lang] = m.t('settings.backupPassword');
    }
    m.setLang('nl');
    return out;
  });
  expect(values.nl).toBe('Bevestig met je huidige wachtwoord');
  expect(values.fr).toBe('Confirmez avec votre mot de passe actuel');
  expect(values.en).toBe('Confirm with your current password');
});
