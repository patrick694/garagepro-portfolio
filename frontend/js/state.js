/**
 * GaragePro — Shared Application State
 * Central store for all application data and global variables.
 *
 * @module state
 */

export const API = '/api/v1';

/** @type {string|null} JWT token */
export let token = localStorage.getItem('auth_token');

/** @type {string|null} Refresh token (rotatie) */
export let refreshToken = localStorage.getItem('refresh_token');

/** @type {Object} Global data store for module data */
export const DATA = {};

/** @type {Array} Work orders */
export let allWO = [];

/** @type {Array} Customers */
export let allKlanten = [];

/** @type {Array} Invoices */
export let allFacturen = [];

/** @type {Array} Suppliers */
export let allLeveranciers = [];

/** @type {Array} Purchase orders */
export let allBestellingen = [];

// ── Setters (needed because ES module exports are live bindings) ──

export function setToken(val) { token = val; }

/** JWT-payload (alleen voor UI-rol/nav; server blijft leidend). */
export function jwtPayload() {
  if (!token) return {};
  try {
    const b64 = token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
    const bytes = Uint8Array.from(
      atob(b64.padEnd(Math.ceil(b64.length / 4) * 4, '=')),
      c => c.charCodeAt(0));
    return JSON.parse(new TextDecoder().decode(bytes)) || {};
  } catch (_) { return {}; }
}
export function currentRole() {
  const role = jwtPayload().role;
  return typeof role === 'string' ? role : '';
}
export function currentUserId() {
  const p = jwtPayload();
  const id = Number(p.user_id ?? p.sub ?? p.id);
  return Number.isFinite(id) && id > 0 ? id : null;
}
export function setRefreshToken(val) { refreshToken = val; }
export function setAllWO(val) { allWO = val; }
export function setAllKlanten(val) { allKlanten = val; }
export function setAllFacturen(val) { allFacturen = val; }
export function setAllLeveranciers(val) { allLeveranciers = val; }
export function setAllBestellingen(val) { allBestellingen = val; }

// ── Uurtarief: één bron (server-instellingen > localStorage > 60) ──
// parseFloat, geen parseInt: 62.50 mag geen 62 worden. Modules lezen
// altijd via getLaborRate(), zodat een server-update direct geldt
// zonder reload (de oude per-module `let LABOR_RATE` bleef stale).
let _laborRate = parseFloat(localStorage.getItem('gp_labor_rate'));
if (!Number.isFinite(_laborRate) || _laborRate < 0) _laborRate = 60;
export function getLaborRate() { return _laborRate; }
export function setLaborRate(val) {
  const r = parseFloat(val);
  if (!Number.isFinite(r) || r < 0) return _laborRate;
  _laborRate = r;
  try { localStorage.setItem('gp_labor_rate', String(r)); } catch (_) {}
  window.LABOR_RATE = r;
  return r;
}
window.LABOR_RATE = _laborRate;
window.getLaborRate = getLaborRate;

// ── Demo-modus (tolerant contract: demo_mode boolean van de server) ──
export let demoMode = false;
export function setDemoMode(val) {
  demoMode = val === true;
  window.dispatchEvent(new CustomEvent('gp:demo-mode', { detail: { demoMode } }));
  return demoMode;
}
export function isDemoMode() { return demoMode; }
