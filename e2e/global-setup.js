import { chromium } from '@playwright/test';

export default async function globalSetup() {
  const baseURL = process.env.E2E_BASE_URL || 'http://127.0.0.1:8099';
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.goto(`${baseURL}/app/`);
  await page.locator('#login-user').fill('admin@garagepro.local');
  await page.locator('#login-pass').fill('demo1234');
  await page.getByRole('button', { name: 'Aanmelden' }).click();
  await page.locator('#login-overlay').waitFor({ state: 'hidden', timeout: 30_000 });
  await page.waitForFunction(() => localStorage.getItem('auth_token'), null, { timeout: 30_000 });
  await page.context().storageState({ path: 'auth.json' });
  await browser.close();
}
