/**
 * GaragePro — API Communication Layer
 * Handles all HTTP communication with the backend REST API.
 *
 * @module api
 */

import { API, token, setDemoMode } from './state.js';
import { t } from './i18n.js';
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

// Requests mogen nooit eindeloos hangen (knop blijft dan disabled en de
// gebruiker ziet geen fout): 30s timeout, tenzij de caller zelf een
// AbortSignal meegeeft.
const API_TIMEOUT_MS = 30_000;
export function withTimeout(options = {}) {
  if (options.signal || typeof AbortSignal === 'undefined' || !AbortSignal.timeout) return options;
  return { ...options, signal: AbortSignal.timeout(API_TIMEOUT_MS) };
}

// Leesfouten (GET) worden door callers als lege lijst getoond; meld ze
// centraal zodat de UI een toast kan tonen in plaats van stil "geen data".
function notifyReadError(status) {
  try {
    window.dispatchEvent(new CustomEvent('gp:api-read-error', { detail: { status } }));
  } catch (_) { /* geen window (tests) */ }
}

export async function parseJsonSafe(response) {
  try { return await response.json(); } catch (_) { return null; }
}

/**
 * Variant voor mutatie-callers die daarna j.success/j.data lezen:
 * een niet-JSON antwoord (500-HTML, lege body) geeft {} in plaats van
 * een throw, zodat de fouttak met een nette melding loopt in plaats
 * van de catch met een ruwe "Unexpected token"-melding.
 */
export async function readJson(response) {
  return (await parseJsonSafe(response)) ?? {};
}

/**
 * Eén success-definitie voor alle mutaties: HTTP ok én geen
 * success:false in de body. Het oude `j.success || r.ok` maskeerde
 * een 200-met-success:false als gelukt (UI toonde de nieuwe status
 * terwijl de server niets had opgeslagen).
 */
export function isApiSuccess(response, payload) {
  return !!response?.ok && payload?.success !== false;
}

/** Nette NL-melding voor netwerk-/timeoutfouten; nooit e.message ruw. */
export function networkErrorMessage(e) {
  return e?.name === 'TimeoutError' || e?.name === 'AbortError'
    ? t('common.timeout')
    : t('common.networkError');
}

// Bekende foutcodes krijgen altijd een NL-melding, ongeacht de
// HTTP-status (INVALID_TRANSITION was 400 en wordt mogelijk 422:
// de UI mag van die wissel niets merken) en ongeacht de ruwe
// backendtekst (Engels, of details die niet naar de gebruiker horen).
// DEMO_MODE krijgt een vertaalde melding; de rest blijft NL (bestaand).
export function isDemoModeError(payload) {
  return (payload?.error?.code || payload?.code) === 'DEMO_MODE';
}
function noteDemoMode(payload) {
  if (isDemoModeError(payload)) setDemoMode(true);
  // Restricted must-change-sessie (alleen echte productie): de
  // backend geeft 403 PASSWORD_CHANGE_REQUIRED op alles behalve
  // auth/me + auth/change-password. auth.js toont dan het verplichte
  // wachtwoord-wijzigen-scherm in plaats van een leeg dashboard.
  if ((payload?.error?.code || payload?.code) === 'PASSWORD_CHANGE_REQUIRED') {
    try { window.dispatchEvent(new CustomEvent('gp:password-change-required')); } catch (_) {}
  }
}
const ERROR_CODE_MESSAGES = {
  INVALID_TRANSITION: 'Deze statusovergang is niet toegestaan vanuit de huidige status.',
  INVALID_JSON: 'Het verzoek kon niet worden verwerkt — probeer opnieuw.',
  AUTH_ERROR: 'Niet ingelogd of sessie verlopen — log opnieuw in.',
  UNAUTHORIZED: 'Niet ingelogd of sessie verlopen — log opnieuw in.',
  FORBIDDEN: 'Je hebt geen toegang tot deze actie.',
  NOT_FOUND: 'Het gevraagde item bestaat niet (meer).',
  CONFLICT: 'Dit conflicteert met bestaande gegevens — vernieuw de pagina en probeer opnieuw.',
  RATE_LIMITED: 'Te veel verzoeken — wacht even en probeer opnieuw.',
  TOO_MANY_REQUESTS: 'Te veel verzoeken — wacht even en probeer opnieuw.',
  PAYLOAD_TOO_LARGE: 'Het bestand of de handtekening is te groot.',
  INTERNAL_ERROR: 'Er ging iets mis op de server — probeer het zo opnieuw.',
  SERVER_ERROR: 'Er ging iets mis op de server — probeer het zo opnieuw.',
};

export function apiErrorMessage(payload, fallback = 'Onbekende fout') {
  if (!payload) return fallback;
  const code = payload.error?.code || payload.code;
  if (code === 'DEMO_MODE') return t('demo.blocked');
  if (code && ERROR_CODE_MESSAGES[code]) {
    // Alleen bij INVALID_TRANSITION zijn details voor de gebruiker
    // nuttig (bv. toegestane statussen); de rest blijft generiek.
    if (code === 'INVALID_TRANSITION') {
      const d = payload.error?.details ?? payload.details;
      const allowed = d?.allowed ?? d?.allowed_statuses ?? d?.toegestane_statussen;
      if (Array.isArray(allowed) && allowed.length) {
        return `${ERROR_CODE_MESSAGES[code]} Toegestaan: ${allowed.join(', ')}.`;
      }
    }
    return ERROR_CODE_MESSAGES[code];
  }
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
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const options = { method: upperMethod, headers };
    if (body !== null && upperMethod !== 'GET' && upperMethod !== 'HEAD') {
      options.body = JSON.stringify(body);
    }

    const r = await fetch(buildApiUrl(endpoint, params), withTimeout(options));
    const j = await parseJsonSafe(r);
    noteDemoMode(j);

    if (r.status === 401) {
      if (!_retried && await tryRefresh()) {
        return apiFetch(endpoint, params, method, body, true);
      }
      doLogout(); return null;
    }
    if (!r.ok || j?.success === false) {
      if (upperMethod === 'GET') notifyReadError(r.status);
      return {
        success: false,
        status: r.status,
        error: j?.error || { code: j?.code, message: j?.message || `HTTP ${r.status}` },
        data: j?.data ?? null
      };
    }

    if (upperMethod === 'GET') return j?.data ?? j ?? [];
    return j ?? { success: true, data: null };
  } catch (e) {
    // Geen ruwe netwerk-/timeoutmelding naar de gebruiker lekken.
    if ((method || 'GET').toUpperCase() === 'GET') { notifyReadError(0); return []; }
    return { success: false, status: 0, error: { message: networkErrorMessage(e) } };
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
export function isSameOriginUrl(url) {
  try {
    const u = new URL(String(url), window.location.origin);
    return (u.protocol === 'http:' || u.protocol === 'https:')
      && u.origin === window.location.origin;
  } catch (_) { return false; }
}

export async function apiFetchRaw(url, options = {}, _retried = false) {
  const headers = { ...(options.headers || {}) };
  // Origin-guard: het Bearer-token gaat alleen naar de eigen origin.
  // Een externe URL (bv. een foto-URL uit een API-response) krijgt
  // nooit Authorization mee — ook niet als de caller die zelf zette —
  // en een externe 401 mag geen refresh/logout triggeren.
  const sameOrigin = isSameOriginUrl(url);
  if (!sameOrigin) {
    delete headers['Authorization'];
    delete headers['authorization'];
  } else if (token) {
    headers['Authorization'] = `Bearer ${token}`;
  }
  const r = await fetch(url, withTimeout({
    ...options, headers,
    ...(sameOrigin ? {} : { credentials: 'omit', referrerPolicy: 'no-referrer' }),
  }));
  if (!sameOrigin) return r;
  if (r.status === 403) {
    // Alleen peek: body blijft leesbaar voor de caller.
    try { noteDemoMode(await r.clone().json()); } catch (_) { /* geen JSON */ }
  }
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
    const headers = { 'Content-Type': 'application/json' };
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const r = await fetch(buildApiUrl(endpoint, params), withTimeout({ headers }));
    if (r.status === 401) {
      if (!_retried && await tryRefresh()) return apiFetchMeta(endpoint, params, true);
      doLogout(); return { data: [], meta: {} };
    }
    const j = await parseJsonSafe(r);
    noteDemoMode(j);
    if (!r.ok || j?.success === false) {
      // Foutpayload niet als data doorgeven (callers renderen j.data);
      // error/message blijven beschikbaar voor apiErrorMessage().
      notifyReadError(r.status);
      return { success: false, status: r.status, data: [], meta: {},
        error: j?.error || { code: j?.code, message: j?.message || `HTTP ${r.status}` },
        message: j?.message };
    }
    return j ?? { data: [], meta: {} };
  } catch (e) { notifyReadError(0); return { data: [], meta: {} }; }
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
  // Fout expliciet doorgeven: zonder dit zag refreshData een
  // serverfout als "0 rijen" en wiste het alle geladen data.
  if (first?.success === false) {
    return { success: false, status: first.status, error: first.error,
      data: { items: [], total: 0 } };
  }
  const items0 = extractItems(first);
  const total = extractTotal(first, null);
  if (total !== null) {
    // Cap op 50 pagina's (5000 rijen): een foute/huge total mag geen
    // honderden parallelle requests afvuren.
    const pages = Math.min(Math.ceil(total / perPage), 50);
    if (pages <= 1) return { data: { items: items0, total } };
    const rest = await Promise.all(
      Array.from({ length: pages - 1 }, (_, i) =>
        apiFetchMeta(endpoint, `?per_page=${perPage}&page=${i + 2}`))
    );
    if (rest.some(r => r?.success === false)) {
      // Deels geladen is erger dan oud: caller houdt vorige data.
      return { success: false, status: rest.find(r => r?.success === false)?.status,
        data: { items: [], total: 0 } };
    }
    const all = [...items0];
    rest.forEach(r => all.push(...extractItems(r)));
    return { data: { items: all, total } };
  }
  const all = [...items0];
  let page = 2;
  while (all.length >= (page - 1) * perPage && items0.length === perPage && page <= 50) {
    const resp = await apiFetchMeta(endpoint, `?per_page=${perPage}&page=${page}`);
    if (resp?.success === false) {
      return { success: false, status: resp.status, data: { items: [], total: 0 } };
    }
    const items = extractItems(resp);
    all.push(...items);
    if (items.length < perPage) break;
    page++;
  }
  return { data: { items: all, total: all.length } };
}

export async function fetchAllVehicles() {
  const resp = await fetchAll('vehicles');
  // null = laden mislukt (caller houdt vorige voertuigen);
  // [] = echt geen voertuigen.
  return resp.success === false ? null : resp.data.items;
}

// ── Register globals for inline onclick handlers ──
window.apiFetch = apiFetch;
window.apiFetchRaw = apiFetchRaw;
window.apiFetchMeta = apiFetchMeta;
window.apiErrorMessage = apiErrorMessage;
window.isApiSuccess = isApiSuccess;
window.networkErrorMessage = networkErrorMessage;
window.buildApiUrl = buildApiUrl;
window.isSameOriginUrl = isSameOriginUrl;
