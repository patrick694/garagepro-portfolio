/**
 * GaragePro — UI Module
 * Navigation, modals, global search, tab switching.
 *
 * @module ui
 */

import { API, currentRole } from './state.js';
import { esc, vinOf, vinHTML } from './utils.js';
import { apiFetchRaw } from './api.js';
import { t } from './i18n.js';
import { isDemoMode } from './state.js';

// Rol -> modules (spiegelt backend Permissions; server blijft
// leidend, dit voorkomt alleen dode nav + 403-ruis). Admin en
// onbekende rollen zien alles (backend beslist dan alsnog).
export const MODULE_ROLES = {
  dashboard: ['admin', 'monteur', 'receptie', 'boekhouding'],
  klanten: ['admin', 'monteur', 'receptie', 'boekhouding'],
  voertuigen: ['admin', 'monteur', 'receptie'],
  werkorders: ['admin', 'monteur', 'receptie'],
  planning: ['admin', 'monteur', 'receptie'],
  tijdregistratie: ['admin', 'monteur', 'receptie', 'boekhouding'],
  werkbrug: ['admin', 'monteur', 'receptie'],
  facturatie: ['admin', 'receptie', 'boekhouding'],
  kasboek: ['admin', 'receptie', 'boekhouding'],
  statistieken: ['admin', 'boekhouding'],
  garageregister: ['admin', 'receptie'],
  voorraad: ['admin', 'monteur', 'receptie'],
  leveranciers: ['admin', 'monteur', 'receptie'],
  bestellingen: ['admin', 'monteur', 'receptie'],
  personeel: ['admin', 'monteur', 'receptie', 'boekhouding'],
  vervangwagens: ['admin', 'monteur', 'receptie'],
  contracten: ['admin', 'receptie'],
  carhotel: ['admin', 'receptie'],
  vlootbeheer: ['admin', 'receptie'],
  instellingen: ['admin', 'monteur', 'receptie', 'boekhouding'],
};
const KNOWN_ROLES = ['admin', 'monteur', 'receptie', 'boekhouding'];
export function canSeeModule(mod) {
  const role = currentRole();
  if (!KNOWN_ROLES.includes(role) || role === 'admin') return true;
  return (MODULE_ROLES[mod] || []).includes(role);
}
export function applyRoleNav() {
  document.querySelectorAll('#nav .nav-item').forEach(n => {
    let mod = null;
    try { mod = JSON.parse(n.dataset.argsClick || '[]')[0]; } catch (_) {}
    if (mod) n.style.display = canSeeModule(mod) ? '' : 'none';
  });
  // Register-export: niet voor boekhouding/monteur (backend 403).
  const role = currentRole();
  const canExportRegister = !KNOWN_ROLES.includes(role)
    || role === 'admin' || role === 'receptie';
  document.querySelectorAll(
    '[data-action-click="exportRegisterServer"], [data-action-click="exportRegisterCSV"]'
  ).forEach(el => { el.style.display = canExportRegister ? '' : 'none'; });
}
window.applyRoleNav = applyRoleNav;

// ── Navigation ──

export function show(mod, el) {
  if (!canSeeModule(mod)) {
    // Rol heeft geen toegang: netjes naar dashboard i.p.v. een
    // scherm dat alleen 403's laadt.
    if (mod !== 'dashboard') show('dashboard', null);
    return;
  }
  const target = document.getElementById(mod);
  if (!target || !target.classList.contains('module')) {
    console.error(`[ui] Onbekende module: ${mod}`);
    return;
  }
  document.querySelectorAll('.module').forEach(m => m.classList.remove('active'));
  target.classList.add('active');
  document.getElementById('content')?.scrollTo({ top: 0 });
  document.querySelectorAll('#nav .nav-item').forEach(n => {
    n.classList.remove('active');
    n.removeAttribute('aria-current');
  });
  if (el) {
    el.classList.add('active');
    el.setAttribute('aria-current', 'page');
  } else {
    document.querySelectorAll('#nav .nav-item').forEach(n => {
      const args = n.getAttribute('data-args-click') || '';
      if (args.includes('"' + mod + '"')) {
        n.classList.add('active');
        n.setAttribute('aria-current', 'page');
      }
    });
  }
  // Data verversen bij modulewissel (gethrottled in refreshData),
  // zodat lijsten niet stale blijven tot een volledige reload.
  if (typeof window.refreshData === 'function') window.refreshData();
  // Trigger module-specific init
  if (mod === 'statistieken') import('./modules/statistieken.js').then(m => m.updateStats());
  if (mod === 'instellingen') import('./modules/instellingen.js').then(m => m.initInstellingen());
  if (mod === 'tijdregistratie') import('./modules/tijdregistratie.js').then(m => m.swInitDropdowns());
  if (mod === 'werkbrug') import('./modules/werkbrug.js').then(m => m.brugInit());
}

// ── Modals ──

let _lastFocused = null;

export function openModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  if (el.classList.contains('hidden') || !el.classList.contains('open')) {
    _lastFocused = document.activeElement;
  }
  el.classList.remove('hidden');
  el.classList.add('open');
  associateLabels(el);
  focusModal(id);
}

/**
 * Zet focus in een (net geopende of opnieuw gerenderde) modal.
 * Voorkeur: eerste tekstveld van een formulier; anders de dialoog zelf.
 * Bewust geen select/checkbox/statusknop: pijltjestoetsen of spatie
 * zouden dan per ongeluk een status wijzigen.
 */
export function focusModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  const box = el.querySelector('.modal-box') || el.firstElementChild || el;
  box.setAttribute('role', 'dialog');
  box.setAttribute('aria-modal', 'true');
  if (!box.hasAttribute('tabindex')) box.setAttribute('tabindex', '-1');
  const first = box.querySelector(
    'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([readonly]), textarea'
  );
  (first || box).focus();
}

export function closeModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.add('hidden');
  el.classList.remove('open');
  if (_lastFocused && document.contains(_lastFocused)
      && typeof _lastFocused.focus === 'function') _lastFocused.focus();
  _lastFocused = null;
}

function topOpenModal() {
  const modals = [...document.querySelectorAll('.modal-bg.open, [id^="mo-"].open')]
    .filter(el => !el.classList.contains('hidden'));
  return modals[modals.length - 1] || null;
}

// Focus-trap: Tab blijft binnen de bovenste open modal.
document.addEventListener('keydown', e => {
  if (e.key !== 'Tab') return;
  const modal = topOpenModal();
  if (!modal) return;
  const focusables = [...modal.querySelectorAll(
    'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), ' +
    'select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
  )].filter(el => el.offsetParent !== null || el === document.activeElement);
  if (!focusables.length) { e.preventDefault(); return; }
  const first = focusables[0];
  const last = focusables[focusables.length - 1];
  if (e.shiftKey && (document.activeElement === first || !modal.contains(document.activeElement))) {
    e.preventDefault(); last.focus();
  } else if (!e.shiftKey && (document.activeElement === last || !modal.contains(document.activeElement))) {
    e.preventDefault(); first.focus();
  }
});

import { registerAction, DEMO_DISABLED_ACTIONS } from './actions.js';

// ── Global Search ──

// Klik op een zoekresultaat: dropdown dicht + naar het record.
registerAction('__searchNav', (type, id) => {
  document.getElementById('gs-drop').style.display = 'none';
  document.getElementById('gs-input')?.setAttribute('aria-expanded', 'false');
  if (type.startsWith('customer')) { window.showKlant(id); window.show('klanten', null); }
  else if (type.startsWith('vehicle')) { window.vtOpenDetail(id); }
  else if (type.startsWith('workorder')) { window.openWO(id); }
  else if (type.startsWith('invoice')) { window.show('facturatie', null); }
});

let _gsTimer = null;
let _gsSeq = 0;

export function globalSearch(q) {
  const drop = document.getElementById('gs-drop');
  q = q.trim();
  const seq = ++_gsSeq;
  if (q.length < 2) { drop.style.display = 'none'; document.getElementById('gs-input')?.setAttribute('aria-expanded', 'false'); return; }
  clearTimeout(_gsTimer);
  _gsTimer = setTimeout(async () => {
    if (seq !== _gsSeq) return;
    drop.style.display = 'block';
    document.getElementById('gs-input')?.setAttribute('aria-expanded', 'true');
    drop.innerHTML = `<div class="u384">${esc(t('common.searching'))}</div>`;
    try {
      const r = await apiFetchRaw(`${API}/search/quick?q=${encodeURIComponent(q)}`, {
        headers: {}
      });
      const j = await r.json().catch(() => ({}));
      if (seq !== _gsSeq) return; // verouderd antwoord: nieuwere zoekopdracht loopt
      if (!r.ok) {
        drop.innerHTML = `<div class="u385">${esc(t('common.searchFailed'))}</div>`;
        return;
      }
      const res = j.data?.results || j.results || [];
      if (!res.length && (!j.data || !Object.keys(j.data).length)) {
        drop.innerHTML = `<div class="u138">${esc(t('common.noResults'))}</div>`;
        return;
      }
      const items = Array.isArray(res) ? res : Object.entries(j.data || {}).flatMap(([type, arr]) =>
        (Array.isArray(arr) ? arr : []).map(x => ({ ...x, _type: type }))
      );
      const iconMap = { customer: '👤', customers: '👤', vehicle: '🚗', vehicles: '🚗', workorder: '🔧', workorders: '🔧', invoice: '🧾', invoices: '🧾' };
      drop.innerHTML = items.slice(0, 12).map(it => {
        const type = String(it._type || it.type || '');
        const icon = iconMap[type] || '🔍';
        const label = it.label || it.name || it.description || it.invoice_number || it.license_plate || it.plate || `#${it.id}`;
        const sub = it.email || it.customer_name || it.status || '';
        const vin = vinOf(it);
        // type/id komen uit de API: nooit ruw in een attribuut interpoleren.
        const args = esc(JSON.stringify([type, Number(it.id) || 0]));
        return `<div class="u376 gs-item" tabindex="0" role="option" data-action-click="__searchNav" data-args-click='${args}' data-action-mouseover="__hoverStyle" data-args-mouseover='["#2a2a2a",null]' data-action-mouseout="__hoverStyle" data-args-mouseout='["",null]'>
          <span class="u322">${icon}</span>
          <div><div class="u318">${esc(String(label).substring(0, 45))}</div>${sub ? `<div class="u57">${esc(String(sub).substring(0, 40))}</div>` : ''}${vin ? `<div>${vinHTML(vin)}</div>` : ''}</div>
        </div>`;
      }).join('') || `<div class="u138">${esc(t('common.noResults'))}</div>`;
    } catch (e) {
      if (seq !== _gsSeq) return;
      drop.innerHTML = `<div class="u385">${esc(t('common.searchConnFailed'))}</div>`;
    }
  }, 280);
}

// ── Event Listeners ──

// ESC to close modals
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  const drop = document.getElementById('gs-drop');
  if (drop && drop.style.display !== 'none' && drop.innerHTML) {
    drop.style.display = 'none';
    document.getElementById('gs-input')?.setAttribute('aria-expanded', 'false');
    return;
  }
  const modals = [...document.querySelectorAll('[id^="mo-"]:not(.hidden)')]
    .filter(el => el.classList.contains('open') || !el.classList.contains('modal-bg'));
  if (modals.length) closeModal(modals[modals.length - 1].id);
});

// Tab switching
document.addEventListener('click', function (e) {
  if (e.target.classList.contains('tab')) {
    const tabs = e.target.parentElement.querySelectorAll('.tab');
    tabs.forEach(t => t.classList.remove('active'));
    e.target.classList.add('active');
  }
});

// Global search blur
document.addEventListener('click', e => {
  const drop = document.getElementById('gs-drop');
  if (drop && !e.target.closest('#gs-drop') && !e.target.closest('#gs-input')) {
    drop.style.display = 'none';
    document.getElementById('gs-input')?.setAttribute('aria-expanded', 'false');
  }
});

// ── Toegankelijkheid ──

// Nav-items en tabs zijn divs met onclick: maak ze focusbaar en
// bedienbaar met Enter/Spatie; sluitknoppen krijgen een aria-label.
/**
 * Koppel zichtbare labels aan hun veld (label[for]) en geef zoek-/
 * filtervelden zonder label een aria-label uit hun placeholder.
 * De HTML heeft 168 labels maar vrijwel geen for-attributen; dit herstelt
 * schermlezer- en klik-op-label-gedrag zonder 1300 regels HTML te herschrijven.
 */
export function associateLabels(root = document) {
  // Foutvakken (*-err) als alert: schermlezers kondigen de melding
  // aan zodra ze verschijnt, in plaats van stil in de DOM te staan.
  root.querySelectorAll('[id$="-err"]').forEach(el => {
    if (!el.getAttribute('role')) el.setAttribute('role', 'alert');
  });
  root.querySelectorAll('label').forEach(label => {
    if (label.querySelector('input, select, textarea')) return;
    const wrap = label.parentElement;
    let control = wrap ? wrap.querySelector(':scope > input, :scope > select, :scope > textarea') : null;
    // Copy-paste for= (bv. kas-cat bij een ander veld) corrigeren:
    // het veld in dezelfde wrapper is leidend.
    if (label.htmlFor && control && control.id && label.htmlFor !== control.id) {
      label.htmlFor = control.id;
      return;
    }
    if (label.htmlFor) return;
    if (!control && label.nextElementSibling
        && label.nextElementSibling.matches('input, select, textarea')) {
      control = label.nextElementSibling;
    }
    if (control && control.id) label.htmlFor = control.id;
  });
  root.querySelectorAll('input[placeholder], select, textarea[placeholder]').forEach(el => {
    if (el.getAttribute('aria-label') || el.getAttribute('aria-labelledby')) return;
    if (el.id && root.querySelector(`label[for="${CSS.escape(el.id)}"]`)) return;
    const hint = el.getAttribute('placeholder') || el.getAttribute('title');
    if (hint) el.setAttribute('aria-label', hint);
  });
}

function initAccessibility() {
  associateLabels(document);
  document.querySelectorAll('#nav .nav-item').forEach(n => {
    n.setAttribute('tabindex', '0');
    n.setAttribute('role', 'button');
    if (n.classList.contains('active')) n.setAttribute('aria-current', 'page');
  });
  document.querySelectorAll('.tab').forEach(t => {
    t.setAttribute('tabindex', '0');
    t.setAttribute('role', 'button');
  });
  document.querySelectorAll('.modal-close').forEach(b => {
    if (!b.getAttribute('aria-label')) b.setAttribute('aria-label', 'Sluiten');
  });
  // Uitloggen is een div: toetsenbordbedienbaar maken.
  const logout = document.querySelector('[data-action-click="doLogout"]');
  if (logout) {
    logout.setAttribute('tabindex', '0');
    logout.setAttribute('role', 'button');
    logout.setAttribute('aria-label', 'Uitloggen');
  }
}
initAccessibility();

// Dynamisch gerenderde schermen (instellingen, klantdetail, online
// boekingen, ...) kwamen na initAccessibility in de DOM en hun labels
// bleven ongekoppeld. Observer herstelt dat gede-bounced; alleen
// childList (associateLabels zet alleen attributen, dus geen loop).
let _labelTimer = null;
new MutationObserver(() => {
  clearTimeout(_labelTimer);
  _labelTimer = setTimeout(() => {
    associateLabels(document);
    document.querySelectorAll('.modal-close').forEach(b => {
      if (!b.getAttribute('aria-label')) b.setAttribute('aria-label', 'Sluiten');
    });
    if (isDemoMode()) applyDemoMode();
  }, 150);
}).observe(document.body, { childList: true, subtree: true });

document.addEventListener('keydown', e => {
  if (e.key !== 'Enter' && e.key !== ' ') return;
  const el = e.target;
  if (el.classList?.contains('nav-item') || el.classList?.contains('tab')
      || el.classList?.contains('gs-item') || el.classList?.contains('kl-item')
      || el.getAttribute?.('data-action-click') === 'doLogout') {
    e.preventDefault();
    el.click();
  }
});

// Centrale melding bij mislukte leesrequests (api.js dispatcht dit event):
// zonder toast ziet een serverfout eruit als "geen data". Getrottled,
// want een refresh doet 16 requests tegelijk.
let _toastTimer = null;
let _lastToast = 0;
window.addEventListener('gp:api-read-error', () => {
  if (!document.getElementById('login-overlay')?.classList.contains('hidden')) return;
  if (Date.now() - _lastToast < 10_000) return;
  _lastToast = Date.now();
  let toast = document.getElementById('gp-toast');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'gp-toast';
    toast.className = 'gp-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    document.body.appendChild(toast);
  }
  toast.textContent = t('common.loadFailed');
  toast.classList.add('show');
  clearTimeout(_toastTimer);
  _toastTimer = setTimeout(() => toast.classList.remove('show'), 6000);
});

// ── Demo-banner + gevaarlijke acties ──
// Server is leidend (demo_mode / 403 DEMO_MODE); frontend toont de
// banner en schakelt onomkeerbare acties uit, de rest wordt netjes
// afgevangen via de DEMO_MODE-melding in api.js.
// Lijst staat centraal in actions.js (runAction dwingt af); hier
// alleen zichtbaar uitschakelen, ook voor later gerenderde schermen
// (de MutationObserver hieronder herpast dit toe).
export function applyDemoMode() {
  const on = isDemoMode();
  const banner = document.getElementById('gp-demo-banner');
  if (banner) {
    banner.textContent = on ? t('demo.banner') : '';
    banner.classList.toggle('hidden', !on);
  }
  document.body.classList.toggle('gp-demo', on);
  if (on) {
    document.querySelectorAll('[data-action-click]').forEach(el => {
      if (DEMO_DISABLED_ACTIONS.has(el.dataset.actionClick)) {
        el.setAttribute('disabled', '');
        el.setAttribute('aria-disabled', 'true');
        el.title = t('demo.blocked');
      }
    });
  }
}
window.addEventListener('gp:demo-mode', applyDemoMode);
window.addEventListener('gp:demo-blocked', () => {
  let toast = document.getElementById('gp-toast');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'gp-toast';
    toast.className = 'gp-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    document.body.appendChild(toast);
  }
  toast.textContent = t('demo.blocked');
  toast.classList.add('show');
  clearTimeout(_toastTimer);
  _toastTimer = setTimeout(() => toast.classList.remove('show'), 6000);
});
window.addEventListener('gp:lang-change', applyDemoMode);

// ── Register globals ──
window.show = show;
window.openModal = openModal;
window.focusModal = focusModal;
window.closeModal = closeModal;
window.globalSearch = globalSearch;
