import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// GP-080..083 frontend: correctie-UI, intake zonder doodlopende weg,
// afleverchecklist en factuur-statusguard. Alles gemockt met fake
// ids (99xx): geen seed-mutatie, requests worden vastgelegd.

const KLANT = { id: 9101, name: 'Test Klant GP', is_active: 1 };
const VOERTUIG = {
  id: 9201, customer_id: 9101, license_plate: '1-GP-080',
  make: 'Test', model: 'Auto', year: 2022, fuel_type: 'benzine',
  mileage: 50000, vin: '', keurings_datum: null,
};
const LINE = {
  id: 9301, workorder_id: 9901, type: 'arbeid',
  description: 'Olie verversen GP', quantity: 2, unit_price: 50,
  vat_percentage: 21, total: 100, from_stock: 0,
};
function wo(id, status, extra = {}) {
  return {
    id, workorder_number: `WO-GP-${id}`, customer_id: 9101,
    customer_name: KLANT.name, vehicle_id: 9201,
    vehicle_info: 'Test Auto 1-GP-080', description: 'Onderhoud GP',
    status, priority: 'MEDIUM', assigned_to: null, monteur_name: null,
    km_in: 50000, km_out: null, planned_date: '2099-01-01',
    total_cost: 100, ...extra,
  };
}

async function mockApi(page, state) {
  state.requests = [];
  await page.route(/\/api\/v1\//, async route => {
    const req = route.request();
    const url = new URL(req.url());
    const path = url.pathname.replace('/api/v1/', '');
    const method = req.method();
    const json = (body, status = 200) => route.fulfill({
      status, contentType: 'application/json', body: JSON.stringify(body),
    });
    const ok = data => json({ success: true, data });
    const list = items => ok({ items, total: items.length });

    if (method === 'GET' && path === 'workorders') return list(state.wos);
    if (method === 'GET' && path === 'customers') return list(state.customers);
    if (method === 'GET' && path === 'vehicles') return list(state.vehicles);
    if (method === 'GET' && path === 'invoices') return list(state.invoices);
    if (method === 'GET' && path === 'workorder-lines') {
      const wid = url.searchParams.get('workorder_id');
      return list(state.lines.filter(l => String(l.workorder_id) === wid));
    }
    if (method === 'GET' && path.startsWith('carpass/workorder-status/')) {
      return ok({ status: state.carpass || 'queued' });
    }
    if (method === 'GET' && /^invoices\/\d+$/.test(path)) {
      const inv = state.invoices.find(i => `invoices/${i.id}` === path);
      return inv ? ok(inv) : json({ success: false, error: { message: 'nf' } }, 404);
    }
    if (method === 'GET' && path === 'invoice-lines') return list([]);
    if (path.endsWith('/legal')) {
      return json({ success: false, error: { message: 'no' } }, 404);
    }
    if (['POST', 'PUT', 'DELETE', 'PATCH'].includes(method)) {
      let body = null;
      try { body = req.postDataJSON(); } catch (_) { /* leeg */ }
      state.requests.push({ method, path, body });
      if (method === 'POST' && path === 'customers') {
        const c = { id: 9102, is_active: 1, ...body };
        state.customers.unshift(c);
        return ok(c);
      }
      if (method === 'POST' && path === 'vehicles') {
        const v = { id: 9202, ...body };
        state.vehicles.unshift(v);
        return ok(v);
      }
      if (method === 'POST' && path.startsWith('invoices/from-workorder/')) {
        const inv = {
          id: 9909, invoice_number: 'FACT-GP-9909', customer_name: KLANT.name,
          payment_status: 'concept', type: 'factuur', subtotal: '100.00',
          vat_amount: '21.00', total: '121.00', total_amount: '121.00',
          issue_date: '2099-01-01', due_date: '2099-01-31',
          workorder_id: Number(path.split('/').pop()),
        };
        state.invoices.unshift(inv);
        return ok({ invoice: inv, lines: [LINE] });
      }
      if (method === 'POST' && /invoices\/\d+\/reverse-payment/.test(path)) {
        if (state.reverseFails) {
          return json({ success: false,
            error: { message: 'Betaling kan niet teruggedraaid worden' } }, 422);
        }
        return ok({ id: 9909, payment_status: 'open', paid_date: null });
      }
      if (method === 'PUT' && /^workorders\/\d+$/.test(path)) {
        if (state.deliverFails && body?.status === 'DELIVERED') {
          return json({ success: false,
            error: { message: 'Onbekende status: DELIVERED' } }, 422);
        }
        const w = state.wos.find(x => `workorders/${x.id}` === path);
        if (w) Object.assign(w, body);
        return ok({ id: w?.id, message: 'bijgewerkt' });
      }
      if (method === 'PUT' && /^vehicles\/\d+$/.test(path)) {
        const v = state.vehicles.find(x => `vehicles/${x.id}` === path);
        if (v) Object.assign(v, body);
        return ok(v || {});
      }
      if (method === 'DELETE' && /^vehicles\/\d+$/.test(path)) {
        state.vehicles = state.vehicles.filter(x => `vehicles/${x.id}` !== path);
        return ok({ message: 'verwijderd' });
      }
      return ok({ id: 1, message: 'ok' });
    }
    return route.continue();
  });
}

function baseState(extra = {}) {
  return {
    wos: [], customers: [KLANT], vehicles: [VOERTUIG],
    invoices: [], lines: [LINE], carpass: 'queued', ...extra,
  };
}

async function openWo(page, number) {
  await nav(page, 'Werkorders', 'werkorders');
  await page.locator('.k-card', { hasText: number }).first().click();
  await expect(page.locator('#mo-wo-content')).toContainText(number);
}

test('GP-083 factuurknop alleen bij COMPLETED, hint + checklist bij OPEN, vergrendeld bij CANCELLED', async ({ page }) => {
  const state = baseState({
    wos: [wo(9901, 'OPEN'), wo(9902, 'CANCELLED')],
    lines: [LINE, { ...LINE, id: 9302, workorder_id: 9902 }],
  });
  await mockApi(page, state);
  await login(page);

  await openWo(page, 'WO-GP-9901');
  const mo = page.locator('#mo-wo-content');
  await expect(mo.locator('#wo-invoice-btn')).toHaveCount(0);
  await expect(mo.locator('#wo-invoice-hint')).toContainText('Afgewerkt');
  // GP-082 checklist zichtbaar met openstaande punten.
  await expect(mo.locator('#wo-delivery')).toContainText('Dossier afsluiten');
  await expect(mo.locator('[data-check="paid"]')).toContainText('openstaand');
  await expect(mo.locator('#wo-deliver-btn')).toHaveCount(0);
  // GP-080 bewerk-acties aanwezig zolang niet vergrendeld.
  await expect(mo.locator('#wo-edit-head-btn')).toBeVisible();
  await expect(mo.getByRole('button', { name: /bewerken: Olie/i })).toBeVisible();

  await mo.getByRole('button', { name: 'Sluiten' }).first().click();
  await openWo(page, 'WO-GP-9902');
  await expect(mo.locator('#wo-invoice-btn')).toHaveCount(0);
  await expect(mo).toContainText('vergrendeld');
  await expect(mo.locator('#wo-edit-head-btn')).toHaveCount(0);
  await expect(mo.getByRole('button', { name: /bewerken: Olie/i })).toHaveCount(0);
});

test('GP-083 factureren COMPLETED: confirm met bedrag/status, landt in factuurdetail', async ({ page }) => {
  const state = baseState({ wos: [wo(9901, 'COMPLETED')] });
  await mockApi(page, state);
  const dialogs = [];
  page.on('dialog', async d => { dialogs.push(d.message()); await d.accept(); });
  await login(page);
  await openWo(page, 'WO-GP-9901');
  const btn = page.locator('#wo-invoice-btn');
  await expect(btn).toContainText('121');
  await btn.click();
  await expect.poll(() => dialogs.length).toBe(1);
  expect(dialogs[0]).toContain('WO-GP-9901');
  expect(dialogs[0]).toContain('121');
  expect(state.requests).toContainEqual(
    expect.objectContaining({ method: 'POST', path: 'invoices/from-workorder/9901' }));
  await expect(page.locator('#fd-content')).toContainText('FACT-GP-9909');
});

test('GP-080 werkregel + kop bewerken/verwijderen stuurt PUT/DELETE', async ({ page }) => {
  const state = baseState({ wos: [wo(9901, 'IN_PROGRESS')] });
  await mockApi(page, state);
  page.on('dialog', async d => { await d.accept(); });
  await login(page);
  await openWo(page, 'WO-GP-9901');
  const mo = page.locator('#mo-wo-content');

  // Werkregel bewerken: prijs 50 -> 60.
  await mo.getByRole('button', { name: /bewerken: Olie/i }).click();
  await expect(mo.locator('#wo-edit-line-form')).toBeVisible();
  await mo.locator('#wel-price').fill('60');
  await mo.locator('#wel-save-btn').click();
  await expect.poll(() => state.requests.filter(
    r => r.method === 'PUT' && r.path === 'workorder-lines/9301').length).toBe(1);
  expect(state.requests.find(r => r.path === 'workorder-lines/9301').body)
    .toMatchObject({ description: 'Olie verversen GP', quantity: 2, unit_price: 60 });

  // Kop bewerken: km uit + omschrijving.
  await mo.locator('#wo-edit-head-btn').click();
  await expect(mo.locator('#wo-edit-head-form')).toBeVisible();
  await mo.locator('#weh-km-out').fill('50100');
  await mo.locator('#weh-desc').fill('Onderhoud GP gecorrigeerd');
  await mo.locator('#weh-save-btn').click();
  await expect.poll(() => state.requests.filter(
    r => r.method === 'PUT' && r.path === 'workorders/9901').length).toBe(1);
  expect(state.requests.find(r => r.path === 'workorders/9901').body)
    .toMatchObject({ km_out: 50100, description: 'Onderhoud GP gecorrigeerd',
      customer_id: 9101, vehicle_id: 9201 });

  // Werkregel verwijderen met confirm.
  await mo.getByRole('button', { name: /Verwijderen: Olie/ }).click();
  await expect.poll(() => state.requests.filter(
    r => r.method === 'DELETE' && r.path === 'workorder-lines/9301').length).toBe(1);
});

test('GP-082 afleverchecklist: betaald+carpass+km uit groen, afleveren zet DELIVERED; 422 blijft eerlijk', async ({ page }) => {
  const inv = {
    id: 9909, invoice_number: 'FACT-GP-9909', customer_name: KLANT.name,
    payment_status: 'betaald', type: 'factuur', total_amount: '121.00',
    total: '121.00', workorder_id: 9901, paid_date: '2099-01-02',
    payment_type: 'cash',
  };
  const state = baseState({
    wos: [wo(9901, 'INVOICED', { km_out: 50100 })], invoices: [inv],
  });
  await mockApi(page, state);
  const dialogs = [];
  page.on('dialog', async d => { dialogs.push(d.message()); await d.accept(); });
  await login(page);
  await openWo(page, 'WO-GP-9901');
  const mo = page.locator('#mo-wo-content');
  await expect(mo.locator('[data-check="paid"]')).toContainText('in orde');
  await expect(mo.locator('[data-check="carpass"]')).toContainText('in orde');
  await expect(mo.locator('[data-check="kmout"]')).toContainText('in orde');
  await expect(mo.locator('[data-check="register"]')).toContainText('onbekend');
  await mo.locator('#wo-deliver-btn').click();
  await expect.poll(() => state.requests.filter(
    r => r.method === 'PUT' && r.body?.status === 'DELIVERED').length).toBe(1);
  expect(dialogs[0]).toContain('Register-ontvangst');
  await expect(mo).toContainText('afgeleverd en afgesloten');
});

test('GP-082 afleveren met server-422 toont melding en verandert status niet', async ({ page }) => {
  const state = baseState({
    wos: [wo(9901, 'COMPLETED', { km_out: 50100 })], deliverFails: true,
  });
  await mockApi(page, state);
  page.on('dialog', async d => { await d.accept(); });
  await login(page);
  await openWo(page, 'WO-GP-9901');
  const mo = page.locator('#mo-wo-content');
  await mo.locator('#wo-deliver-btn').click();
  await expect(mo.locator('#wo-delivery-msg')).toContainText('Onbekende status: DELIVERED');
  await expect(mo.locator('#wo-deliver-btn')).toBeVisible();
});

test('GP-080 betaling terugdraaien met waarschuwing + reden', async ({ page }) => {
  const inv = {
    id: 9909, invoice_number: 'FACT-GP-9909', customer_name: KLANT.name,
    payment_status: 'betaald', type: 'factuur', subtotal: '100.00',
    vat_amount: '21.00', total: '121.00', total_amount: '121.00',
    issue_date: '2099-01-01', due_date: '2099-01-31',
    paid_date: '2099-01-02', payment_type: 'cash',
  };
  const state = baseState({ invoices: [inv] });
  await mockApi(page, state);
  const dialogs = [];
  page.on('dialog', async d => {
    dialogs.push(d.message());
    if (d.type() === 'prompt') await d.accept('Verkeerd betaalmiddel');
    else await d.accept();
  });
  await login(page);
  await nav(page, 'Facturatie', 'facturatie');
  await page.locator('#fact-tbody tr', { hasText: 'FACT-GP-9909' }).click();
  const fd = page.locator('#fd-content');
  await expect(fd.locator('#fd-reverse-payment')).toBeVisible();
  await fd.locator('#fd-reverse-payment').click();
  await expect.poll(() => state.requests.filter(
    r => r.path === 'invoices/9909/reverse-payment').length).toBe(1);
  expect(dialogs[0]).toContain('terugdraaien');
  expect(dialogs[0]).toContain('121');
  expect(state.requests.find(r => r.path === 'invoices/9909/reverse-payment').body)
    .toEqual({ reason: 'Verkeerd betaalmiddel' });
});

test('GP-081 intake: inline nieuwe klant behoudt plaat, daarna vervolgactie werkorder', async ({ page }) => {
  const state = baseState({});
  await mockApi(page, state);
  await login(page);
  await nav(page, 'Voertuigen', 'voertuigen');
  await page.getByRole('button', { name: '+ Voertuig' }).click();
  await expect(page.locator('#mo-new-vt')).toBeVisible();
  await page.locator('#nvt-kenteken').fill('2-GP-081');
  await page.locator('#nvt-new-klant-btn').click();
  await expect(page.locator('#nvt-inline-klant')).toBeVisible();
  await page.locator('#nvt-new-naam').fill('Nieuwe Klant GP');
  await page.locator('#nvt-inline-save').click();
  // Plaat behouden + klant geselecteerd.
  await expect(page.locator('#nvt-kenteken')).toHaveValue('2-GP-081');
  await expect(page.locator('#nvt-klant')).toHaveValue('9102');
  await expect(page.locator('#nvt-err')).toContainText('2-GP-081');
  // Voertuig opslaan -> vervolgacties.
  await page.locator('#nvt-merk').fill('Test');
  await page.locator('#nvt-btn').click();
  await expect(page.locator('#nvt-next')).toContainText('opgeslagen');
  expect(state.requests).toContainEqual(expect.objectContaining({
    method: 'POST', path: 'vehicles',
    body: expect.objectContaining({ customer_id: 9102, license_plate: '2-GP-081' }),
  }));
  await page.locator('#nvt-next').getByRole('button', { name: /Werkorder starten/ }).click();
  await expect(page.locator('#mo-new-wo')).toBeVisible();
  await expect(page.locator('#nwo-klant')).toHaveValue('9102');
  await expect(page.locator('#nwo-voertuig')).toHaveValue('9202');
});

test('GP-080 voertuig bewerken vanuit detail + mobiel 390px geen overflow in WO-detail', async ({ page }) => {
  const state = baseState({ wos: [wo(9901, 'COMPLETED')] });
  await mockApi(page, state);
  page.on('dialog', async d => { await d.accept(); });
  await login(page);
  await nav(page, 'Voertuigen', 'voertuigen');
  await page.locator('#vt-tbody tr', { hasText: '1-GP-080' }).click();
  const mo = page.locator('#mo-wo-content');
  await mo.locator('#vt-edit-btn').click();
  await expect(mo.locator('#vt-edit-form')).toBeVisible();
  await mo.locator('#vte-model').fill('Auto Gecorrigeerd');
  await mo.getByRole('button', { name: 'Opslaan' }).click();
  await expect.poll(() => state.requests.filter(
    r => r.method === 'PUT' && r.path === 'vehicles/9201').length).toBe(1);
  expect(state.requests.find(r => r.path === 'vehicles/9201').body)
    .toMatchObject({ model: 'Auto Gecorrigeerd', license_plate: '1-GP-080' });

  await mo.getByRole('button', { name: 'Sluiten' }).first().click();
  await page.setViewportSize({ width: 390, height: 844 });
  await openWo(page, 'WO-GP-9901');
  await expect(mo.locator('#wo-delivery')).toBeVisible();
  const overflow = await page.evaluate(() =>
    document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(0);
});
