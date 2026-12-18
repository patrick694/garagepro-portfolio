import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

test('login en dashboard laden', async ({ page }) => {
  await login(page);
  await expect(page.locator('#kpi-wo')).toBeVisible();
  await expect(page.locator('#dash-wo-tbody')).toBeVisible();
});

const modules = [
  ['Klanten', 'klanten'],
  ['Voertuigen', 'voertuigen'],
  ['Werkorders', 'werkorders'],
  ['Planning', 'planning'],
  ['Facturatie', 'facturatie'],
  ['Kasboek', 'kasboek'],
  ['Statistieken', 'statistieken'],
  ['Voorraad', 'voorraad'],
  ['Leveranciers', 'leveranciers'],
  ['Bestellingen', 'bestellingen'],
  ['Contracten', 'contracten'],
  ['Car Hotel', 'carhotel'],
  ['Instellingen', 'instellingen'],
];

test('navigatie naar alle hoofdmodules', async ({ page }) => {
  await login(page);
  for (const [label, id] of modules) {
    await nav(page, label, id);
  }
});
