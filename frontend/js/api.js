/**
 * GaragePro — API Communication Layer
 * Handles all HTTP communication with the backend REST API.
 *
 * @module api
 */

import { API, token } from './state.js';
import { doLogout, tryRefresh } from './auth.js';

// ── URL Helpers ──

export function normalizeEndpoint(endpoint = '') {
  let path = String(endpoint || '').trim();
  if (!path) return '';
  path = path.replace(/^https?:\/\/[^/]+/i, '');
  path = path.replace(/^\/+/, '');
  path = path.replace(/^garagepro\/+/, '');
  path = path.replace(/^api\/v1\/+/, '');
  return path;
}

export function buildApiUrl(endpoint = '', params = '') {
  const path = normalizeEndpoint(endpoint);
  const query = params || '';
  return path ? `${API}/${path}${query}` : `${API}${query}`;
}

export async function parseJsonSafe(response) {
  try { return await response.json(); } catch (_) { return null; }
}

export function apiErrorMessage(payload, fallback = 'Onbekende fout') {
  if (!payload) return fallback;
  let base = '';
  if (typeof payload.error === 'string' && payload.error.trim()) base = payload.error;
  else if (payload.error && typeof payload.error.message === 'string' && payload.error.message.trim()) base = payload.error.message;
  else if (typeof payload.message === 'string' && payload.message.trim()) base = payload.message;
  // Validatiedetails (error.details) meenemen: anders ziet de gebruiker
  // alleen 'Validatie mislukt' zonder welk veld fout is.
  const details = payload.error?.details ?? payload.details;
  const parts = [];
  if (Array.isArray(details)) {
    details.forEach(d => parts.push(typeof d === 'string' ? d : (d?.message || JSON.stringify(d))));
  } else if (details && typeof details === 'object') {
    Object.entries(details).forEach(([field, msgs]) => {
      (Array.isArray(msgs) ? msgs : [msgs]).forEach(m => parts.push(`${field}: ${m}`));
    });
  }
  const detailText = parts.filter(Boolean).join('; ');
  if (base && detailText && !base.includes(detailText)) return `${base} — ${detailText}`;
  return base || detailText || fallback;
}

// ── Core Fetch ──

export async function apiFetch(endpoint, params = '', method = 'GET', body = null, _retried = false) {
  try {
    const upperMethod = (method || 'GET').toUpperCase();
    const options = {
      method: upperMethod,
      headers: { 'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json' }
    };
    if (body !== null && upperMethod !== 'GET' && upperMethod !== 'HEAD') {
      options.body = JSON.stringify(body);
    }

    const r = await fetch(buildApiUrl(endpoint, params), options);
    const j = await parseJsonSafe(r);

    if (r.status === 401) {
      if (!_retried && await tryRefresh()) {
        return apiFetch(endpoint, params, method, body, true);
      }
      doLogout(); return null;
    }
    if (!r.ok) {
      return {
        success: false,
        status: r.status,
        error: j?.error || { message: j?.message || `HTTP ${r.status}` },
        data: j?.data ?? null
      };
    }

    if (upperMethod === 'GET') return j?.data ?? j ?? [];
    return j ?? { success: true, data: null };
  } catch (e) {
    return method === 'GET' ? [] : { success: false, error: { message: e.message } };
  }
}

/**
 * Raw-response variant van apiFetch voor callers die zelf de Response
 * nodig hebben (blob-downloads, eigen foutafhandeling). Zelfde
 * refresh-flow: bij 401 één keer token vernieuwen en opnieuw proberen
 * met het verse token; lukt dat niet, dan uitloggen. De Authorization-
 * header wordt altijd vers gezet, zodat een retry nooit het verlopen
 * token van de caller hergebruikt.
 */
export async function apiFetchRaw(url, options = {}, _retried = false) {
  const headers = { ...(options.headers || {}) };
  if (token) headers['Authorization'] = `Bearer ${token}`;
  const r = await fetch(url, { ...options, headers });
  if (r.status === 401) {
    if (!_retried && await tryRefresh()) {
      return apiFetchRaw(url, options, true);
    }
    doLogout();
  }
  return r;
}

export async function apiFetchMeta(endpoint, params = '', _retried = false) {
  try {
    const r = await fetch(buildApiUrl(endpoint, params), {
      headers: { 'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json' }
    });
    if (r.status === 401) {
      if (!_retried && await tryRefresh()) return apiFetchMeta(endpoint, params, true);
      doLogout(); return { data: [], meta: {} };
    }
    const j = await parseJsonSafe(r);
    return j;
  } catch (e) { return { data: [], meta: {} }; }
}

function extractItems(resp) {
  const d = resp?.data ?? resp;
  if (Array.isArray(d)) return d;
  if (Array.isArray(d?.items)) return d.items;
  if (Array.isArray(d?.data)) return d.data;
  return [];
}

function extractTotal(resp, fallback) {
  const d = resp?.data ?? resp;
  const total = d?.total ?? resp?.meta?.total ?? d?.meta?.total;
  return Number.isFinite(Number(total)) && total !== undefined && total !== null
    ? Number(total) : fallback;
}

/**
 * Haal alle pagina's op, ongeacht de response-shape ({items,total},
 * kale array, {data:[...]}). Zonder total: doorpagineren zolang een
 * volle pagina terugkomt, zodat >100 rijen nooit stil afgekapt worden.
 */
export async function fetchAll(endpoint) {
  const perPage = 100;
  const first = await apiFetchMeta(endpoint, `?per_page=${perPage}&page=1`);
  const items0 = extractItems(first);
  const total = extractTotal(first, null);
  if (total !== null) {
    const pages = Math.ceil(total / perPage);
    if (pages <= 1) return { data: { items: items0, total } };
    const rest = await Promise.all(
      Array.from({ length: pages - 1 }, (_, i) =>
        apiFetchMeta(endpoint, `?per_page=${perPage}&page=${i + 2}`))
    );
    const all = [...items0];
    rest.forEach(r => all.push(...extractItems(r)));
    return { data: { items: all, total } };
  }
  const all = [...items0];
  let page = 2;
  while (all.length >= (page - 1) * perPage && items0.length === perPage && page <= 50) {
    const resp = await apiFetchMeta(endpoint, `?per_page=${perPage}&page=${page}`);
    const items = extractItems(resp);
    all.push(...items);
    if (items.length < perPage) break;
    page++;
  }
  return { data: { items: all, total: all.length } };
}

export async function fetchAllVehicles() {
  const resp = await fetchAll('vehicles');
  return resp.data.items;
}

// ── Register globals for inline onclick handlers ──
window.apiFetch = apiFetch;
window.apiFetchRaw = apiFetchRaw;
window.apiFetchMeta = apiFetchMeta;
window.apiErrorMessage = apiErrorMessage;
window.buildApiUrl = buildApiUrl;
