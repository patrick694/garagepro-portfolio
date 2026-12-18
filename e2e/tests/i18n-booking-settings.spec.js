import { test, expect } from '@playwright/test';
import { login } from './helpers.js';

// Booking-instellingen UI (Instellingen > Online boeken) +
// i18n-uitbreiding naar de overige modules. Settings-endpoint
// wordt gemockt: geen seed-mutatie, payload wordt exact gecontroleerd.

async function mockSettings(page, { putStatus = 200, putBody = null, delayMs = 0 } = {}) {
  const state = { puts: [] };
  await page.route('**/api/v1/settings', async route => {
    const req = route.request();
    if (req.method() === 'PUT') {
      state.puts.push(req.postDataJSON());
      if (delayMs) await new Promise(r => setTimeout(r, delayMs));
      await route.fulfill({
        status: putStatus,
        contentType: 'application/json',
        body: JSON.stringify(putBody ?? {
          success: true,
          data: { ...req.postDataJSON(), labor_rate: 60 },
          message: 'Instellingen opgeslagen',
        }),
      });
      return;
    }
    await route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          company_name: 'Demo Garage', labor_rate: 60,
          booking_enabled: 1, booking_open_time: '08:30:00',
          booking_close_time: '17:30:00', booking_slot_minutes: 45,
          booking_capacity_per_slot: 3,
        },
      }),
    });
  });
  return state;
}

async function openBookingTab(page) {
  await page.evaluate(() => window.show('instellingen', null));
  await page.locator('#inst-tabs .nav-item', { hasText: 'Online boeken' }).click();
  await expect(page.locator('#isb-enabled')).toBeVisible();
}

test('booking-instellingen: waarden laden, opslaan stuurt exact payload, dubbele submit geblokkeerd', async ({ page }) => {
  const state = await mockSettings(page, { delayMs: 400 });
  await login(page);
  await openBookingTab(page);

  await expect(page.locator('#isb-enabled')).toBeChecked();
  await expect(page.locator('#isb-open')).toHaveValue('08:30');
  await expect(page.locator('#isb-close')).toHaveValue('17:30');
  await expect(page.locator('#isb-slot')).toHaveValue('45');
  await expect(page.locator('#isb-capacity')).toHaveValue('3');
  await expect(page.locator('#isb-summary')).toContainText('08:30–17:30');

  await page.locator('#isb-open').fill('09:00');
  await page.locator('#isb-slot').fill('60');
  await page.locator('#isb-capacity').fill('2');
  // Dubbelklik tijdens trage PUT: guard + disabled knop = 1 request.
  await page.locator('#isb-btn').dblclick();
  await expect(page.locator('#isb-msg')).toContainText('Boekingsinstellingen opgeslagen');
  expect(state.puts).toHaveLength(1);
  expect(state.puts[0]).toEqual({
    booking_enabled: 1,
    booking_open_time: '09:00',
    booking_close_time: '17:30',
    booking_slot_minutes: 60,
    booking_capacity_per_slot: 2,
  });
  await expect(page.locator('#isb-summary')).toContainText('09:00–17:30');
});

test('booking-instellingen: client-validatie sluit<=open en capaciteit, geen PUT', async ({ page }) => {
  const state = await mockSettings(page);
  await login(page);
  await openBookingTab(page);

  await page.locator('#isb-close').fill('08:00');
  await page.locator('#isb-btn').click();
  await expect(page.locator('#isb-msg')).toContainText('Sluitingstijd moet na de openingstijd liggen');
  expect(state.puts).toHaveLength(0);

  await page.locator('#isb-close').fill('17:30');
  await page.locator('#isb-capacity').fill('99');
  await page.locator('#isb-btn').click();
  await expect(page.locator('#isb-msg')).toContainText('Capaciteit moet tussen 1 en 50 liggen');
  expect(state.puts).toHaveLength(0);
});

test('booking-instellingen: 422 wordt nette veldmelding zonder ruwe veldnaam', async ({ page }) => {
  await mockSettings(page, {
    putStatus: 422,
    putBody: {
      success: false,
      error: { code: 'VALIDATION_ERROR', message: 'booking_slot_minutes: Slotduur (minuten) moet tussen 15 en 480 liggen' },
    },
  });
  await login(page);
  await openBookingTab(page);
  await page.locator('#isb-btn').click();
  await expect(page.locator('#isb-msg')).toContainText('Tijdslot moet tussen 15 en 480 minuten liggen');
  await expect(page.locator('#isb-msg')).not.toContainText('booking_slot_minutes');
});

test('i18n: overige modules FR/EN, booking-tab meevertaald, NL blijft default', async ({ page }) => {
  await mockSettings(page);
  await login(page);
  await page.evaluate(() => localStorage.setItem('gp_lang', 'fr'));
  await page.reload();
  await expect(page.locator('#dashboard')).toBeVisible();

  await page.evaluate(() => window.show('werkorders', null));
  await expect(page.locator('#werkorders .sec')).toContainText('Ordres de réparation');
  await expect(page.locator('#werkorders')).toContainText('Nouvel ordre');

  await page.evaluate(() => window.show('facturatie', null));
  await expect(page.locator('#facturatie .sec')).toContainText('Facturation');
  await expect(page.locator('#facturatie thead')).toContainText('Échéance');

  await page.evaluate(() => window.show('planning', null));
  await expect(page.locator('#planning')).toContainText('Grouper par mécanicien');
  await expect(page.locator('#planning-subtitle')).toContainText('Semaine');

  await page.evaluate(() => window.show('instellingen', null));
  await page.locator('#inst-tabs .nav-item', { hasText: 'Réservation en ligne' }).click();
  await expect(page.locator('#inst-content')).toContainText('Activer la réservation en ligne');
  await expect(page.locator('#inst-content')).toContainText('Capacité par créneau');

  await page.evaluate(() => localStorage.setItem('gp_lang', 'en'));
  await page.reload();
  await expect(page.locator('#dashboard')).toBeVisible();
  await page.evaluate(() => window.show('voorraad', null));
  await expect(page.locator('#voorraad .sec')).toContainText('Stock');
  await expect(page.locator('#voorraad thead')).toContainText('Purchase');
  await page.evaluate(() => window.show('statistieken', null));
  await expect(page.locator('#statistieken .sec').first()).toContainText('Statistics');

  await page.evaluate(() => localStorage.setItem('gp_lang', 'nl'));
  await page.reload();
  await expect(page.locator('#dashboard')).toBeVisible();
  await page.evaluate(() => window.show('werkorders', null));
  await expect(page.locator('#werkorders .sec')).toContainText('Werkorders');
});
