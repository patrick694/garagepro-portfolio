import { test, expect } from '@playwright/test';
import { login, nav } from './helpers.js';

// Hardcore frontend: negatieve tests. Geen testdata aanmaken;
// alles is injectie/mock en moet worden geweigerd of geneutraliseerd.

test('string-id gadget: hover/mousedown/input triggert geen destructieve actie', async ({ page }) => {
  await login(page);
  const stillLoggedIn = await page.evaluate(() => {
    const mk = (ev, action) => {
      const el = document.createElement('div');
      el.textContent = 'x';
      el.setAttribute(`data-action-${ev}`, action);
      el.setAttribute(`data-args-${ev}`, '[]');
      document.body.appendChild(el);
      el.dispatchEvent(new MouseEvent(ev, { bubbles: true }));
      el.remove();
    };
    // Geïnjecteerde markup mag via hover nooit uitloggen/verwijderen.
    mk('mouseover', 'doLogout');
    mk('mousedown', 'doLogout');
    mk('mouseover', 'deletePlanItem');
    const inp = document.createElement('input');
    inp.setAttribute('data-action-input', 'doLogout');
    inp.setAttribute('data-args-input', '[]');
    document.body.appendChild(inp);
    inp.dispatchEvent(new Event('input', { bubbles: true }));
    inp.remove();
    // Disabled/aria-disabled wordt ook op niet-knoppen gerespecteerd.
    const dis = document.createElement('div');
    dis.setAttribute('aria-disabled', 'true');
    dis.setAttribute('data-action-click', 'doLogout');
    dis.setAttribute('data-args-click', '[]');
    document.body.appendChild(dis);
    dis.click();
    dis.remove();
    return !!localStorage.getItem('auth_token');
  });
  expect(stillLoggedIn).toBe(true);
  await expect(page.locator('#dashboard')).toBeVisible();
});

test('gepoisonde timer-state: geen HTML-injectie, geen NaN', async ({ page }) => {
  await login(page);
  await page.evaluate(() => {
    const token = localStorage.getItem('auth_token');
    const payload = JSON.parse(atob(token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/')));
    const key = `gp_timer_sw:${payload.user_id}`;
    localStorage.setItem(key, JSON.stringify({
      running: false, paused: true,
      dayStart: Date.now(), startTime: Date.now() - 3600_000,
      pausedAt: Date.now(), pausedTotal: 0,
      empId: '1', empName: '<img src=x onerror=alert(1)>',
      woId: '', nr: 1, desc: '<script>alert(1)</script>',
      pauseLog: [
        { from: '<img src=x onerror=alert(1)>', to: '12:00', mins: 'x' },
        { from: '10:00', to: '10:15', mins: 99999 },
      ],
    }));
  });
  await page.reload();
  await expect(page.locator('#dashboard')).toBeVisible();
  await nav(page, 'Tijdregistratie', 'tijdregistratie');
  const injected = await page.evaluate(() => ({
    imgs: document.querySelectorAll('#sw-pause-log img, #sw-pause-log script').length,
    text: document.getElementById('sw-pause-log')?.textContent || '',
    display: document.getElementById('sw-display')?.textContent || '',
  }));
  expect(injected.imgs).toBe(0);
  expect(injected.text).not.toContain('<img');
  expect(injected.display).not.toContain('NaN');
  await page.evaluate(() => {
    Object.keys(localStorage)
      .filter(k => k.startsWith('gp_timer_'))
      .forEach(k => localStorage.removeItem(k));
    window.dispatchEvent(new Event('gp:logout'));
  });
});

test('externe URL krijgt geen Authorization-header', async ({ page }) => {
  await login(page);
  // CSP connect-src 'self' blokkeert echte externe fetches al;
  // met een fetch-stub bewijzen we dat apiFetchRaw zelf ook de
  // Authorization-header stript voor externe origins.
  const seen = await page.evaluate(async () => {
    const orig = window.fetch;
    let captured = null;
    window.fetch = (url, opts) => {
      captured = { url: String(url), headers: opts?.headers || {},
        credentials: opts?.credentials };
      return Promise.resolve(new Response('ok', { status: 200 }));
    };
    try {
      await window.apiFetchRaw('https://example.invalid/x', {
        headers: { Authorization: 'Bearer moet-weg' },
      });
    } finally {
      window.fetch = orig;
    }
    return captured;
  });
  expect(seen.url).toContain('example.invalid');
  expect(seen.headers.Authorization).toBeUndefined();
  expect(seen.headers.authorization).toBeUndefined();
  expect(seen.credentials).toBe('omit');
});

test('demo-blokkade centraal: geen request bij verboden actie', async ({ page }) => {
  await page.route('**/api/v1/health/ping', async route => {
    const res = await route.fetch();
    const json = await res.json().catch(() => ({}));
    json.data = { ...(json.data || {}), demo_mode: true };
    return route.fulfill({ response: res, json });
  });
  await page.route('**/api/v1/settings', async route => {
    if (route.request().method() !== 'GET') return route.continue();
    const res = await route.fetch();
    const json = await res.json().catch(() => ({}));
    json.data = { ...(json.data || {}), demo_mode: true };
    return route.fulfill({ response: res, json });
  });
  let revokeRequests = 0;
  await page.route('**/payment-link**', route => {
    revokeRequests++;
    return route.fulfill({ status: 200, contentType: 'application/json', body: '{}' });
  });
  await login(page);
  await expect(page.locator('#gp-demo-banner')).toBeVisible({ timeout: 15_000 });
  await page.evaluate(() => {
    const btn = document.createElement('button');
    btn.textContent = 'intrekken';
    btn.setAttribute('data-action-click', 'revokePaymentLink');
    btn.setAttribute('data-args-click', '[1]');
    document.body.appendChild(btn);
    btn.click();
    btn.remove();
  });
  await page.waitForTimeout(500);
  expect(revokeRequests).toBe(0);
});

test('logout laat formulieren en gerenderde data leeg', async ({ page }) => {
  await login(page);
  await nav(page, 'Klanten', 'klanten');
  await page.evaluate(() => {
    const pw = document.createElement('input');
    pw.type = 'password';
    pw.id = 'test-secret-pw';
    pw.value = 'geheim-wachtwoord';
    document.body.appendChild(pw);
  });
  await page.evaluate(() => window.doLogout());
  await expect(page.locator('#login-overlay')).toBeVisible();
  const rest = await page.evaluate(() => ({
    pw: document.getElementById('test-secret-pw')?.value,
    klanten: document.getElementById('klanten-list')?.textContent.trim(),
    kpi: document.getElementById('kpi-klanten')?.textContent.trim(),
    token: localStorage.getItem('auth_token'),
    timers: Object.keys(localStorage).filter(k => k.startsWith('gp_timer_')).length,
  }));
  expect(rest.pw).toBe('');
  expect(rest.klanten || '').not.toContain('@');
  expect(rest.kpi).toBe('');
  expect(rest.token).toBeNull();
  expect(rest.timers).toBe(0);
});

test('rol-nav: monteur ziet geen facturatie/statistieken, wel werkorders', async ({ page }) => {
  // JWT met rol monteur + API gemockt: frontend mag geen
  // facturatie/statistieken tonen of collecties laden.
  const b64 = obj => Buffer.from(JSON.stringify(obj)).toString('base64url');
  const fakeJwt = `${b64({ alg: 'none' })}.${b64({
    user_id: 99, role: 'monteur', name: 'Test Monteur',
    exp: Math.floor(Date.now() / 1000) + 3600,
  })}.sig`;
  const requested = [];
  await page.route('**/api/v1/**', route => {
    const path = new URL(route.request().url()).pathname;
    requested.push(path);
    const data = path.endsWith('/health/ping')
      ? { status: 'ok', demo_mode: false }
      : path.endsWith('/auth/me')
        ? { user: { id: 99, name: 'Test Monteur', role: 'monteur' } }
        : [];
    return route.fulfill({
      status: 200, contentType: 'application/json',
      body: JSON.stringify({ success: true, data }),
    });
  });
  await page.addInitScript(token => {
    localStorage.setItem('auth_token', token);
    localStorage.setItem('refresh_token', 'test-refresh');
  }, fakeJwt);
  await page.goto('/app/');
  await expect(page.locator('#nav')).toBeVisible();
  await page.waitForTimeout(800);
  const navState = await page.evaluate(() => {
    const items = [...document.querySelectorAll('#nav .nav-item')];
    const byPage = page => items.find(el =>
      (el.getAttribute('data-args-click') || '').includes(`"${page}"`));
    return {
      facturatie: byPage('facturatie')?.style.display,
      statistieken: byPage('statistieken')?.style.display,
      werkorders: byPage('werkorders')?.style.display,
    };
  });
  expect(navState.facturatie).toBe('none');
  expect(navState.statistieken).toBe('none');
  expect(navState.werkorders).not.toBe('none');
  expect(requested.some(p => p.includes('/invoices'))).toBe(false);
  expect(requested.some(p => p.includes('/reports'))).toBe(false);
});

test('betaallink-normalisatie: alleen same-origin fragment', async ({ page }) => {
  await login(page);
  const out = await page.evaluate(() => [
    window.normalizePaymentUrl({ url: '/betaal#token=abc123' }),
    window.normalizePaymentUrl({ url: '/betaal/abc123' }),
    window.normalizePaymentUrl({ url: 'https://evil.example/betaal#token=abc123' }),
    window.normalizePaymentUrl({ url: 'javascript:alert(1)' }),
  ]);
  expect(out[0]).toContain('/app/payment.html#token=abc123');
  expect(out[1]).toContain('/app/payment.html#token=abc123');
  expect(out[2]).toBe('');
  expect(out[3]).toBe('');
});
