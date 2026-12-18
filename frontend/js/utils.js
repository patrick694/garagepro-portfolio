/**
 * GaragePro — Utility Functions & Constants
 * Formatters, badge generators, status mappings.
 *
 * @module utils
 */

// ── Validation ──

export function isValidEmailAddress(value) {
  if (!value) return false;
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim());
}

// ── Formatters ──

export function esc(s) {
  return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

export function fmtDate(d) {
  if (!d) return '—';
  const dt = new Date(d);
  if (isNaN(dt)) return String(d).substring(0, 10);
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
  const colors = ['#fef9e7,#92400e', '#ede9fe,#4c1d95', '#dcfce7,#14532d', '#fce7f3,#9d174d', '#fff7ed,#7c2d12', '#f0fdf4,#166534'];
  const [bg, fg] = colors[i % colors.length].split(',');
  return `background:${bg};color:${fg}`;
}

// ── WO Status Badge ──

export function woStatusBadge(s) {
  const colorMap = {
    'NIEUW': '#dbeafe,#1d4ed8',
    'INGEPLANT': '#ede9fe,#6d28d9',
    'DIAGNOSE': '#fef3c7,#b45309',
    'OFFERTE_MAKEN': '#f3e8ff,#7e22ce',
    'WACHT_GOEDKEURING': '#ffedd5,#c2410c',
    'BESTELLEN': '#e0f2fe,#0369a1',
    'WACHT_ONDERDELEN': '#fefce8,#a16207',
    'ONDERDELEN_ONTVANGEN': '#fef3c7,#b45309',
    'ONDERDELEN_BIJ_BESTELLEN': '#e0f2fe,#0369a1',
    'WERKEN_GESTART': '#fef9c3,#ca8a04',
    'WERKEN_IN_PAUZE': '#ede9fe,#6d28d9',
    'BIJKOMENDE_DIAGNOSE': '#ffedd5,#c2410c',
    'VERDER_WERKEN': '#fef9c3,#ca8a04',
    'AFGEWERKT': '#cffafe,#0e7490',
    'KWALITEITSCONTROLE': '#cffafe,#0e7490',
    'KLAAR': '#dcfce7,#15803d',
    'AFGELEVERD': '#ccfbf1,#0f766e',
    'GEFACTUREERD': '#d1fae5,#065f46',
    'BETAALD': '#d1fae5,#065f46',
    'VERVALLEN': '#fee2e2,#b91c1c',
    'GEANNULEERD': '#fee2e2,#b91c1c',
    'OPEN': '#dbeafe,#1d4ed8',
    'IN_PROGRESS': '#fef9c3,#ca8a04',
    'WAITING_PARTS': '#fefce8,#a16207',
    'WAITING_APPROVAL': '#ffedd5,#c2410c',
    'COMPLETED': '#dcfce7,#15803d',
    'INVOICED': '#d1fae5,#065f46',
    'CANCELLED': '#fee2e2,#b91c1c',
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
    COMPLETED: 'Klaar', INVOICED: 'Gefactureerd', CANCELLED: 'Geannuleerd',
  };
  const [bg, fg] = (colorMap[s] || '#f1f5f9,#475569').split(',');
  const label = labelMap[s] || s || '—';
  return `<span class="badge" style="background:${bg};color:${fg}">${esc(label)}</span>`;
}

export function invStatusBadge(s) {
  const map = {
    'concept': ['inv-concept', 'Concept'],
    'verstuurd': ['inv-open', 'Verstuurd'],
    'open': ['inv-open', 'Open'],
    'betaald': ['inv-paid', 'Betaald'],
    'vervallen': ['inv-overdue', 'Vervallen'],
    'geannuleerd': ['inv-concept', 'Geannuleerd'],
  };
  const [cls, label] = map[s] || ['inv-concept', s || '—'];
  return `<span class="badge ${cls}">${label}</span>`;
}

// ── Kanban Column Definitions ──

export const WO_COLS = [
  { keys: ['NIEUW', 'INGEPLANT', 'OPEN'], label: 'Ontvangen', color: '#D4AF37' },
  { keys: ['DIAGNOSE', 'OFFERTE_MAKEN', 'ONDERDELEN_ONTVANGEN', 'WERKEN_GESTART', 'VERDER_WERKEN', 'IN_PROGRESS'], label: 'In Behandeling', color: '#f59e0b' },
  { keys: ['WACHT_GOEDKEURING', 'BESTELLEN', 'WACHT_ONDERDELEN', 'ONDERDELEN_BIJ_BESTELLEN', 'WERKEN_IN_PAUZE', 'BIJKOMENDE_DIAGNOSE', 'WAITING_PARTS', 'WAITING_APPROVAL'], label: 'Wacht', color: '#8b5cf6' },
  { keys: ['AFGEWERKT', 'KWALITEITSCONTROLE', 'KLAAR', 'AFGELEVERD', 'COMPLETED'], label: 'Klaar', color: '#10b981' },
  { keys: ['GEFACTUREERD', 'BETAALD', 'INVOICED'], label: 'Gefactureerd', color: '#64748b' },
  { keys: ['GEANNULEERD', 'CANCELLED'], label: 'Geannuleerd', color: '#6b7280' },
];

// ── WO Status Definitions ──

export const WO_STATUSES = [
  { code: 'OPEN', label: 'Ontvangen' },
  { code: 'NIEUW', label: 'Nieuw' },
  { code: 'INGEPLANT', label: 'Ingepland' },
  { code: 'DIAGNOSE', label: 'Diagnose' },
  { code: 'OFFERTE_MAKEN', label: 'Offerte maken' },
  { code: 'WACHT_GOEDKEURING', label: 'Wacht goedkeuring' },
  { code: 'BESTELLEN', label: 'Bestellen' },
  { code: 'WACHT_ONDERDELEN', label: 'Wacht op onderdelen' },
  { code: 'WERKEN_GESTART', label: 'Werken gestart' },
  { code: 'VERDER_WERKEN', label: 'Verder werken' },
  { code: 'WERKEN_IN_PAUZE', label: 'Pauzeren' },
  { code: 'KWALITEITSCONTROLE', label: 'Kwaliteitscontrole' },
  { code: 'KLAAR', label: 'Klaar' },
  { code: 'AFGELEVERD', label: 'Afgeleverd' },
  { code: 'GEFACTUREERD', label: 'Gefactureerd' },
  { code: 'GEANNULEERD', label: 'Geannuleerd' },
  { code: 'IN_PROGRESS', label: 'In behandeling' },
  { code: 'WAITING_PARTS', label: 'Wacht onderdelen' },
  { code: 'WAITING_APPROVAL', label: 'Wacht goedkeuring' },
  { code: 'COMPLETED', label: 'Afgewerkt' },
  { code: 'INVOICED', label: 'Gefactureerd' },
  { code: 'CANCELLED', label: 'Geannuleerd' },
];

export const WO_STATUS_SEQUENCE = [
  'NIEUW', 'INGEPLANT', 'DIAGNOSE', 'OFFERTE_MAKEN', 'WACHT_GOEDKEURING',
  'BESTELLEN', 'WACHT_ONDERDELEN', 'ONDERDELEN_ONTVANGEN', 'ONDERDELEN_BIJ_BESTELLEN',
  'WERKEN_GESTART', 'WERKEN_IN_PAUZE', 'VERDER_WERKEN', 'BIJKOMENDE_DIAGNOSE',
  'KWALITEITSCONTROLE', 'AFGEWERKT', 'KLAAR', 'AFGELEVERD', 'GEFACTUREERD',
  'BETAALD', 'GEANNULEERD', 'VERVALLEN',
];

export function woStatusLevel(code) {
  const i = WO_STATUS_SEQUENCE.indexOf(code);
  return i >= 0 ? i : 50;
}

export const WO_STATUS_COLORS = {
  'NIEUW': '#dbeafe,#1d4ed8', 'INGEPLANT': '#ede9fe,#6d28d9', 'DIAGNOSE': '#fef3c7,#b45309',
  'OFFERTE_MAKEN': '#f3e8ff,#7e22ce', 'WACHT_GOEDKEURING': '#ffedd5,#c2410c',
  'BESTELLEN': '#e0f2fe,#0369a1', 'WACHT_ONDERDELEN': '#fefce8,#a16207',
  'ONDERDELEN_ONTVANGEN': '#fef3c7,#b45309', 'ONDERDELEN_BIJ_BESTELLEN': '#e0f2fe,#0369a1',
  'WERKEN_GESTART': '#fef9c3,#ca8a04', 'WERKEN_IN_PAUZE': '#ede9fe,#6d28d9',
  'BIJKOMENDE_DIAGNOSE': '#ffedd5,#c2410c', 'VERDER_WERKEN': '#fef9c3,#ca8a04',
  'AFGEWERKT': '#cffafe,#0e7490', 'KWALITEITSCONTROLE': '#cffafe,#0e7490',
  'KLAAR': '#dcfce7,#15803d', 'AFGELEVERD': '#ccfbf1,#0f766e',
  'GEFACTUREERD': '#d1fae5,#065f46', 'BETAALD': '#d1fae5,#065f46',
  'VERVALLEN': '#fee2e2,#b91c1c', 'GEANNULEERD': '#fee2e2,#b91c1c',
  'OPEN': '#dbeafe,#1d4ed8', 'IN_PROGRESS': '#fef9c3,#ca8a04',
  'WAITING_PARTS': '#fefce8,#a16207', 'WAITING_APPROVAL': '#ffedd5,#c2410c',
  'COMPLETED': '#dcfce7,#15803d', 'INVOICED': '#d1fae5,#065f46', 'CANCELLED': '#fee2e2,#b91c1c',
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
