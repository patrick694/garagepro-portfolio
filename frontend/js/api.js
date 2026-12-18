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
  if (typeof payload.error === 'string' && payload.error.trim()) return payload.error;
  if (payload.error && typeof payload.error.message === 'string' && payload.error.message.trim()) return payload.error.message;
  if (typeof payload.message === 'string' && payload.message.trim()) return payload.message;
  return fallback;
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

export async function fetchAll(endpoint) {
  const first = await apiFetchMeta(endpoint, '?per_page=100&page=1');
  if (!first?.data) return { data: { items: [] } };
  const items0 = first.data.items || first.data.data || [];
  const total = first.data.total ?? items0.length;
  const pages = Math.ceil(total / 100);
  if (pages <= 1) return { data: { items: items0, total } };
  const rest = await Promise.all(
    Array.from({ length: pages - 1 }, (_, i) =>
      apiFetchMeta(endpoint, `?per_page=100&page=${i + 2}`))
  );
  const all = [...items0];
  rest.forEach(r => { const it = r?.data?.items || r?.data?.data; if (it) all.push(...it); });
  return { data: { items: all, total } };
}

export async function fetchAllVehicles() {
  const first = await apiFetchMeta('vehicles', '?per_page=100&page=1');
  if (!first?.data) return [];
  const total = first.data.total || 0;
  const pages = Math.ceil(total / 100);
  if (pages <= 1) return first.data.items || [];
  const rest = await Promise.all(
    Array.from({ length: pages - 1 }, (_, i) =>
      apiFetchMeta('vehicles', `?per_page=100&page=${i + 2}`)
    )
  );
  const all = [...(first.data.items || [])];
  rest.forEach(r => { if (r?.data?.items) all.push(...r.data.items); });
  return all;
}

// ── Register globals for inline onclick handlers ──
window.apiFetch = apiFetch;
window.apiFetchRaw = apiFetchRaw;
window.apiFetchMeta = apiFetchMeta;
window.apiErrorMessage = apiErrorMessage;
window.buildApiUrl = buildApiUrl;
