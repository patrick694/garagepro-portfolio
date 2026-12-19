/**
 * GaragePro — Utility Functions & Constants
 * Formatters, badge generators, status mappings.
 *
 * @module utils
 */

import { t } from './i18n.js';
import { currentUserId } from './state.js';

// ── Validation ──

export function isValidEmailAddress(value) {
  if (!value) return false;
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim());
}

// ── Formatters ──

export function esc(s) {
  // Ook enkele aanhalingstekens escapen: esc() wordt in attributen met
  // enkele quotes gebruikt (data-args-*=, title=) en mag daar niet uit
  // kunnen breken. 0 blijft zichtbaar (String(0 || '') was leeg).
  return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

/**
 * Veilige CSV-cel: quote altijd, verdubbel quotes en neutraliseer
 * spreadsheet-formules (cel die met = + - @ of tab/CR begint wordt door
 * Excel/Sheets als formule uitgevoerd — CSV-injectie via bv. een
 * omschrijving die een klant/leverancier heeft aangeleverd).
 */
export function csvCell(v) {
  let s = String(v ?? '');
  // Ook na trimmen en met pipe-prefix: '  =2+5' en '|=2+5' worden
  // door sommige spreadsheet-apps alsnog als formule gelezen.
  const probe = s.replace(/^[\s|]+/, '');
  if (/^[=+\-@\t\r]/.test(probe)) s = "'" + s;
  return '"' + s.replace(/"/g, '""') + '"';
}

/** Lokale datum als YYYY-MM-DD (geen UTC-verschuiving rond middernacht). */
export function todayISO(date = new Date()) {
  const d = date instanceof Date ? date : new Date(date);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
/** Afkap-melding zoals klanten: alleen als er echt afgekapt wordt. */
export function truncatedNote(shown, total) {
  return total > shown
    ? `<div class="u69" role="note">${esc(t('common.truncated', { shown, count: total }))}</div>` : '';
}

/** Afkap-rij voor tabellen (colspan) en optie voor dropdowns. */
export function truncatedRow(shown, total, colspan) {
  return total > shown
    ? `<tr class="gp-truncated-row"><td colspan="${colspan}">${esc(t('common.truncated', { shown, count: total }))}</td></tr>` : '';
}
export function truncatedOption(shown, total) {
  return total > shown
    ? `<option value="" disabled>${esc(t('common.truncated', { shown, count: total }))}</option>` : '';
}

/** Duur als HH:MM:SS (één implementatie voor stopwatch + werkbrug). */
export function fmtDuration(totalSecs) {
  const sec = Math.max(0, Math.floor(totalSecs || 0));
  return [Math.floor(sec / 3600), Math.floor((sec % 3600) / 60), sec % 60]
    .map(v => String(v).padStart(2, '0')).join(':');
}
/** Timer-state bewaren zodat herladen/sluiten geen uren wist. */
// Per gebruiker sleutelen: op een gedeelde werkplaats-pc mag de
// timer (en pauzelog) van de vorige gebruiker niet bij de volgende
// opduiken. Zonder user-id (oud token) valt de sleutel terug op anon.
export function timerKey(base) {
  const uid = currentUserId();
  return uid ? `${base}:${uid}` : `${base}:anon`;
}

const PAUSE_TIME_RE = /^\d{1,2}:\d{2}(:\d{2})?$/;
export function sanitizePauseLog(log) {
  if (!Array.isArray(log)) return [];
  return log.slice(0, 50).map(entry => {
    if (!entry || typeof entry !== 'object') return null;
    const from = String(entry.from ?? '');
    const to = String(entry.to ?? '');
    if (!PAUSE_TIME_RE.test(from) || !PAUSE_TIME_RE.test(to)) return null;
    const mins = Number(entry.mins);
    return {
      from, to,
      mins: Number.isFinite(mins) ? Math.min(1440, Math.max(0, Math.round(mins))) : 0,
    };
  }).filter(Boolean);
}

function saneSecs(v, max = 7 * 24 * 3600) {
  const n = Number(v);
  return Number.isFinite(n) && n >= 0 ? Math.min(n, max) : 0;
}
function saneTimestamp(v) {
  const n = Number(v);
  const now = Date.now();
  return Number.isFinite(n) && n > now - 7 * 24 * 3600 * 1000 && n < now + 5 * 60 * 1000
    ? n : null;
}
/**
 * Valideer timer-state uit localStorage vóór gebruik: gepoisonde
 * state (HTML in pauseLog, NaN/negatieve duur, toekomstige start)
 * mag nooit ongescaped in de DOM of als negatieve uren eindigen.
 * Retourneert null als de kern ongeldig is.
 */
export function sanitizeTimerState(st) {
  if (!st || typeof st !== 'object' || Array.isArray(st)) return null;
  const dayStart = typeof st.dayStart === 'string' ? st.dayStart : '';
  const dayMs = Date.parse(dayStart);
  if (!dayStart || !Number.isFinite(dayMs)
      || dayMs < Date.now() - 7 * 24 * 3600 * 1000
      || dayMs > Date.now() + 5 * 60 * 1000) return null;
  const startTime = saneTimestamp(st.startTime);
  if (!st.paused && startTime === null) return null;
  const numId = v => {
    const n = Number(v);
    return Number.isFinite(n) && n > 0 ? String(Math.floor(n)) : '';
  };
  return {
    paused: !!st.paused,
    startTime: startTime ?? Date.now(),
    elapsed: saneSecs(st.elapsed),
    pauseStart: saneTimestamp(st.pauseStart),
    pauseSecs: saneSecs(st.pauseSecs),
    pauseLog: sanitizePauseLog(st.pauseLog),
    dayStart,
    empId: numId(st.empId),
    woId: numId(st.woId),
    desc: typeof st.desc === 'string' ? st.desc.slice(0, 500) : '',
    empName: typeof st.empName === 'string' ? st.empName.slice(0, 120) : '',
    nr: Math.min(20, Math.max(1, Math.floor(Number(st.nr)) || 1)),
  };
}
export function saveTimerState(key, state) {
  try {
    const clean = sanitizeTimerState(state);
    if (clean) localStorage.setItem(key, JSON.stringify(clean));
  } catch (_) {}
}
export function loadTimerState(key) {
  try {
    const raw = JSON.parse(localStorage.getItem(key) || 'null');
    const clean = sanitizeTimerState(raw);
    if (raw && !clean) localStorage.removeItem(key);
    return clean;
  } catch (_) { return null; }
}
export function clearTimerState(key) {
  try { localStorage.removeItem(key); } catch (_) {}
}

export function fmtDate(d) {
  if (!d) return '—';
  // Datum-only strings als lokale datum parsen: new Date('2026-01-01')
  // is UTC-middernacht en kan in andere tijdzones een dag verschuiven.
  const dm = String(d).match(/^(\d{4})-(\d{2})-(\d{2})/);
  const dt = dm ? new Date(+dm[1], +dm[2] - 1, +dm[3]) : new Date(d);
  // Ongeldige datum: escapen, want fmtDate-output gaat via innerHTML.
  if (isNaN(dt)) return esc(String(d).substring(0, 10));
  const m = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];
  return `${dt.getDate()} ${m[dt.getMonth()]} ${dt.getFullYear()}`;
}

export function fmtEur(v) {
  const n = parseFloat(v);
  if (isNaN(n)) return '—';
  return '€ ' + n.toLocaleString('nl-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function plateHTML(p) {
  return p ? `<span class="plate">${esc(p)}</span>` : '—';
}

export function initials(name) {
  return String(name || '?').split(' ').map(w => w[0] || '').join('').substring(0, 2).toUpperCase();
}

export function avatarColor(i) {
  // Utility class (achtergrond + tekstkleur) uit css/garagepro.css;
  // geen inline style meer i.v.m. CSP style-src zonder 'unsafe-inline'.
  const classes = ['u490', 'u473', 'u176', 'u482', 'u494', 'u476'];
  return classes[i % classes.length];
}

// ── WO Status Badge ──

export function woStatusBadge(s) {
  // Utility classes (achtergrond + tekstkleur) uit css/garagepro.css.
  const classMap = {
    'NIEUW': 'u463',
    'INGEPLANT': 'u475',
    'DIAGNOSE': 'u486',
    'OFFERTE_MAKEN': 'u478',
    'WACHT_GOEDKEURING': 'u492',
    'BESTELLEN': 'u177',
    'WACHT_ONDERDELEN': 'u491',
    'ONDERDELEN_ONTVANGEN': 'u486',
    'ONDERDELEN_BIJ_BESTELLEN': 'u177',
    'WERKEN_GESTART': 'u489',
    'WERKEN_IN_PAUZE': 'u475',
    'BIJKOMENDE_DIAGNOSE': 'u492',
    'VERDER_WERKEN': 'u489',
    'AFGEWERKT': 'u458',
    'KWALITEITSCONTROLE': 'u458',
    'KLAAR': 'u471',
    'AFGELEVERD': 'u457',
    'GEFACTUREERD': 'u459',
    'BETAALD': 'u459',
    'VERVALLEN': 'u179',
    'GEANNULEERD': 'u179',
    'OPEN': 'u463',
    'IN_PROGRESS': 'u489',
    'WAITING_PARTS': 'u491',
    'WAITING_APPROVAL': 'u492',
    'COMPLETED': 'u471',
    'DELIVERED': 'u457',
    'INVOICED': 'u459',
    'CANCELLED': 'u179',
  };
  const labelMap = {
    NIEUW: 'Nieuw', INGEPLANT: 'Ingepland', DIAGNOSE: 'Diagnose',
    OFFERTE_MAKEN: 'Offerte Maken', WACHT_GOEDKEURING: 'Wacht Goedkeuring',
    BESTELLEN: 'Bestellen', WACHT_ONDERDELEN: 'Wacht Onderdelen',
    ONDERDELEN_ONTVANGEN: 'Onderdelen Ontvangen', ONDERDELEN_BIJ_BESTELLEN: 'Bijbestellen',
    WERKEN_GESTART: 'Werken Gestart', WERKEN_IN_PAUZE: 'Werken in Pauze',
    BIJKOMENDE_DIAGNOSE: 'Bijkomende Diagnose', VERDER_WERKEN: 'Verder Werken',
    AFGEWERKT: 'Afgewerkt', KWALITEITSCONTROLE: 'Kwaliteitscontrole',
    KLAAR: 'Klaar', AFGELEVERD: 'Afgeleverd',
    GEFACTUREERD: 'Gefactureerd', BETAALD: 'Betaald',
    VERVALLEN: 'Vervallen', GEANNULEERD: 'Geannuleerd',
    OPEN: 'Ontvangen', IN_PROGRESS: 'In Behandeling',
    WAITING_PARTS: 'Wacht Onderdelen', WAITING_APPROVAL: 'Wacht Goedkeuring',
    COMPLETED: 'Klaar', DELIVERED: 'Afgeleverd', INVOICED: 'Gefactureerd', CANCELLED: 'Geannuleerd',
  };
  const cls = classMap[s] || 'u477';
  const label = labelMap[s] ? woStatusLabel(s) : (s || '—');
  return `<span class="badge ${cls}">${esc(label)}</span>`;
}

export function invStatusBadge(s) {
  const map = {
    'concept': ['inv-concept', 'payment.statusConcept'],
    'verstuurd': ['inv-open', 'payment.statusSent'],
    'open': ['inv-open', 'payment.statusOpen'],
    'betaald': ['inv-paid', 'payment.statusPaid'],
    'vervallen': ['inv-overdue', 'payment.statusOverdue'],
    'deels_betaald': ['inv-open', 'payment.statusPartlyPaid'],
    'geannuleerd': ['inv-concept', 'payment.statusCancelled'],
  };
  const [cls, labelKey] = map[s] || ['inv-concept', null];
  const label = labelKey ? t(labelKey) : (s || '—');
  return `<span class="badge ${cls}">${esc(label)}</span>`;
}

// ── Kanban Column Definitions ──

export const WO_COLS = [
  { keys: ['NIEUW', 'INGEPLANT', 'OPEN'], label: 'Ontvangen', labelKey: 'wo.status.OPEN', cls: 'u456' },
  { keys: ['DIAGNOSE', 'OFFERTE_MAKEN', 'ONDERDELEN_ONTVANGEN', 'WERKEN_GESTART', 'VERDER_WERKEN', 'IN_PROGRESS'], label: 'In Behandeling', labelKey: 'wo.status.IN_PROGRESS', cls: 'u479' },
  { keys: ['WACHT_GOEDKEURING', 'BESTELLEN', 'WACHT_ONDERDELEN', 'ONDERDELEN_BIJ_BESTELLEN', 'WERKEN_IN_PAUZE', 'BIJKOMENDE_DIAGNOSE', 'WAITING_PARTS', 'WAITING_APPROVAL'], label: 'Wacht', labelKey: 'wo.col.wait', cls: 'u455' },
  { keys: ['AFGEWERKT', 'KWALITEITSCONTROLE', 'KLAAR', 'AFGELEVERD', 'COMPLETED', 'DELIVERED'], label: 'Klaar', labelKey: 'wo.status.COMPLETED', cls: 'u443' },
  { keys: ['GEFACTUREERD', 'BETAALD', 'INVOICED'], label: 'Gefactureerd', labelKey: 'wo.status.INVOICED', cls: 'u453' },
  { keys: ['GEANNULEERD', 'CANCELLED'], label: 'Geannuleerd', labelKey: 'wo.status.CANCELLED', cls: 'u454' },
];

// ── WO Status Definitions ──

// color + cls per status: dezelfde kleuren als woStatusBadge hierboven
// (cls = utility class met achtergrond + tekstkleur uit garagepro.css,
// color = de tekstkleur daarvan). De werkbrug-badge gebruikt cls;
// zonder deze velden bleef de badge kleurloos.
export const WO_STATUSES = [
  { code: 'OPEN', labelKey: 'wo.select.OPEN', label: 'Ontvangen', color: '#1d4ed8', cls: 'u463' },
  { code: 'WAITING_APPROVAL', labelKey: 'wo.select.WAITING_APPROVAL', label: 'Wacht goedkeuring', color: '#c2410c', cls: 'u492' },
  { code: 'IN_PROGRESS', labelKey: 'wo.select.IN_PROGRESS', label: 'In behandeling', color: '#ca8a04', cls: 'u489' },
  { code: 'WAITING_PARTS', labelKey: 'wo.select.WAITING_PARTS', label: 'Wacht onderdelen', color: '#a16207', cls: 'u491' },
  { code: 'COMPLETED', labelKey: 'wo.select.COMPLETED', label: 'Afgewerkt', color: '#15803d', cls: 'u471' },
  { code: 'DELIVERED', labelKey: 'wo.select.DELIVERED', label: 'Afgeleverd', color: '#15803d', cls: 'u457' },
  { code: 'INVOICED', labelKey: 'wo.select.INVOICED', label: 'Gefactureerd', color: '#065f46', cls: 'u459' },
  { code: 'CANCELLED', labelKey: 'wo.select.CANCELLED', label: 'Geannuleerd', color: '#b91c1c', cls: 'u179' },
];

export const WO_STATUS_SEQUENCE = [
  'NIEUW', 'INGEPLANT', 'DIAGNOSE', 'OFFERTE_MAKEN', 'WACHT_GOEDKEURING',
  'BESTELLEN', 'WACHT_ONDERDELEN', 'ONDERDELEN_ONTVANGEN', 'ONDERDELEN_BIJ_BESTELLEN',
  'WERKEN_GESTART', 'WERKEN_IN_PAUZE', 'VERDER_WERKEN', 'BIJKOMENDE_DIAGNOSE',
  'KWALITEITSCONTROLE', 'AFGEWERKT', 'KLAAR', 'AFGELEVERD', 'DELIVERED', 'GEFACTUREERD',
  'BETAALD', 'GEANNULEERD', 'VERVALLEN',
];

// Leesbaar label voor elke statuscode (NL-flow + Engelse legacy-codes).
// Eén bron voor badge, status-select en bevestigingsdialogen, zodat een
// onbekende/legacy status nooit als kale code of verkeerde optie toont.
const WO_STATUS_LABELS = {
  NIEUW: 'Nieuw', INGEPLANT: 'Ingepland', DIAGNOSE: 'Diagnose',
  OFFERTE_MAKEN: 'Offerte Maken', WACHT_GOEDKEURING: 'Wacht Goedkeuring',
  BESTELLEN: 'Bestellen', WACHT_ONDERDELEN: 'Wacht Onderdelen',
  ONDERDELEN_ONTVANGEN: 'Onderdelen Ontvangen', ONDERDELEN_BIJ_BESTELLEN: 'Bijbestellen',
  WERKEN_GESTART: 'Werken Gestart', WERKEN_IN_PAUZE: 'Werken in Pauze',
  BIJKOMENDE_DIAGNOSE: 'Bijkomende Diagnose', VERDER_WERKEN: 'Verder Werken',
  AFGEWERKT: 'Afgewerkt', KWALITEITSCONTROLE: 'Kwaliteitscontrole',
  KLAAR: 'Klaar', AFGELEVERD: 'Afgeleverd',
  GEFACTUREERD: 'Gefactureerd', BETAALD: 'Betaald',
  VERVALLEN: 'Vervallen', GEANNULEERD: 'Geannuleerd',
  OPEN: 'Ontvangen', IN_PROGRESS: 'In Behandeling',
  WAITING_PARTS: 'Wacht Onderdelen', WAITING_APPROVAL: 'Wacht Goedkeuring',
  COMPLETED: 'Klaar', DELIVERED: 'Afgeleverd', INVOICED: 'Gefactureerd', CANCELLED: 'Geannuleerd',
};
export function woStatusLabel(code) {
  if (!code) return '—';
  const key = 'wo.status.' + code;
  const translated = t(key);
  // t() geeft de sleutel zelf terug als hij nergens bestaat:
  // dan de NL-map / kale code als fallback.
  return translated !== key ? translated : (WO_STATUS_LABELS[code] || code);
}

export function woStatusLevel(code) {
  const i = WO_STATUS_SEQUENCE.indexOf(code);
  if (i >= 0) return i;
  // Engelse legacy-codes op dezelfde flow-as zetten, anders lijkt elke
  // overgang van/naar OPEN e.d. een sprong van 50 stappen.
  const legacy = { OPEN: 'NIEUW', WAITING_APPROVAL: 'WACHT_GOEDKEURING',
    IN_PROGRESS: 'WERKEN_GESTART', WAITING_PARTS: 'WACHT_ONDERDELEN',
    COMPLETED: 'KLAAR', DELIVERED: 'AFGELEVERD', INVOICED: 'GEFACTUREERD', CANCELLED: 'GEANNULEERD' };
  const j = WO_STATUS_SEQUENCE.indexOf(legacy[code]);
  return j >= 0 ? j : 50;
}

// Utility class per status voor de status-select in de werkorder-detail
// (achtergrond/tekst/rand in statuskleur); zie css/garagepro.css.
export const WO_STATUS_SELECT_CLASS = {
  'NIEUW': 'u544',
  'INGEPLANT': 'u547',
  'DIAGNOSE': 'u550',
  'OFFERTE_MAKEN': 'u548',
  'WACHT_GOEDKEURING': 'u553',
  'BESTELLEN': 'u546',
  'WACHT_ONDERDELEN': 'u552',
  'ONDERDELEN_ONTVANGEN': 'u550',
  'ONDERDELEN_BIJ_BESTELLEN': 'u546',
  'WERKEN_GESTART': 'u551',
  'WERKEN_IN_PAUZE': 'u547',
  'BIJKOMENDE_DIAGNOSE': 'u553',
  'VERDER_WERKEN': 'u551',
  'AFGEWERKT': 'u542',
  'KWALITEITSCONTROLE': 'u542',
  'KLAAR': 'u545',
  'AFGELEVERD': 'u541',
  'GEFACTUREERD': 'u543',
  'BETAALD': 'u543',
  'VERVALLEN': 'u549',
  'GEANNULEERD': 'u549',
  'OPEN': 'u544',
  'IN_PROGRESS': 'u551',
  'WAITING_PARTS': 'u552',
  'WAITING_APPROVAL': 'u553',
  'COMPLETED': 'u545',
  'DELIVERED': 'u541',
  'INVOICED': 'u543',
  'CANCELLED': 'u549',
};

// ── Register globals for inline onclick handlers ──
window.esc = esc;
window.fmtDate = fmtDate;
window.fmtEur = fmtEur;
window.plateHTML = plateHTML;
window.woStatusBadge = woStatusBadge;
window.invStatusBadge = invStatusBadge;
window.initials = initials;
window.avatarColor = avatarColor;
window.isValidEmailAddress = isValidEmailAddress;
window.woStatusLabel = woStatusLabel;
window.csvCell = csvCell;
window.todayISO = todayISO;

// ── Belgische nummerplaat ──
// Normalisatie voor vergelijking (alleen letters/cijfers, hoofdletters)
// en weergave in Belgisch formaat 1-ABC-123. Onbekende formaten
// (buitenlands, gepersonaliseerd) blijven ongewijzigd zichtbaar.
export function plateKey(p) {
  return String(p ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}
export function formatPlateBE(p) {
  const k = plateKey(p);
  let m = k.match(/^(\d)([A-Z]{3})(\d{3})$/);
  if (m) return `${m[1]}-${m[2]}-${m[3]}`;
  m = k.match(/^([A-Z]{3})(\d{3})$/);
  if (m) return `${m[1]}-${m[2]}`;
  m = k.match(/^(\d)([A-Z]{2})(\d{3})$/);
  if (m) return `${m[1]}-${m[2]}-${m[3]}`;
  m = k.match(/^([A-Z]{2})(\d{3})$/);
  if (m) return `${m[1]}-${m[2]}`;
  return String(p ?? '').trim().toUpperCase();
}
// ── Chassisnummer (VIN) ─────────────────────────────────────────
// Kernveld: 17 tekens A-Z0-9 zonder I/O/Q (ISO 3779), altijd
// genormaliseerd naar hoofdletters zonder spaties/streepjes.
export function normalizeVin(v) {
  return String(v ?? '').toUpperCase().replace(/[\s-]/g, '');
}
export function isValidVin(v) {
  return /^[A-HJ-NPR-Z0-9]{17}$/.test(normalizeVin(v));
}
/** VIN uit een tolerant API-object (voertuig/werkorder/factuur/register). */
export function vinOf(obj) {
  if (!obj || typeof obj !== 'object') return normalizeVin(obj);
  const direct = obj.vin ?? obj.chassis_number ?? obj.chassis
    ?? obj.vehicle_vin ?? obj.vin_number;
  if (direct) return normalizeVin(direct);
  for (const nested of [obj.vehicle, obj.legal, obj.carpass, obj.car_pass]) {
    if (nested && typeof nested === 'object') {
      const v = nested.vin ?? nested.chassis_number ?? nested.chassis;
      if (v) return normalizeVin(v);
    }
  }
  return '';
}
/** Alle VIN's waarmee een artikel compatibel is (tolerant contract). */
export function compatibleVinsOf(item) {
  if (!item || typeof item !== 'object') return [];
  const raw = item.compatible_vins ?? item.vin_compatibility
    ?? item.compatible_vin ?? item.vins ?? item.vin ?? item.vehicle_vin;
  const list = Array.isArray(raw) ? raw : (raw ? String(raw).split(/[;,\s]+/) : []);
  return [...new Set(list.map(normalizeVin).filter(Boolean))];
}
/**
 * Zichtbare + kopieerbare VIN. opts: {label=true, missing=false}.
 * De kopieerknop stopt de klik (copyText krijgt het event mee),
 * zodat een klikbare rij/modal eromheen niet mee opent.
 */
export function vinHTML(valueOrObj, opts = {}) {
  const vin = typeof valueOrObj === 'object' && valueOrObj !== null
    ? vinOf(valueOrObj) : normalizeVin(valueOrObj);
  if (!vin) {
    return opts.missing
      ? `<span class="gp-vin gp-vin-missing" role="note">${esc(t('vin.missing'))}</span>` : '';
  }
  const args = esc(JSON.stringify([vin, t('vin.label'), { $event: 1 }]));
  const warning = (typeof valueOrObj === 'object' && valueOrObj !== null
    && (valueOrObj.vin_warning || valueOrObj.vin_check_digit_valid === false
      || valueOrObj.vin_check_digit_valid === 0))
    ? `<span class="gp-vin-warning" role="note" title="${esc(valueOrObj.vin_warning || t('vin.checkDigitWarning'))}">⚠ ${esc(t('vin.checkDigitWarning'))}</span>`
    : '';
  return `<span class="gp-vin">${opts.label === false ? '' : `<span class="gp-vin-label">${esc(t('vin.short'))}</span>`}`
    + `<code class="gp-vin-code">${esc(vin)}</code>${warning}`
    + `<button type="button" class="btn-g gp-vin-copy" data-action-click="copyText" data-args-click='${args}'`
    + ` aria-label="${esc(t('vin.copy'))}: ${esc(vin)}" title="${esc(t('vin.copy'))}">⧉ ${esc(t('common.copy'))}</button></span>`;
}
window.normalizeVin = normalizeVin;
window.isValidVin = isValidVin;
window.vinOf = vinOf;
window.plateKey = plateKey;
window.formatPlateBE = formatPlateBE;
