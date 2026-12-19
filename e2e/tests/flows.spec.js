import { test, expect } from '@playwright/test';
import { login, nav, apiIds, trackCreated, cleanupCreated } from './helpers.js';

const stamp = Date.now().toString().slice(-6);
const klantNaam = `E2E Bedrijf ${stamp} BV`;

// Testdata van deze run opruimen (zie helpers.cleanupCreated),
// ook als een test halverwege faalt.
test.afterAll(async () => { await cleanupCreated(stamp); });

test('klant (bedrijf) aanmaken', async ({ page }) => {
  await login(page);
  await nav(page, 'Klanten', 'klanten');
  await page.getByRole('button', { name: '+ Nieuwe Klant' }).click();
  await expect(page.locator('#mo-new-klant')).toBeVisible();
  await page.locator('#nkl-type').selectOption('zakelijk');
  await page.locator('#nkl-naam').fill(klantNaam);
  await page.locator('#nkl-bedrijf').fill(klantNaam);
  await page.locator('#nkl-email').fill(`e2e${stamp}@example.be`);
  const before = await apiIds(page, 'customers');
  await page.getByRole('button', { name: 'Klant aanmaken' }).click();
  // GP-081: succes + vervolgacties; sluiten via het vervolgpaneel.
  await expect(page.locator('#nkl-next')).toContainText('opgeslagen');
  await page.locator('#nkl-next').getByRole('button', { name: 'Sluiten' }).click();
  await expect(page.locator('#mo-new-klant')).toBeHidden();
  await expect(page.locator('#klanten-list')).toContainText(klantNaam);
  (await apiIds(page, 'customers')).filter(id => !before.includes(id))
    .forEach(id => trackCreated('customers', id));
});

test('werkorder aanmaken en status wijzigen', async ({ page }) => {
  await login(page);
  await nav(page, 'Werkorders', 'werkorders');
  await page.locator('#werkorders').getByRole('button', { name: '+ Nieuwe Werkorder' }).click();
  await expect(page.locator('#mo-new-wo')).toBeVisible();
  const klantSelect = page.locator('#nwo-klant');
  await expect(klantSelect.locator('option')).not.toHaveCount(1);
  const vt = page.locator('#nwo-voertuig');
  const klantValues = await klantSelect.locator('option').evaluateAll(opts => opts.map(o => o.value).filter(Boolean));
  let voertuigGekozen = false;
  for (const value of klantValues) {
    await klantSelect.selectOption(value);
    await page.waitForTimeout(700);
    const vtValues = await vt.locator('option').evaluateAll(opts => opts.map(o => o.value).filter(Boolean));
    if (vtValues.length) { await vt.selectOption(vtValues[0]); voertuigGekozen = true; break; }
  }
  expect(voertuigGekozen).toBeTruthy();
  await page.locator('#nwo-desc').fill(`E2E werkorder ${stamp}`);
  const before = await apiIds(page, 'workorders');
  await page.getByRole('button', { name: 'Werkorder aanmaken' }).click();
  await expect(page.locator('#mo-new-wo')).toBeHidden();
  await page.locator("#wo-view-btn").click();
  (await apiIds(page, 'workorders')).filter(id => !before.includes(id))
    .forEach(id => trackCreated('workorders', id));
  const row = page.locator('#wo-list tr', { hasText: `E2E werkorder ${stamp}` }).first();
  await expect(row).toBeVisible({ timeout: 15_000 });
  // Statusselect zit in de detailmodal, niet in de rij: open de WO.
  // (saveNewWO opent de modal zelf al; alleen klikken als hij dicht is.)
  if (!(await page.locator('#mo-wo').isVisible())) await row.click();
  const statusSel = page.locator('select[id^="wo-status-sel-"]');
  await expect(statusSel).toBeVisible({ timeout: 15_000 });
  // Statussprong OPEN -> IN_PROGRESS vraagt bevestiging (confirm).
  page.on('dialog', d => d.accept());
  await statusSel.selectOption('IN_PROGRESS');
  await expect(statusSel).toHaveValue('IN_PROGRESS');
  await page.waitForTimeout(1000);
  await expect(statusSel).toHaveValue('IN_PROGRESS');
});

test('handmatige factuur aanmaken', async ({ page }) => {
  await login(page);
  await nav(page, 'Facturatie', 'facturatie');
  await page.getByRole('button', { name: '+ Nieuwe Factuur' }).click();
  await expect(page.locator('#mo-new-fact')).toBeVisible();
  const klantSelect = page.locator('#nfact-klant');
  await expect(klantSelect.locator('option')).not.toHaveCount(1);
  const value = await klantSelect.locator('option').nth(1).getAttribute('value');
  await klantSelect.selectOption(value);
  await page.locator('#nfact-excl').fill('100');
  await page.locator('#nfact-btw').fill('21');
  const before = await apiIds(page, 'invoices');
  await page.getByRole('button', { name: 'Factuur aanmaken' }).click();
  await expect(page.locator('#mo-new-fact')).toBeHidden();
  await expect(page.locator('#fact-tbody')).toContainText('121');
  (await apiIds(page, 'invoices')).filter(id => !before.includes(id))
    .forEach(id => trackCreated('invoices', id));
});

test('planning afspraak aanmaken', async ({ page }) => {
  await login(page);
  await nav(page, 'Planning', 'planning');
  await page.getByRole('button', { name: '+ Afspraak' }).click();
  await expect(page.locator('#nplan-title')).toBeVisible();
  await page.locator('#nplan-title').fill(`E2E afspraak ${stamp}`);
  const emp = page.locator('#nplan-emp');
  await expect(emp.locator('option')).not.toHaveCount(1);
  const value = await emp.locator('option').nth(1).getAttribute('value');
  await emp.selectOption(value);
  const datum = new Date(Date.now() + (1 + Math.floor(Math.random()*20)) * 86400000).toISOString().slice(0, 10);
  await page.locator('#nplan-datum').fill(datum);
  await page.locator('#nplan-start').fill('10:00');
  await page.locator('#nplan-eind').fill('11:00');
  const before = await apiIds(page, 'planning');
  await page.getByRole('button', { name: 'Afspraak aanmaken' }).click();
  await expect(page.locator('#nplan-title')).toBeHidden();
  (await apiIds(page, 'planning')).filter(id => !before.includes(id))
    .forEach(id => trackCreated('planning', id));
});

test('instellingen opslaan', async ({ page }) => {
  await login(page);
  await nav(page, 'Instellingen', 'instellingen');
  const website = page.locator('#isp-website');
  await expect(website).toBeVisible({ timeout: 15_000 });
  const original = await website.inputValue();
  try {
    await website.fill('e2e.example.be');
    await page.locator('#isp-btn').click();
    await expect(page.locator('#isp-msg')).toContainText('opgeslagen', { timeout: 15_000 });
  } finally {
    // Altijd herstellen, ook als de assert hierboven faalt.
    await website.fill(original);
    await page.locator('#isp-btn').click();
    await expect(page.locator('#isp-msg')).toContainText('opgeslagen', { timeout: 15_000 });
  }
});
