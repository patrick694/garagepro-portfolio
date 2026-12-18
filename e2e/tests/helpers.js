import { test, expect } from '@playwright/test';

export async function login(page) {
  await page.goto('/app/');
  await expect(page.locator('#dashboard')).toBeVisible();
  await expect(page.locator('#kpi-klanten')).not.toHaveText('', { timeout: 15_000 });
}

export async function nav(page, label, sectionId) {
  await page.locator('.nav-item', { hasText: label }).first().click();
  await expect(page.locator(`#${sectionId}`)).toBeVisible();
}
