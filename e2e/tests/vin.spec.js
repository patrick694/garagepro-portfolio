import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// VIN/chassisnummer als kernveld: zichtbaar + kopieerbaar in
// voertuigen, intake, werkorder, Car-Pass, factuur, registerboek,
// onderdelen, globale zoek en portaal. Alles gemockt met
// page.route: geen seed-mutatie, payloads exact.

const VIN = 'WAUZZZ8V5KA123456';
const VIN_OTHER = 'VF1RFB00G57250363';
const VEHICLE = {
  id: 55, customer_id: 7, license_plate: '1-TST-042', vin: VIN,
  make: 'Testmerk', model: 'Model', year: 2022, fuel_type: 'diesel',
  vin_check_digit_valid: false,
};
const VEHICLE_NO_VIN = {
  id: 56, customer_id: 7, license_plate: '1-TST-043',
  make: 'Testmerk', model: 'ZonderVin',
};
const CUSTOMER = { id: 7, name: 'Test Klant', email: 'test@example.invalid' };
const WO = {
  id: 42, workorder_number: 'WO-TEST-42', status: 'IN_PROGRESS',
  customer_id: 7, customer_name: 'Test Klant', vehicle_id: 55,
  license_plate: '1-TST-042', vehicle_info: 'Testmerk Model 1-TST-042',
  description: 'Olie verversen', priority: 'normaal',
  planned_date: '2099-01-10', estimated_completion_date: '2099-01-15',
  total_cost: '0', km_in: 100000,
};
const STOCK = [
  { id: 77, part_code: 'OLIE-5W30', part_name: 'Motorolie 5W30',
    sell_price: '49.95', vat_percentage: '21', supplier_id: 9,
    quantity_in_stock: 12, quantity: 12, is_active: 1,
    compatible_vins: [VIN] },
  { id: 78, part_code: 'UNIV-1', part_name: 'Universeel onderdeel',
    sell_price: '9.95', vat_percentage: '21', supplier_id: 9,
    quantity_in_stock: 5, quantity: 5, is_active: 1 },
  { id: 79, part_code: 'ANDER-1', part_name: 'Ander voertuig onderdeel',
    sell_price: '19.95', vat_percentage: '21', supplier_id: 9,
    quantity_in_stock: 3, quantity: 3, is_active: 1,
    compatible_vins: [VIN_OTHER] },
];
const INVOICE = {
  id: 31, invoice_number: 'FACT-TEST-31', customer_id: 7,
  customer_name: 'Test Klant', workorder_id: 42,
  payment_status: 'open', type: 'factuur', subtotal: '100.00',
  vat_amount: '21.00', total: '121.00',
  issue_date: '2099-01-01', due_date: '2099-01-31',
};
const REGISTER = [{
  id: 9, sequence_number: 9, code: 1, date_in: '2099-01-10',
  license_plate: '1-TST-042', chassis_number: VIN,
  description: 'Onderhoud', invoice_number: 'FACT-TEST-31',
}];

function json(route, data, status = 200) {
  return route.fulfill({
    status, contentType: 'application/json',
    body: JSON.stringify({ success: status < 400, data }),
  });
}
function list(route, items) {
  return json(route, { items, total: items.length });
}

async function mockApi(page, state = {}) {
  const lists = {
    workorders: [WO], customers: [CUSTOMER], invoices: [INVOICE],
    stock: STOCK, 'garage-register': REGISTER,
    vehicles: [VEHICLE, VEHICLE_NO_VIN],
    fleet: [{ id: 3, license_plate: '1-TST-042', vin: VIN,
      make: 'Testmerk', model: 'Model', customer_name: 'Test Klant',
      status: 'actief' }],
    'replacement-vehicles': [{ id: 4, license_plate: '1-TST-042',
      vin: VIN, make: 'Testmerk', model: 'Model', status: 'beschikbaar' }],
    contracts: [], suppliers: [], orders: [], cashbook: [],
    employees: [], planning: [], 'time-entries': [], 'car-hotel': [],
  };
  await page.route(/\/api\/v1\//, async route => {
    const req = route.request();
    const path = new URL(req.url()).pathname.replace('/api/v1/', '');
    const method = req.method();
    if (method === 'GET' && lists[path]) return list(route, lists[path]);
    if (path === 'vehicles' && method === 'POST') {
      state.vehiclePayload = req.postDataJSON();
      return route.fulfill({
        status: 409, contentType: 'application/json',
        body: JSON.stringify({ success: false, error: {
          code: 'VIN_DUPLICATE',
          message: 'vin already exists',
          details: { vin: ['duplicate'] },
        } }),
      });
    }
    if (path === 'fleet' && method === 'POST') {
      state.fleetPayload = req.postDataJSON();
      return json(route, { id: 99, ...state.fleetPayload }, 201);
    }
    if (path === 'workorder-lines' && method === 'GET') return list(route, []);
    if (path.startsWith('carpass/')) {
      return json(route, path.includes('standard-terms')
        ? { activities: [], templates: [] } : { status: 'queued' });
    }
    if (path === 'invoices/31' && method === 'GET') return json(route, INVOICE);
    if (path === 'invoices/31/legal' && method === 'GET') {
      return json(route, {
        vin: VIN, license_plate: '1-TST-042',
        legal_mentions: ['Wettelijke vermelding test'],
      });
    }
    if (path === 'invoice-lines' && method === 'GET') return list(route, []);
    if (path.startsWith('peppol/incoming')) return list(route, []);
    if (path === 'garage-register' && method === 'POST') {
      state.registerPayload = req.postDataJSON();
      return json(route, { id: 123, sequence_number: 10 }, 201);
    }
    if (path === 'garage-register/123' && method === 'GET') {
      return json(route, { id: 123, sequence_number: 10, code: 1,
        date_in: '2099-01-10', ...state.registerPayload });
    }
    if (path === 'search/quick' && method === 'GET') {
      return json(route, { results: [{
        type: 'vehicle', id: 55, label: '1-TST-042 Testmerk Model',
        customer_name: 'Test Klant', vin: VIN,
      }] });
    }
    return route.continue();
  });
}

test('voertuigen: VIN in lijst/detail, kopieerbaar, intake op VIN', async ({ page }) => {
  await mockApi(page);
  page.on('dialog', d => d.accept());
  await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
  await login(page);
  await nav(page, 'Voertuigen', 'voertuigen');

  const row = page.locator('#vt-tbody tr', { hasText: '1-TST-042' });
  await expect(row).toContainText(VIN);
  await expect(page.locator('#vt-tbody')).toContainText('VIN ontbreekt');

  // Kopieerknop in de rij opent het detail niet mee.
  await row.getByRole('button', { name: new RegExp('VIN kopiëren') }).click();
  await expect(page.locator('#mo-wo')).toBeHidden();
  await expect.poll(() => page.evaluate(() => navigator.clipboard.readText()))
    .toBe(VIN);

  // Detail toont de VIN kopieerbaar.
  await row.locator('.plate').click();
  await expect(page.locator('#mo-wo-content')).toContainText(VIN);
  await expect(page.locator('#mo-wo-content')).toContainText('Controlecijfer');
  await expect(page.locator('#mo-wo-content')
    .getByRole('button', { name: new RegExp('VIN kopiëren') })).toBeVisible();
  await page.locator('#mo-wo-content .u10').click();

  // Intake op (kleine letters) VIN: normalisatie + treffer met VIN.
  await page.locator('#vin-intake-vt').fill(VIN.toLowerCase());
  await expect(page.locator('#vin-intake-vt')).toHaveValue(VIN);
  await expect(page.locator('#plate-result-vt')).toContainText(VIN);
  await expect(page.locator('#plate-result-vt')).toContainText('Test Klant');
});

test('voertuig aanmaken: VIN-validatie client + server-409 duplicaat', async ({ page }) => {
  const state = {};
  await mockApi(page, state);
  await login(page);
  await nav(page, 'Voertuigen', 'voertuigen');
  await page.getByRole('button', { name: '+ Voertuig' }).click();
  await page.locator('#nvt-klant').selectOption('7');
  await page.locator('#nvt-kenteken').fill('1-TST-099');

  // I/O/Q en te kort: client blokkeert, geen POST.
  await page.locator('#nvt-vin').fill('WAUIZZ8V5KA12345');
  await page.locator('#nvt-btn').click();
  await expect(page.locator('#nvt-err')).toContainText('17 tekens');
  expect(state.vehiclePayload).toBeUndefined();

  // Geldige maar bestaande VIN: nette duplicaat-melding (409).
  await page.locator('#nvt-vin').fill(VIN.toLowerCase());
  await expect(page.locator('#nvt-vin')).toHaveValue(VIN);
  await page.locator('#nvt-btn').click();
  await expect.poll(() => state.vehiclePayload).toMatchObject({ vin: VIN });
  await expect(page.locator('#nvt-err')).toContainText('bestaat al');
});

test('werkorder: VIN in detail/Car-Pass, stock-picker context en filter', async ({ page }) => {
  await mockApi(page);
  page.on('dialog', d => d.accept());
  await login(page);
  await nav(page, 'Werkorders', 'werkorders');
  await expect(page.locator('#wo-kanban')).toContainText(VIN);
  await page.locator('#wo-kanban .k-card', { hasText: 'WO-TEST-42' }).first().click();
  const modal = page.locator('#mo-wo-content');
  await expect(modal).toContainText(VIN);
  // Detail-header én Car-Pass-sectie tonen de VIN.
  await expect(modal.locator('.gp-vin-code', { hasText: VIN })).toHaveCount(2);

  await page.getByRole('button', { name: '+ Werkregel' }).click();
  await page.locator('#wl-type').selectOption('onderdeel');
  await expect(page.locator('#wl-stock-vin')).toContainText(VIN);
  const options = await page.locator('#wl-stock-list option')
    .evaluateAll(els => els.map(e => e.value));
  expect(options.join(' ')).toContain('OLIE-5W30');
  expect(options.join(' ')).toContain('UNIV-1');
  expect(options.join(' ')).not.toContain('ANDER-1');

  // Aanmaak: voertuigkeuze toont VIN, context eronder ook.
  await modal.locator('.u10').click();
  await page.getByRole('button', { name: '+ Nieuwe Werkorder' }).click();
  await page.locator('#nwo-klant').selectOption('7');
  await expect(page.locator('#nwo-voertuig')).toContainText(VIN);
  await page.locator('#nwo-voertuig').selectOption('55');
  await expect(page.locator('#nwo-vin-context')).toContainText(VIN);
});

test('factuur, registerboek, voorraad en globale zoek tonen VIN', async ({ page }) => {
  const state = {};
  await mockApi(page, state);
  page.on('dialog', d => d.accept());
  await login(page);

  // Factuurdetail: voertuigsectie met VIN uit de legal-payload.
  await nav(page, 'Facturatie', 'facturatie');
  await page.locator('#fact-tbody tr', { hasText: 'FACT-TEST-31' }).click();
  await expect(page.locator('#fd-content')).toContainText('Chassisnummer (VIN)');
  await expect(page.locator('#fd-content')).toContainText(VIN);
  await page.locator('#fd-content').getByRole('button', { name: 'Sluiten' }).click();

  // Registerboek: VIN in lijst, verplicht + validatie in formulier.
  await nav(page, 'Garageregister', 'garageregister');
  await expect(page.locator('#gr-tbody')).toContainText(VIN);
  await expect(page.locator('#garageregister')).toContainText('verplicht in het registerboek');
  await page.getByRole('button', { name: /Ontvangst/ }).first().click();
  await page.locator('#ngr-kenteken').fill('1-TST-042');
  await page.locator('#mo-new-register')
    .getByRole('button', { name: 'Ontvangst registreren' }).click();
  await expect(page.locator('#ngr-err')).toContainText('verplicht');
  expect(state.registerPayload).toBeUndefined();
  await page.locator('#ngr-chassis').fill(VIN.toLowerCase());
  await page.locator('#mo-new-register')
    .getByRole('button', { name: 'Ontvangst registreren' }).click();
  await expect.poll(() => state.registerPayload).toMatchObject({
    license_plate: '1-TST-042', chassis_number: VIN, code: 1,
  });

  // Voorraad: VIN-compatibiliteit + filter op VIN.
  await nav(page, 'Voorraad', 'voorraad');
  await expect(page.locator('#vr-tbody')).toContainText(VIN);
  await page.locator('#vr-vin-filter').fill(VIN.slice(0, 8).toLowerCase());
  await expect(page.locator('#vr-tbody')).toContainText('OLIE-5W30');
  await expect(page.locator('#vr-tbody')).toContainText('UNIV-1');
  await expect(page.locator('#vr-tbody')).not.toContainText('ANDER-1');

  // Vloot/aankoop: VIN verplicht bij registratie.
  await nav(page, 'Vlootbeheer', 'vlootbeheer');
  await expect(page.locator('#fleet-tbody')).toContainText(VIN);
  await page.getByRole('button', { name: '+ Vlootvoertuig' }).click();
  await page.locator('#nvl-kenteken').fill('1-TST-100');
  await page.locator('#nvl-btn').click();
  await expect(page.locator('#nvl-err')).toContainText('verplicht');
  expect(state.fleetPayload).toBeUndefined();
  await page.locator('#nvl-vin').fill(VIN_OTHER.toLowerCase());
  await page.locator('#nvl-btn').click();
  await expect.poll(() => state.fleetPayload).toMatchObject({ vin: VIN_OTHER });

  // Globale zoek op VIN toont de VIN in het resultaat.
  await page.locator('#gs-input').click();
  await page.locator('#gs-input').fill(VIN);
  await expect(page.locator('#gs-drop')).toContainText(VIN);
});

test('portaal: voertuig met kopieerbare VIN op dashboard', async ({ page }) => {
  await page.route(/\/api\/v1\/portal\//, route => {
    const path = new URL(route.request().url()).pathname;
    if (path.endsWith('/dashboard')) {
      return json(route, {
        invoices: { total_invoices: 1, open_amount: 121 },
        quotes: { total_quotes: 0, awaiting_signature: 0 },
        vehicles: [{ license_plate: '1-TST-042', make: 'Testmerk',
          model: 'Model', vin: VIN }],
      });
    }
    return json(route, {});
  });
  await page.addInitScript(() => {
    sessionStorage.setItem('portal_token', 'test-token');
    sessionStorage.setItem('portal_customer',
      JSON.stringify({ name: 'Test Klant' }));
  });
  page.on('dialog', d => d.accept());
  await page.goto('/app/portaal/');
  await expect(page.locator('#app')).toContainText('Mijn voertuig');
  await expect(page.locator('#app')).toContainText(VIN);
  await expect(page.locator('#app')
    .getByRole('button', { name: new RegExp('VIN kopiëren') })).toBeVisible();
});

test('i18n-telling gelijk en mobiel geen horizontale overflow', async ({ page }) => {
  await mockApi(page);
  await login(page);
  const counts = await page.evaluate(async () => {
    const src = await (await fetch('js/i18n.js')).text();
    const counts = {};
    for (const lang of ['nl', 'fr', 'en']) {
      const start = src.indexOf(`\n  ${lang}: {`);
      const rest = src.slice(start + 1);
      const next = rest.search(/\n  (nl|fr|en): \{|\n\};/);
      const block = next === -1 ? rest : rest.slice(0, next);
      counts[lang] = (block.match(/^\s+'vin\./gm) || []).length;
    }
    return counts;
  });
  expect(counts.nl).toBeGreaterThan(0);
  expect(counts.fr).toBe(counts.nl);
  expect(counts.en).toBe(counts.nl);

  await page.setViewportSize({ width: 390, height: 844 });
  await nav(page, 'Voertuigen', 'voertuigen');
  await expect(page.locator('#vt-tbody')).toContainText(VIN);
  const overflow = await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);
});
