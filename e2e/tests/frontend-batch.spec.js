import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// Frontend-batch: online boekingen (staff), Peppol-lookup 403,
// boeking-validatie/disabled, i18n klanten/voertuigen, dynamische
// labels. Alles gemockt met page.route: geen seed-mutatie.

test('online boekingen: pending zichtbaar in Planning, XSS ge-escaped, bevestigen werkt', async ({ page }) => {
  let status = 'pending';
  let putBody = null;
  await page.route(/\/api\/v1\/bookings/, async route => {
    const req = route.request();
    if (req.method() === 'PUT') {
      putBody = req.postDataJSON();
      status = putBody.status;
      await route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { booking_id: 7, status } }),
      });
      return;
    }
    await route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          items: [{
            booking_id: 7, date: '2099-01-05', start: '09:00', end: '10:00',
            name: '<img src=x onerror="window.__pwned=1">',
            email: 'aanvrager@example.be', phone: '+32470000000',
            license_plate: '1-ABC-123', service: 'onderhoud',
            notes: '<script>window.__pwned=1</script>', status,
          }],
          total: 1,
        },
      }),
    });
  });
  await login(page);
  await nav(page, 'Planning', 'planning');
  const box = page.locator('#online-bookings');
  await expect(box).toContainText('Online boekingen');
  await expect(box).toContainText('1 in afwachting');
  await expect(box).toContainText('aanvrager@example.be');
  // Publieke velden mogen nooit als HTML landen.
  expect(await page.evaluate(() => window.__pwned)).toBeUndefined();
  await expect(box.locator('img')).toHaveCount(0);
  await expect(box.locator('script')).toHaveCount(0);

  await box.getByRole('button', { name: 'Bevestigen' }).click();
  await expect.poll(() => putBody).toEqual({ status: 'confirmed' });
  await expect(box).toContainText('Bevestigd');
});

test('online boekingen: 403 verbergt de sectie zonder foutmelding', async ({ page }) => {
  await page.route(/\/api\/v1\/bookings/, route =>
    route.fulfill({
      status: 403,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { code: 'FORBIDDEN', message: 'forbidden' } }),
    }));
  await login(page);
  await nav(page, 'Planning', 'planning');
  await page.waitForTimeout(600);
  await expect(page.locator('#online-bookings')).toBeHidden();
  await expect(page.locator('#planning')).not.toContainText('Boekingen laden mislukt');
});

test('peppol-lookup 403: nette melding, knop uit, geen herhaal-requests', async ({ page }) => {
  let calls = 0;
  await page.route('**/api/v1/invoices/*/peppol-lookup', route => {
    calls++;
    return route.fulfill({
      status: 403,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { code: 'FORBIDDEN', message: 'forbidden' } }),
    });
  });
  await login(page);
  const result = await page.evaluate(async () => {
    const wrap = document.createElement('div');
    wrap.innerHTML = '<div id="peppol-lookup-status"></div>'
      + '<button id="peppol-test-btn" type="button">check</button>';
    document.body.appendChild(wrap);
    const btn = document.getElementById('peppol-test-btn');
    await window.checkPeppolLookup(999999, btn, true);
    const first = {
      text: document.getElementById('peppol-lookup-status').textContent,
      disabled: btn.disabled,
    };
    // Tweede (auto-)check mag geen nieuwe request doen.
    await window.checkPeppolLookup(999999, btn, false);
    wrap.remove();
    return first;
  });
  expect(result.text).toContain('geen toegang tot de Peppol-lookup');
  expect(result.disabled).toBe(true);
  expect(calls).toBe(1);
});

test('boekingspagina: uitgeschakeld, plaat verplicht, dubbele aanvraag', async ({ page }) => {
  // booking_enabled=false: eerlijke melding + submit uitgeschakeld.
  await page.route('**/api/v1/public/booking/slots**', route =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data: { booking_enabled: false, slots: [] } }),
    }));
  await page.goto('/app/booking.html');
  await expect(page.locator('#book-slots')).toContainText('momenteel niet beschikbaar');
  await expect(page.locator('#book-submit')).toBeDisabled();
  await page.unroute('**/api/v1/public/booking/slots**');

  // Plaat ontbreekt: client-validatie vóór versturen (server eist ze).
  await page.route('**/api/v1/public/booking/slots**', route =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: { booking_enabled: true, slots: [{ start: '09:00', end: '10:00', available: true }] },
      }),
    }));
  let posts = 0;
  await page.route('**/api/v1/public/booking', route => {
    posts++;
    return route.fulfill({
      status: 409,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, error: { code: 'BOOKING_DUPLICATE', message: 'dup' } }),
    });
  });
  await page.goto('/app/booking.html');
  await page.locator('#book-slots label', { hasText: '09:00' }).click();
  await page.locator('#book-name').fill('Test Klant');
  await page.locator('#book-email').fill('test@example.be');
  await page.locator('#book-phone').fill('+32470000000');
  await page.waitForTimeout(1600);
  await page.locator('#book-submit').click();
  await expect(page.locator('#book-msg')).toContainText('Nummerplaat is verplicht');
  expect(posts).toBe(0);

  await page.locator('#book-plate').fill('1-ABC-123');
  await page.locator('#book-submit').click();
  // Duplicate wordt bewust generiek getoond (geen enumeratie).
  await expect(page.locator('#book-msg')).toContainText('net door iemand anders genomen');
  await expect(page.locator('#book-msg')).not.toContainText('bestaat al');
  expect(posts).toBe(1);
});

test('i18n: klanten/voertuigen FR, dynamische labels gekoppeld', async ({ page }) => {
  await login(page);
  await page.evaluate(() => localStorage.setItem('gp_lang', 'fr'));
  await page.reload();
  await expect(page.locator('#dashboard')).toBeVisible();
  await page.evaluate(() => window.show('klanten', null));
  await expect(page.locator('#klanten .sec')).toContainText('Clients');
  await expect(page.locator('#klanten')).toContainText('Nouveau client');
  await page.evaluate(() => window.show('voertuigen', null));
  await expect(page.locator('#voertuigen .sec')).toContainText('Véhicules');
  await expect(page.locator('#voertuigen thead')).toContainText('Plaque');
  await page.evaluate(() => localStorage.setItem('gp_lang', 'nl'));

  // Label dat pas ná init in de DOM komt (dynamisch scherm) wordt
  // alsnog aan zijn veld gekoppeld.
  const linked = await page.evaluate(async () => {
    const wrap = document.createElement('div');
    wrap.innerHTML = '<label class="lbl">Testveld</label><input class="inp" id="dyn-label-test">';
    document.body.appendChild(wrap);
    await new Promise(r => setTimeout(r, 400));
    const ok = document.getElementById('dyn-label-test')?.labels?.length > 0;
    wrap.remove();
    return ok;
  });
  expect(linked).toBe(true);
});
