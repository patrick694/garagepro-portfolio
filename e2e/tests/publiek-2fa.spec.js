import { test, expect } from '@playwright/test';

// Publieke pagina's (boeken/betalen), login-2FA-tussenstap en i18n.
// Alle nieuwe endpoints worden gemockt met page.route: de tests zijn
// zo onafhankelijk van de backend-voortgang en maken géén echte
// data aan (geen boeking, geen 2FA op de seed-gebruiker).

const EPC = [
  'BCD', '002', '1', 'SCT', '', 'Garage Demo BV', 'BE68539007547034',
  'EUR123.45', '', '', '+++123/4567/89012+++', 'Factuur 2026-001',
].join('\n');

async function mockSlots(page) {
  await page.route('**/api/v1/public/booking/slots**', route =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          date: '2026-12-21',
          slots: [
            { start: '09:00', end: '10:00', available: true },
            { start: '10:00', end: '11:00', available: false },
            { start: '11:00', end: '12:00', available: true },
          ],
        },
      }),
    }));
}

test('boekingspagina: slots, honeypot verborgen, aanvraag pending', async ({ page }) => {
  await mockSlots(page);
  let posted = null;
  await page.route('**/api/v1/public/booking', async route => {
    posted = route.request().postDataJSON();
    await route.fulfill({
      status: 201,
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data: { booking_id: 42, status: 'pending' } }),
    });
  });

  await page.goto('/app/booking.html');
  await expect(page.locator('#book-title')).toContainText('Online afspraak boeken');
  await expect(page.locator('#book-slots label', { hasText: '09:00–10:00' })).toBeVisible();
  // Volzet slot is disabled, honeypot is onzichtbaar voor mensen.
  await expect(page.locator('#book-slots input[value="10:00"]')).toBeDisabled();
  await expect(page.locator('#book-website')).toBeHidden();

  await page.locator('#book-slots label', { hasText: '09:00–10:00' }).click();
  await page.locator('#book-name').fill('Test Klant');
  await page.locator('#book-email').fill('test@example.be');
  await page.locator('#book-phone').fill('+32470000000');
  await page.locator('#book-plate').fill('1-ABC-123');
  await page.waitForTimeout(1600); // minimale invultijd (anti-spam)
  await page.locator('#book-submit').click();

  await expect(page.locator('#book-success')).toContainText('Aanvraag ontvangen');
  await expect(page.locator('#book-success')).toContainText('in afwachting');
  expect(posted.start).toBe('09:00');
  expect(posted.website).toBe('');
  expect(posted.license_plate).toBe('1-ABC-123');
});

test('boekingspagina: slot net genomen (409) ververst slots', async ({ page }) => {
  await mockSlots(page);
  await page.route('**/api/v1/public/booking', route =>
    route.fulfill({
      status: 409,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { message: 'conflict' } }),
    }));
  await page.goto('/app/booking.html');
  await page.locator('#book-slots label', { hasText: '11:00–12:00' }).click();
  await page.locator('#book-name').fill('Test Klant');
  await page.locator('#book-email').fill('test@example.be');
  await page.locator('#book-phone').fill('+32470000000');
  await page.locator('#book-plate').fill('1-ABC-123');
  await page.waitForTimeout(1600);
  await page.locator('#book-submit').click();
  await expect(page.locator('#book-msg')).toContainText('net door iemand anders genomen');
});

test('betaalpagina: geldig token toont bedrag, OGM en QR', async ({ page }) => {
  await page.route('**/api/v1/public/payment/**', route =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          invoice_number: '2026-001',
          amount_due: 123.45,
          currency: 'EUR',
          structured_communication: '+++123/4567/89012+++',
          epc_payload: EPC,
          status: 'open',
          due_date: '2027-01-15',
          company_name: 'Garage Demo BV',
        },
      }),
    }));
  await page.goto('/app/payment.html?token=test-token');
  await expect(page.locator('#pay-content')).toContainText('2026-001');
  await expect(page.locator('#pay-content')).toContainText('123,45');
  await expect(page.locator('#pay-structured')).toContainText('+++123/4567/89012+++');
  // QR-canvas is echt getekend (donkere pixels aanwezig).
  await expect(page.locator('#pay-qr')).toBeVisible();
  const darkPixels = await page.evaluate(() => {
    const c = document.getElementById('pay-qr');
    const ctx = c.getContext('2d');
    const data = ctx.getImageData(0, 0, c.width, c.height).data;
    let dark = 0;
    for (let i = 0; i < data.length; i += 4) if (data[i] < 50) dark++;
    return dark;
  });
  expect(darkPixels).toBeGreaterThan(500);
});

test('betaalpagina: ongeldig en ontbrekend token geven nette fout', async ({ page }) => {
  await page.route('**/api/v1/public/payment/**', route =>
    route.fulfill({
      status: 404,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { message: 'not found' } }),
    }));
  await page.goto('/app/payment.html?token=ongeldig');
  await expect(page.locator('#pay-content')).toContainText('Betaallink ongeldig of verlopen');

  await page.goto('/app/payment.html');
  await expect(page.locator('#pay-content')).toContainText('ontbreekt een betaalcode');
});

test('login 2FA-tussenstap: code gevraagd, foute code, terug', async ({ page }) => {
  await page.route('**/api/v1/auth/login', route =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: { two_factor_required: true, challenge_token: 'test-challenge', expires_in: 300 },
      }),
    }));
  let verifyBody = null;
  await page.route('**/api/v1/auth/2fa/verify', async route => {
    verifyBody = route.request().postDataJSON();
    await route.fulfill({
      status: 401,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { message: 'invalid' } }),
    });
  });

  await page.goto('/app/');
  await page.evaluate(() => localStorage.clear());
  await page.reload();
  await expect(page.locator('#login-overlay')).toBeVisible();
  await page.locator('#login-user').fill('admin@garagepro.local');
  await page.locator('#login-pass').fill('demo1234');
  await page.locator('#login-btn').click();

  await expect(page.locator('#login-2fa-wrap')).toBeVisible();
  await expect(page.locator('#login-form-wrap')).toBeHidden();
  await expect(page.locator('#login-2fa-expires')).toContainText('verloopt over');

  await page.locator('#login-2fa-code').fill('000000');
  await page.locator('#login-2fa-btn').click();
  await expect(page.locator('#login-err')).toContainText('Ongeldige code');
  expect(verifyBody).toEqual({ challenge_token: 'test-challenge', code: '000000' });
  // Challenge staat niet in localStorage.
  const stored = await page.evaluate(() =>
    Object.values(localStorage).join(' ').includes('test-challenge'));
  expect(stored).toBe(false);

  await page.locator('#login-2fa-wrap button', { hasText: 'Terug' }).click();
  await expect(page.locator('#login-form-wrap')).toBeVisible();
  await expect(page.locator('#login-2fa-wrap')).toBeHidden();
});

test('i18n: taalkeuze FR/EN op boeking en login, NL blijft default', async ({ page }) => {
  await mockSlots(page);
  await page.goto('/app/booking.html');
  await page.evaluate(() => localStorage.removeItem('gp_lang'));
  await page.reload();
  await expect(page.locator('#book-title')).toContainText('Online afspraak boeken');

  await page.locator('#book-lang').selectOption('fr');
  await expect(page.locator('#book-title')).toContainText('Prendre rendez-vous en ligne');
  await expect(page.locator('#book-submit')).toContainText('Demander le rendez-vous');

  await page.locator('#book-lang').selectOption('en');
  await expect(page.locator('#book-title')).toContainText('Book an appointment online');

  // Keuze geldt ook op de loginpagina.
  await page.goto('/app/');
  await page.evaluate(() => {
    localStorage.removeItem('auth_token');
    localStorage.removeItem('refresh_token');
  });
  await page.reload();
  await expect(page.locator('#login-btn')).toContainText('Sign in');
  await page.locator('#login-lang').selectOption('nl');
  await expect(page.locator('#login-btn')).toContainText('Aanmelden');
});

test('publieke pagina\'s mobiel 390px: geen horizontale overflow', async ({ page }) => {
  await mockSlots(page);
  await page.route('**/api/v1/public/payment/**', route =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          invoice_number: '2026-001', amount_due: 123.45, currency: 'EUR',
          structured_communication: '+++123/4567/89012+++', epc_payload: EPC,
          status: 'open', due_date: '2027-01-15', company_name: 'Garage Demo BV',
        },
      }),
    }));
  await page.setViewportSize({ width: 390, height: 844 });
  for (const url of ['/app/booking.html', '/app/payment.html?token=test-token']) {
    await page.goto(url);
    await page.waitForTimeout(400);
    const overflow = await page.evaluate(() =>
      document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, url).toBeLessThanOrEqual(0);
  }
});
