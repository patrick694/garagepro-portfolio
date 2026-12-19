/**
 * GaragePro — Application Entry Point
 * Bootstraps authentication, fetches all data, and renders all modules.
 *
 * @module app
 */

import {
  token, DATA, allWO, allKlanten, allFacturen, allLeveranciers, allBestellingen,
  setAllWO, setAllKlanten, setAllFacturen,
  setAllLeveranciers, setAllBestellingen, setLaborRate, setDemoMode, currentRole,
} from './state.js';
import { apiFetchMeta, fetchAll, fetchAllVehicles } from './api.js';
import './actions.js'; // data-action-* event delegation (CSP zonder unsafe-inline)
import { checkAuth, doLogin } from './auth.js';
import { show, applyRoleNav } from './ui.js';
import './utils.js'; // window-helpers (esc/fmtDate/…)

// ── Domain modules ──
import { renderDashboard, loadReportingKPIs } from './modules/dashboard.js';
import { renderWerkorders } from './modules/werkorders.js';
import { renderKlanten } from './modules/klanten.js';
import { renderFacturen } from './modules/facturatie.js';
import { renderVoertuigen } from './modules/voertuigen.js';
import { renderPlanning, loadOnlineBookings } from './modules/planning.js';
import { brugRefreshStatusGrid } from './modules/werkbrug.js';
import { renderTijdregistratie } from './modules/tijdregistratie.js';
import { showInstTab } from './modules/instellingen.js';
import { renderKasboek, renderVoorraad, renderLeveranciers, renderBestellingen, renderPersoneel, renderVervangwagens, renderContracten, renderFleet, renderCarHotel, renderGarageregister } from './modules/overige.js';
import './modules/wetgeving.js'; // nummerplaat-intake + Peppol/Car-Pass helpers (globals)
import './modules/twofactor.js'; // 2FA-instellingen (globals)
import { applyI18n } from './i18n.js';


/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   INIT APP — called after successful auth
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export async function initApp() {
  // Set date in topbar
  const now = new Date();
  const days   = ['zo','ma','di','wo','do','vr','za'];
  const months = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec'];
  document.getElementById('topbar-date').textContent =
    `${days[now.getDay()]} ${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()}`;
  document.getElementById('dash-subtitle').textContent =
    `Overzicht van vandaag — ${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()}`;

  // Decode JWT payload for user info
  try {
    // JWT-payload is base64url + UTF-8: kale atob() faalt op -/_ en
    // verminkt namen met accenten.
    const b64 = token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
    const bytes = Uint8Array.from(atob(b64.padEnd(Math.ceil(b64.length / 4) * 4, '=')),
      c => c.charCodeAt(0));
    const payload = JSON.parse(new TextDecoder().decode(bytes));
    const name = payload.name || payload.username || payload.sub || 'Beheerder';
    document.getElementById('user-name').textContent  = name;
    document.getElementById('user-avatar').textContent = name.substring(0,2).toUpperCase();
    document.getElementById('user-role').textContent   = payload.role || 'Beheerder';
  } catch(e) {
    document.getElementById('user-name').textContent = 'Ingelogd';
  }

  applyRoleNav();
  await refreshData(true);
  if (!window._gpRefreshTimer) {
    window._gpRefreshTimer = setInterval(() => refreshData(), 5 * 60 * 1000);
  }
}

let _lastRefresh = 0;
let _refreshing = false;

/**
 * Herlaad alle moduledata (max. 1x per minuut, tenzij force) en
 * render opnieuw, zodat schermen niet stale blijven tot een reload.
 * Wordt aangeroepen bij modulewissel (ui.show) en elke 5 minuten.
 */
export async function refreshData(force = false) {
  if (_refreshing || (!force && Date.now() - _lastRefresh < 60 * 1000)) return;
  _refreshing = true;
  try {
  // Alleen collecties laden waar de rol toegang toe heeft: lage
  // rollen deden 16 requests waarvan de helft 403 gaf (ruis +
  // toast + onnodige data in geheugen). Admin/onbekend: alles.
  const role = currentRole();
  const COLLECTION_ROLES = {
    workorders: ['monteur', 'receptie'],
    customers: ['monteur', 'receptie', 'boekhouding'],
    invoices: ['receptie', 'boekhouding'],
    cashbook: ['receptie', 'boekhouding'],
    suppliers: ['monteur', 'receptie'],
    orders: ['monteur', 'receptie'],
    stock: ['monteur', 'receptie'],
    'garage-register': ['receptie'],
    employees: ['monteur', 'receptie', 'boekhouding'],
    planning: ['monteur', 'receptie'],
    'replacement-vehicles': ['monteur', 'receptie'],
    contracts: ['receptie'],
    fleet: ['receptie'],
    'time-entries': ['monteur', 'receptie', 'boekhouding'],
    'car-hotel': ['receptie'],
    vehicles: ['monteur', 'receptie'],
  };
  const knownRole = ['monteur', 'receptie', 'boekhouding'].includes(role);
  const mayLoad = ep => !knownRole || (COLLECTION_ROLES[ep] || []).includes(role);
  const emptyResp = { data: { items: [], total: 0 } };
  const load = ep => mayLoad(ep) ? fetchAll(ep) : Promise.resolve(emptyResp);
  const [
    woResp, klantResp, factResp, kasResp, levResp, bestResp,
    voorraadResp, grResp, persResp, planResp, vcResp,
    conResp, fleetResp, tijdResp, chResp, voertuigenResp,
  ] = await Promise.all([
    load('workorders'),
    load('customers'),
    load('invoices'),
    load('cashbook'),
    load('suppliers'),
    load('orders'),
    load('stock'),
    load('garage-register'),
    load('employees'),
    load('planning'),
    load('replacement-vehicles'),
    load('contracts'),
    load('fleet'),
    load('time-entries'),
    load('car-hotel'),
    mayLoad('vehicles') ? fetchAllVehicles() : Promise.resolve([]),
  ]);
  // Uurtarief uit de server-instellingen (niet alleen localStorage).
  try {
    const maySettings = !knownRole || role === 'admin'
      || ['receptie', 'boekhouding'].includes(role);
    const [s, ping] = await Promise.all([
      maySettings ? apiFetchMeta('settings') : Promise.resolve({ data: {} }),
      apiFetchMeta('health/ping'),
    ]);
    if (s?.data?.labor_rate !== undefined) setLaborRate(s.data.labor_rate);
    // Demo-contract: health/ping (en auth/me) geven demo_mode;
    // settings tolerant meenemen. Alleen zetten als boolean.
    const flags = [ping?.data?.demo_mode, ping?.demo_mode,
      s?.data?.demo_mode, s?.demo_mode].filter(v => typeof v === 'boolean');
    if (flags.length) setDemoMode(flags.includes(true));
  } catch (e) { /* settings/ping optioneel */ }

  // Extract items array from various API response shapes
  function items(r) {
    if (!r || !r.data) return [];
    if (Array.isArray(r.data.items)) return r.data.items;
    if (Array.isArray(r.data.data))  return r.data.data;
    if (Array.isArray(r.data))       return r.data;
    return [];
  }

  // Populate shared state. Een mislukte fetch (success:false) houdt
  // de vorige data: een serverfout mag er niet uitzien als "alles
  // leeg" en mag het scherm niet wissen waar de gebruiker in zit.
  // De toast uit ui.js meldt de fout al.
  const keep = (resp, prev) => resp?.success === false ? prev : items(resp);
  setAllWO(keep(woResp, allWO));
  setAllKlanten(keep(klantResp, allKlanten));
  setAllFacturen(keep(factResp, allFacturen));
  setAllLeveranciers(keep(levResp, allLeveranciers));
  setAllBestellingen(keep(bestResp, allBestellingen));

  DATA.kas            = keep(kasResp, DATA.kas || []);
  DATA.voorraad       = keep(voorraadResp, DATA.voorraad || []);
  DATA.garageregister = keep(grResp, DATA.garageregister || []);
  DATA.personeel      = keep(persResp, DATA.personeel || []);
  DATA.planning       = keep(planResp, DATA.planning || []);
  DATA.vervangwagens  = keep(vcResp, DATA.vervangwagens || []);
  DATA.contracten     = keep(conResp, DATA.contracten || []);
  DATA.fleet          = keep(fleetResp, DATA.fleet || []);
  DATA.tijd           = keep(tijdResp, DATA.tijd || []);
  DATA.carhotel       = keep(chResp, DATA.carhotel || []);
  // fetchAllVehicles: null = laden mislukt, [] = echt leeg.
  DATA.voertuigen     = voertuigenResp === null
    ? (DATA.voertuigen || [])
    : (Array.isArray(voertuigenResp) ? voertuigenResp : items(voertuigenResp));

  // Render all modules
  renderDashboard();
  // Financiële rapporten: niet voor receptie/monteur (backend 403).
  if (!knownRole || role === 'admin' || role === 'boekhouding') {
    loadReportingKPIs();
  }

  renderWerkorders();
  renderKlanten();
  renderFacturen();
  renderKasboek();
  renderVoorraad();
  renderLeveranciers();
  renderBestellingen();
  renderPersoneel();
  renderPlanning();
  renderVervangwagens();
  renderContracten();
  renderFleet();
  renderTijdregistratie();
  renderGarageregister();
  renderCarHotel();
  renderVoertuigen();
  _lastRefresh = Date.now();
  } finally {
    _refreshing = false;
  }
}
window.refreshData = refreshData;

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   EVENT LISTENERS
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
document.getElementById('login-pass').addEventListener('keydown', e => {
  if (e.key === 'Enter') doLogin();
});

// ESC-om-modal-te-sluiten staat in ui.js (één handler, geen dubbele).

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   BOOTSTRAP
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
// Taalkeuze (NL default) toepassen op statische labels vóór eerste paint
// van login/navigatie; onvertaalde schermen blijven NL.
applyI18n();
// Vertaalde dynamische schermen her-renderen bij taalwissel
// (statische labels doet applyI18n al); alleen als er data is,
// anders overschrijft dit de laad-spinner vóór login.
window.addEventListener('gp:lang-change', () => {
  if (!token) return;
  // Alle hoofdrenders gebruiken t(): her-render ze zodat ook
  // dynamische teksten (subtitels, lege states, badges) meewisselen.
  // Detailmodals die open staan blijven tot heropenen in de oude
  // taal; instellingen herlaadt de actieve tab alleen als het
  // scherm zichtbaar is (anders zou een formulier resetten).
  renderDashboard();
  renderWerkorders();
  renderKlanten();
  renderVoertuigen();
  renderPlanning();
  // Boekingen-blok is gethrottled (30s): forceer her-render in de
  // nieuwe taal, anders blijft het tot de volgende refresh NL.
  if (document.getElementById('planning')?.classList.contains('active')) loadOnlineBookings(true);
  renderTijdregistratie();
  brugRefreshStatusGrid();
  renderFacturen();
  renderKasboek();
  renderVoorraad();
  renderLeveranciers();
  renderBestellingen();
  renderPersoneel();
  renderVervangwagens();
  renderContracten();
  renderFleet();
  renderGarageregister();
  renderCarHotel();
  if (document.getElementById('statistieken')?.classList.contains('active')) {
    import('./modules/statistieken.js').then(m => m.updateStats());
  }
  const inst = document.getElementById('instellingen');
  if (inst?.classList.contains('active')) {
    const activeTab = document.querySelector('#inst-tabs .nav-item[style*="background"]')
      || document.querySelector('#inst-tabs .nav-item');
    const tab = (() => {
      try { return JSON.parse(activeTab?.dataset.argsClick || '[]')[0]; } catch (_) { return null; }
    })();
    if (tab) showInstTab(tab, activeTab);
  }
});
checkAuth();
