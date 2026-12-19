import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// Frontend-gaten uit de end-to-end simulatie-review: stock-koppeling
// op werkorder-regels, bestelregels + ontvangst, betaalmiddel bij
// betaald markeren, contractfixes (afwerkdatum, register-refetch,
// audit source/error) en register-prefill vanuit de werkorder.
// Alles gemockt met page.route: geen seed-mutatie, payloads exact.

const WO = {
  id: 42, workorder_number: 'WO-TEST-42', status: 'IN_PROGRESS',
  customer_name: 'Test Klant', vehicle_id: 55, license_plate: '1-TST-042',
  vehicle_info: 'Testmerk Model 1-TST-042', description: 'Olie verversen',
  priority: 'normaal', planned_date: '2099-01-10',
  estimated_completion_date: '2099-01-15', total_cost: '0',
};
const VEHICLE = {
  id: 55, customer_id: 7, license_plate: '1-TST-042',
  vin: 'WTEST123456789042', make: 'Testmerk', model: 'Model',
};
const STOCK = [{
  id: 77, part_code: 'OLIE-5W30', part_name: 'Motorolie 5W30',
  sell_price: '49.95', purchase_price: '30.00', vat_percentage: '6.0',
  supplier_id: 9, quantity_in_stock: 12, quantity: 12, is_active: 1,
}];
const INVOICE_OPEN = {
  id: 31, invoice_number: 'FACT-TEST-31', customer_name: 'Test Klant',
  payment_status: 'open', type: 'factuur', subtotal: '100.00',
  vat_amount: '21.00', total: '121.00',
  issue_date: '2099-01-01', due_date: '2099-01-31',
};
const INVOICE_CONCEPT = {
  ...INVOICE_OPEN, id: 32, invoice_number: 'FACT-TEST-32',
  payment_status: 'concept',
};

function json(route, data, status = 200) {
  return route.fulfill({
    status, contentType: 'application/json',
    body: JSON.stringify({ success: status < 400, data }),
  });
}
function list(route, items) {
  return json(route, { items, total: items.length });
}

async function mockApi(page, state) {
  await page.route(/\/api\/v1\//, async route => {
    const req = route.request();
    const path = new URL(req.url()).pathname.replace('/api/v1/', '');
    const method = req.method();

    if (path === 'workorders' && method === 'GET') return list(route, [WO]);
    if (path === 'vehicles' && method === 'GET') return list(route, [VEHICLE]);
    if (path === 'stock' && method === 'GET') return list(route, STOCK);
    if (path === 'workorder-lines' && method === 'GET') return list(route, state.lines);
    if (path === 'workorder-lines' && method === 'POST') {
      state.linePayload = req.postDataJSON();
      state.lines = [{
        id: 501, type: state.linePayload.type,
        description: state.linePayload.description,
        quantity: state.linePayload.quantity,
        unit_price: state.linePayload.unit_price,
        vat_percentage: state.linePayload.vat_percentage,
        stock_item_id: state.linePayload.stock_item_id || null,
        total: '49.95', from_stock: 0,
      }];
      return json(route, { id: 501 }, 201);
    }
    if (path === 'orders/from-workorder/42' && method === 'POST') {
      state.fromWorkorder = true;
      return json(route, {
        message: '1 inkooporder(s) aangemaakt', orders_created: 1,
        orders: [{ supplier_id: 9, order_id: 900, items_count: 1 }],
      }, 201);
    }
    if (path === 'orders' && method === 'GET') return list(route, state.orders);
    if (path === 'orders/900/items' && method === 'GET') return json(route, { items: state.orderItems });
    if (path === 'orders/901/items' && method === 'GET') return json(route, { items: [] });
    if (path === 'orders/900/receive' && method === 'POST') {
      state.receivePayload = req.postDataJSON();
      state.orderItems = state.orderItems.map(it => ({ ...it, received_quantity: it.quantity }));
      state.orders = state.orders.map(o => (o.id === 900 ? { ...o, status: 'DELIVERED' } : o));
      return json(route, { message: 'Items ontvangen', received_count: 1, all_received: true, workorder_updated: false });
    }
    if (path === 'orders/900' && method === 'GET') {
      return json(route, state.orders.find(o => o.id === 900));
    }
    if (path === 'invoices' && method === 'GET') return list(route, [INVOICE_OPEN, INVOICE_CONCEPT]);
    if (path === 'invoices/31' && method === 'GET') return json(route, INVOICE_OPEN);
    if (path === 'invoices/32' && method === 'GET') return json(route, INVOICE_CONCEPT);
    if ((path === 'invoices/31' || path === 'invoices/32') && method === 'PUT') {
      state.invoicePut = { path, body: req.postDataJSON() };
      return json(route, { id: Number(path.split('/')[1]), message: 'Factuur bijgewerkt' });
    }
    if (path.startsWith('invoices/') && path.endsWith('/legal')) {
      return json(route, null, 404);
    }
    if (path === 'invoice-lines' && method === 'GET') return list(route, []);
    if (path.startsWith('peppol/incoming')) return list(route, []);
    if (path === 'garage-register' && method === 'GET') return list(route, []);
    if (path === 'garage-register' && method === 'POST') {
      state.registerPayload = req.postDataJSON();
      // Echte backend geeft alleen id + volgnummer terug.
      return json(route, { id: 123, sequence_number: 9 }, 201);
    }
    if (path === 'garage-register/123' && method === 'GET') {
      return json(route, {
        id: 123, sequence_number: 9, code: 1, date_in: '2099-01-10',
        license_plate: state.registerPayload.license_plate,
        chassis_number: state.registerPayload.chassis_number,
        description: state.registerPayload.description,
      });
    }
    if (path === 'audit-log' && method === 'GET') {
      return json(route, {
        total: 1, source: 'all',
        items: [{
          source: 'peppol', id: 5, entity_id: 31, action: 'send_failed',
          actor: 'storecove-test', error: 'Access Point onbereikbaar',
          created_at: '2099-01-10 10:00:00',
        }],
      });
    }
    return route.continue();
  });
}

function freshState() {
  return {
    lines: [], linePayload: null, fromWorkorder: false,
    orders: [
      { id: 900, order_number: 'BEST-TEST-900', supplier_name: 'Test Leverancier', status: 'ORDERED', total_price: '60.00', created_at: '2099-01-09' },
      { id: 901, order_number: 'BEST-TEST-901', supplier_name: 'Test Leverancier', status: 'CONCEPT', total_price: '0.00', created_at: '2099-01-09' },
    ],
    orderItems: [{
      id: 5, part_code: 'OLIE-5W30', part_name: 'Motorolie 5W30',
      quantity: 2, received_quantity: 0, unit_price: '30.00',
    }],
    receivePayload: null, invoicePut: null, registerPayload: null,
  };
}

async function openWorkorder(page) {
  await nav(page, 'Werkorders', 'werkorders');
  await page.locator('#wo-kanban .k-card', { hasText: 'WO-TEST-42' }).first().click();
  await expect(page.locator('#mo-wo-content')).toContainText('WO-TEST-42');
}

test('werkorder: afwerkdatum, stock-picker verplicht + voorinvullen, bestellen', async ({ page }) => {
  const state = freshState();
  await mockApi(page, state);
  page.on('dialog', d => d.accept());
  await login(page);
  await openWorkorder(page);

  // estimated_completion_date wordt getoond (niet expected_completion).
  await expect(page.locator('#mo-wo-content')).toContainText('15 jan 2099');

  await page.getByRole('button', { name: '+ Werkregel' }).click();
  await page.locator('#wl-type').selectOption('onderdeel');
  await expect(page.locator('#wl-stock-wrap')).toBeVisible();

  // Zonder stock-keuze: nette fout, geen POST (dode regel voorkomen).
  await page.locator('#wl-desc').fill('Los onderdeel');
  await page.locator('#wl-save-btn').click();
  await expect(page.locator('#wl-err')).toContainText('Kies een voorraadartikel');
  expect(state.linePayload).toBeNull();

  // Kiezen vult omschrijving, verkoopprijs en btw (6%) voor.
  await page.locator('#wl-stock').fill('OLIE-5W30 — Motorolie 5W30');
  await expect(page.locator('#wl-desc')).toHaveValue('Motorolie 5W30');
  await expect(page.locator('#wl-price')).toHaveValue('49.95');
  await expect(page.locator('#wl-vat')).toHaveValue('6');

  await page.locator('#wl-save-btn').click();
  await expect.poll(() => state.linePayload).toMatchObject({
    workorder_id: 42, type: 'onderdeel', stock_item_id: 77,
    description: 'Motorolie 5W30', unit_price: 49.95, vat_percentage: 6,
  });
  await expect(page.locator('#mo-wo-content')).toContainText('OLIE-5W30');

  // Nu kan orders/from-workorder echt een bestelling maken.
  await page.locator('#btn-bestel-42').click();
  await expect.poll(() => state.fromWorkorder).toBe(true);
});

test('werkorder: register-ontvangst voorinvullen en rij verversen na POST', async ({ page }) => {
  const state = freshState();
  await mockApi(page, state);
  await login(page);
  await openWorkorder(page);

  await page.getByRole('button', { name: /Register-ontvangst/ }).click();
  await expect(page.locator('#ngr-kenteken')).toHaveValue('1-TST-042');
  await expect(page.locator('#ngr-chassis')).toHaveValue('WTEST123456789042');
  await expect(page.locator('#ngr-desc')).toHaveValue(/WO-TEST-42/);

  await page.locator('#mo-new-register').getByRole('button', { name: 'Ontvangst registreren' }).click();
  await expect.poll(() => state.registerPayload).toMatchObject({
    license_plate: '1-TST-042', chassis_number: 'WTEST123456789042', code: 1,
  });
  // POST gaf alleen id+volgnummer: rij komt uit de refetch.
  await expect(page.locator('#gr-tbody')).toContainText('WTEST123456789042');
  await expect(page.locator('#gr-tbody')).toContainText('9');
});

test('bestelling: regels tonen, ontvangst boeken, geen status-omweg', async ({ page }) => {
  const state = freshState();
  await mockApi(page, state);
  await login(page);
  await nav(page, 'Bestellingen', 'bestellingen');

  await page.locator('#best-tbody tr', { hasText: 'BEST-TEST-900' })
    .getByRole('button', { name: 'Detail' }).click();
  const modal = page.locator('#mbd-content');
  await expect(modal).toContainText('Motorolie 5W30');
  await expect(modal).toContainText('OLIE-5W30');
  // 'Ontvangen' is geen statusknop meer: alleen via ontvangst.
  await expect(modal.getByRole('button', { name: 'Ontvangen', exact: true })).toHaveCount(0);
  await expect(modal.getByRole('button', { name: 'Bevestigd' })).toBeVisible();

  const qty = modal.locator('.gp-recv-qty');
  await expect(qty).toHaveValue('2');
  await modal.getByRole('button', { name: 'Ontvangst boeken' }).click();
  await expect.poll(() => state.receivePayload).toEqual({
    items: [{ item_id: 5, received_quantity: 2 }],
  });
  // Na ontvangst: status Ontvangen, geen ontvangst-velden meer.
  await expect(modal).toContainText('Ontvangen');
  await expect(modal.locator('.gp-recv-qty')).toHaveCount(0);

  // CONCEPT: eerst bestellen, ontvangst-hint, alleen geldige knoppen.
  await page.locator('#mo-bestelling-detail .modal-close').click();
  await page.locator('#best-tbody tr', { hasText: 'BEST-TEST-901' })
    .getByRole('button', { name: 'Detail' }).click();
  await expect(modal).toContainText('Zet de bestelling eerst op');
  await expect(modal.getByRole('button', { name: 'Besteld', exact: true })).toBeVisible();
  await expect(modal.getByRole('button', { name: 'Ontvangst boeken' })).toHaveCount(0);
});

test('factuur: betaalmiddel + betaaldatum mee, alleen geldige overgangen', async ({ page }) => {
  const state = freshState();
  await mockApi(page, state);
  await login(page);
  await nav(page, 'Facturatie', 'facturatie');

  await page.locator('#fact-tbody tr', { hasText: 'FACT-TEST-31' }).click();
  const fd = page.locator('#fd-content');
  await expect(fd.locator('#fd-pay-type')).toBeVisible();
  // Vanuit 'open' is 'Open' zelf geen overgang.
  await expect(fd.getByRole('button', { name: 'Open', exact: true })).toHaveCount(0);
  await fd.locator('#fd-pay-type').selectOption('cash');
  await fd.locator('#fd-paid-date').fill('2099-01-20');
  // Eindstatus betaald vraagt eerst bevestiging met bedrag/betaalmiddel.
  const confirmMsgs = [];
  page.on('dialog', async d => { confirmMsgs.push(d.message()); await d.accept(); });
  await fd.getByRole('button', { name: /Betaald/ }).first().click();
  await expect.poll(() => confirmMsgs.length).toBe(1);
  expect(confirmMsgs[0]).toContain('121');
  expect(confirmMsgs[0]).toContain('Cash');
  await expect.poll(() => state.invoicePut).toEqual({
    path: 'invoices/31',
    body: { payment_status: 'betaald', payment_type: 'cash', paid_date: '2099-01-20' },
  });

  // Concept kan uitgegeven worden (Open), maar niet deels betaald.
  await fd.getByRole('button', { name: 'Sluiten' }).click();
  await page.locator('#fact-tbody tr', { hasText: 'FACT-TEST-32' }).click();
  await expect(fd.getByRole('button', { name: 'Open', exact: true })).toBeVisible();
  await expect(fd.getByRole('button', { name: /Gedeeltelijk/ })).toHaveCount(0);
});

test('audit-log: source- en error-kolommen uit het echte contract', async ({ page }) => {
  const state = freshState();
  await mockApi(page, state);
  await login(page);
  await nav(page, 'Instellingen', 'instellingen');
  await page.locator('#inst-tabs .nav-item', { hasText: 'Audit-log' }).click();
  const box = page.locator('#inst-content');
  await expect(box).toContainText('Bron');
  await expect(box).toContainText('peppol');
  await expect(box).toContainText('send_failed');
  await expect(box).toContainText('Access Point onbereikbaar');
});
