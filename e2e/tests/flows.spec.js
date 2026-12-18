import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

const stamp = Date.now().toString().slice(-6);
const klantNaam = `E2E Bedrijf ${stamp} BV`;

test('klant (bedrijf) aanmaken', async ({ page }) => {
  await login(page);
  await nav(page, 'Klanten', 'klanten');
  await page.getByRole('button', { name: '+ Nieuwe Klant' }).click();
  await expect(page.locator('#mo-new-klant')).toBeVisible();
  await page.locator('#nkl-type').selectOption('zakelijk');
  await page.locator('#nkl-naam').fill(klantNaam);
  await page.locator('#nkl-bedrijf').fill(klantNaam);
  await page.locator('#nkl-email').fill(`e2e${stamp}@example.be`);
  await page.getByRole('button', { name: 'Klant aanmaken' }).click();
  await expect(page.locator('#mo-new-klant')).toBeHidden();
  await expect(page.locator('#klanten-list')).toContainText(klantNaam);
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
  await page.getByRole('button', { name: 'Werkorder aanmaken' }).click();
  await expect(page.locator('#mo-new-wo')).toBeHidden();
  await page.locator("#wo-view-btn").click();
  const row = page.locator('#werkorders tr, #werkorders .wo-card', { hasText: `E2E werkorder ${stamp}` }).first();
  await expect(row).toBeVisible({ timeout: 15_000 });
  const statusSel = row.locator('select[id^="wo-status-sel-"]');
  if (await statusSel.count()) {
    await statusSel.selectOption('IN_PROGRESS');
    await page.waitForTimeout(1000);
    await expect(statusSel).toHaveValue('IN_PROGRESS');
  }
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
  await page.getByRole('button', { name: 'Factuur aanmaken' }).click();
  await expect(page.locator('#mo-new-fact')).toBeHidden();
  await expect(page.locator('#fact-tbody')).toContainText('121');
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
  await page.getByRole('button', { name: 'Afspraak aanmaken' }).click();
  await expect(page.locator('#nplan-title')).toBeHidden();
});

test('instellingen opslaan', async ({ page }) => {
  await login(page);
  await nav(page, 'Instellingen', 'instellingen');
  const website = page.locator('#isp-website');
  await expect(website).toBeVisible({ timeout: 15_000 });
  const original = await website.inputValue();
  await website.fill('e2e.example.be');
  await page.locator('#isp-btn').click();
  await expect(page.locator('#isp-msg')).toContainText('opgeslagen', { timeout: 15_000 });
  await website.fill(original);
  await page.locator('#isp-btn').click();
  await expect(page.locator('#isp-msg')).toContainText('opgeslagen', { timeout: 15_000 });
});
