/**
 * GaragePro — Application Entry Point
 * Bootstraps authentication, fetches all data, and renders all modules.
 *
 * @module app
 */

import {
  token, DATA,
  setAllWO, setAllKlanten, setAllFacturen,
  setAllLeveranciers, setAllBestellingen,
} from './state.js';
import { apiFetchMeta, fetchAllVehicles } from './api.js';
import { checkAuth, doLogin, doLogout } from './auth.js';
import { show, openModal, closeModal, globalSearch } from './ui.js';
import {
  esc, fmtDate, fmtEur, plateHTML,
  woStatusBadge, invStatusBadge,
  initials, avatarColor, isValidEmailAddress,
  WO_COLS, WO_STATUSES, WO_STATUS_SEQUENCE,
  woStatusLevel, WO_STATUS_COLORS,
} from './utils.js';

// ── Domain modules ──
import { renderDashboard, loadReportingKPIs } from './modules/dashboard.js';
import {
  renderWerkorders, filterWO, filterWOStatus,
  openWO, openNewWO, saveNewWO, updateWOStatus,
  toggleWoLineForm, saveWoLijn, nwoLoadVoertuigen,
  createInvoiceFromWO, markUitEigenVoorraad, bestelOnderdelenFromWO,
} from './modules/werkorders.js';
import {
  renderKlanten, showKlant, showKlantTab,
  filterKlanten, openNewKlant, openEditKlant,
  nklToggleType, saveKlant,
} from './modules/klanten.js';
import {
  renderFacturen, filterFacturen,
  openFactuurDetail, updateFactuurStatus,
  downloadFactuurPdf, sendFactuurEmail,
  openNewFactuur, nfactCalcTotal, saveNewFactuur,
} from './modules/facturatie.js';
import {
  renderVoertuigen, filterVoertuigen, filterVoertuigenBrandstof,
  openNewVoertuig, saveNewVoertuig, vtOpenDetail,
} from './modules/voertuigen.js';
import {
  renderPlanning, planWeekOffset,
  openNewAfspraak, saveNewAfspraak,
  openPlanDetail, savePlanEdit, deletePlanItem,
} from './modules/planning.js';
import {
  brugInit, brugGoS0, brugGoS1, brugGoS2,
  brugSelectBrug, brugSelectEmp,
  brugRenderWOList, brugFilterWO, brugSelectWO,
  brugRenderS3, brugRefreshStatusGrid, brugChangeStatus,
  brugTick, brugStart, brugPause, brugStop, brugReset,
  getNrBruggen, addLaborLine,
} from './modules/werkbrug.js';
import {
  renderTijdregistratie,
  swInitDropdowns, swFmtTime,
  swStart, swPause, swStop, swReset,
  openNewTijdregistratie, saveNewTijdregistratie, exportTijdCSV,
} from './modules/tijdregistratie.js';
import {
  initInstellingen, showInstTab,
  saveInstProfiel, saveInstFacturatie, saveWerkplaatsSettings,
  openNewGebruiker, saveNewGebruiker,
  openEditGebruiker, saveEditGebruiker,
  sendInstTestEmail, triggerAutomation, testIntegration,
  openDivSettings, saveDivSettings,
  openSepaySettings, saveSepaySettings,
  openCarpassSettings, saveCarpassSettings,
  openPeppolSettings, savePeppolSettings,
  openCodaSettings, saveCodaSettings,
} from './modules/instellingen.js';
import {
  renderKasboek, saveKasboekEntry, exportKasboekCODA,
  renderVoorraad, filterVoorraad, openNewArtikel, saveNewArtikel,
  renderLeveranciers, showLeverancier, filterLeveranciers,
  openNewLeverancier, saveNewLeverancier,
  openEditLeverancier, saveEditLeverancier,
  renderBestellingen, filterBestellingen,
  openNewBestelling, saveNewBestelling,
  openBestelling, updateBestStatus,
  renderPersoneel, openNewMedewerker, saveNewMedewerker, openPersDetail,
  renderVervangwagens, toggleVCStatus,
  openNewReservering, saveNewReservering,
  renderContracten, openNewContract, saveNewContract,
  renderFleet, openNewVlootvoertuig, saveNewVlootvoertuig,
  renderCarHotel, openNewCarHotel, saveNewCarHotel, openCarHotelSpot,
  renderGarageregister, updateStats,
} from './modules/overige.js';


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
    const payload = JSON.parse(atob(token.split('.')[1]));
    const name = payload.name || payload.username || payload.sub || 'Beheerder';
    document.getElementById('user-name').textContent  = name;
    document.getElementById('user-avatar').textContent = name.substring(0,2).toUpperCase();
    document.getElementById('user-role').textContent   = payload.role || 'Beheerder';
  } catch(e) {
    document.getElementById('user-name').textContent = 'Ingelogd';
  }

  // Load all data in parallel
  const [
    woResp, klantResp, factResp, kasResp, levResp, bestResp,
    voorraadResp, grResp, persResp, planResp, vcResp,
    conResp, fleetResp, tijdResp, chResp, voertuigenResp,
  ] = await Promise.all([
    apiFetchMeta('workorders',           '?per_page=200'),
    apiFetchMeta('customers',            '?per_page=500'),
    apiFetchMeta('invoices',             '?per_page=200'),
    apiFetchMeta('cashbook',             '?per_page=200'),
    apiFetchMeta('suppliers',            '?per_page=300'),
    apiFetchMeta('orders',               '?per_page=200'),
    apiFetchMeta('stock',                '?per_page=200'),
    apiFetchMeta('garage-register',      '?per_page=200'),
    apiFetchMeta('employees',            '?per_page=50'),
    apiFetchMeta('planning',             '?per_page=200'),
    apiFetchMeta('replacement-vehicles', '?per_page=50'),
    apiFetchMeta('contracts',            '?per_page=200'),
    apiFetchMeta('fleet',                '?per_page=200'),
    apiFetchMeta('time-entries',         '?per_page=200'),
    apiFetchMeta('car-hotel',            '?per_page=100'),
    fetchAllVehicles(),
  ]);

  // Extract items array from various API response shapes
  function items(r) {
    if (!r || !r.data) return [];
    if (Array.isArray(r.data.items)) return r.data.items;
    if (Array.isArray(r.data.data))  return r.data.data;
    if (Array.isArray(r.data))       return r.data;
    return [];
  }

  // Populate shared state
  setAllWO(items(woResp));
  setAllKlanten(items(klantResp));
  setAllFacturen(items(factResp));
  setAllLeveranciers(items(levResp));
  setAllBestellingen(items(bestResp));

  DATA.kas            = items(kasResp);
  DATA.voorraad       = items(voorraadResp);
  DATA.garageregister = items(grResp);
  DATA.personeel      = items(persResp);
  DATA.planning       = items(planResp);
  DATA.vervangwagens  = items(vcResp);
  DATA.contracten     = items(conResp);
  DATA.fleet          = items(fleetResp);
  DATA.tijd           = items(tijdResp);
  DATA.carhotel       = items(chResp);
  DATA.voertuigen     = Array.isArray(voertuigenResp)
    ? voertuigenResp
    : items(voertuigenResp);

  // Render all modules
  renderDashboard();
  loadReportingKPIs();
  setInterval(loadReportingKPIs, 5 * 60 * 1000);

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
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   EVENT LISTENERS
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
document.getElementById('login-pass').addEventListener('keydown', e => {
  if (e.key === 'Enter') doLogin();
});

document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  const modals = [...document.querySelectorAll('.modal-bg:not(.hidden), [id^="mo-"]:not(.hidden)')]
    .filter(el => !el.classList.contains('hidden') && el.id !== 'login-overlay');
  if (modals.length) closeModal(modals[modals.length - 1].id);
});

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   BOOTSTRAP
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
checkAuth();
