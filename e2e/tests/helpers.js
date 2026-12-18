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

// ── Cleanup van testdata ──────────────────────────────────────────
// De flows maken echte records aan; zonder cleanup vervuilt elke
// lokale run de dev/demo-seed (CI heeft een verse DB, lokaal niet).
// Strategie per record: eerst DELETE proberen (zodra de backend die
// endpoints aanbiedt is dit echte cleanup), anders soft-annuleren /
// deactiveren zodat het record uit de actieve lijsten verdwijnt.
// Cleanup-fouten falen de suite niet, maar worden wel gelogd.

const created = { customers: [], workorders: [], invoices: [], planning: [] };

export function trackCreated(kind, id) {
  if (id && !created[kind].includes(id)) created[kind].push(id);
}

async function apiToken(baseURL) {
  const r = await fetch(`${baseURL}/api/v1/auth/login`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: 'admin@garagepro.local', password: 'demo1234' }),
  });
  const j = await r.json().catch(() => null);
  return j?.data?.token || null;
}

async function apiCall(baseURL, token, method, path, body) {
  try {
    const r = await fetch(`${baseURL}/api/v1/${path}`, {
      method,
      headers: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const j = await r.json().catch(() => null);
    return { status: r.status, ok: r.ok && j?.success !== false, json: j };
  } catch (e) {
    return { status: 0, ok: false, json: null, error: e };
  }
}

function itemsOf(json) {
  const d = json?.data ?? json;
  if (Array.isArray(d)) return d;
  if (Array.isArray(d?.items)) return d.items;
  if (Array.isArray(d?.data)) return d.data;
  return [];
}

/** Ids van een endpoint (voor before/after-diff in flows). */
export async function apiIds(page, endpoint) {
  return page.evaluate(async (ep) => {
    const token = localStorage.getItem('auth_token');
    const r = await fetch(`/api/v1/${ep}?per_page=100`, {
      headers: { Authorization: `Bearer ${token}` },
    });
    const j = await r.json().catch(() => null);
    const d = j?.data ?? j;
    const items = Array.isArray(d) ? d : (d?.items || d?.data || []);
    return items.map(x => x.id).filter(Boolean);
  }, endpoint);
}

const SOFT_CLEANUP = {
  customers: id => [['PUT', `customers/${id}`, { is_active: 0 }]],
  // Canonieke EN-code eerst (die stuurt de UI ook), NL als fallback.
  workorders: id => [
    ['PUT', `workorders/${id}`, { status: 'CANCELLED' }],
    ['PUT', `workorders/${id}`, { status: 'GEANNULEERD' }],
  ],
  invoices: id => [['PUT', `invoices/${id}`, { payment_status: 'geannuleerd' }]],
  planning: null, // DELETE bestaat voor planning (zie deletePlanItem)
};

export async function cleanupCreated(stamp) {
  const baseURL = process.env.E2E_BASE_URL || 'http://127.0.0.1:8099';
  const token = await apiToken(baseURL);
  if (!token) {
    console.warn('[e2e cleanup] geen token — testdata blijft staan');
    return;
  }
  // Vangnet: records van deze run ook op stamp zoeken, voor als een
  // test halverwege faalde vóór trackCreated.
  const searches = [
    ['customers', c => JSON.stringify(c).includes(stamp)],
    ['workorders', w => JSON.stringify(w).includes(stamp)],
    ['planning', p => JSON.stringify(p).includes(stamp)],
  ];
  for (const [kind, match] of searches) {
    const r = await apiCall(baseURL, token, 'GET', `${kind}?per_page=100`);
    itemsOf(r.json).filter(match).forEach(x => trackCreated(kind, x.id));
  }
  for (const [kind, ids] of Object.entries(created)) {
    for (const id of ids) {
      const del = await apiCall(baseURL, token, 'DELETE', `${kind}/${id}`);
      if (del.ok) continue;
      const attempts = SOFT_CLEANUP[kind]?.(id);
      if (!attempts) {
        console.warn(`[e2e cleanup] DELETE ${kind}/${id} -> ${del.status}, geen fallback`);
        continue;
      }
      let done = false;
      for (const [method, path, body] of attempts) {
        const r = await apiCall(baseURL, token, method, path, body);
        if (r.ok) { done = true; break; }
      }
      if (!done) {
        console.warn(`[e2e cleanup] ${kind}/${id}: DELETE ${del.status}, soft-cleanup mislukt`);
      }
    }
  }
}
