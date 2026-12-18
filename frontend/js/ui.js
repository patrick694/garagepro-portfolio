/**
 * GaragePro — UI Module
 * Navigation, modals, global search, tab switching.
 *
 * @module ui
 */

import { API, token } from './state.js';
import { esc } from './utils.js';
import { apiFetchRaw } from './api.js';

// ── Navigation ──

export function show(mod, el) {
  document.querySelectorAll('.module').forEach(m => m.classList.remove('active'));
  const target = document.getElementById(mod);
  if (target) target.classList.add('active');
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
  _lastFocused = document.activeElement;
  el.classList.remove('hidden');
  el.classList.add('open');
  // Toegankelijkheid: dialoog-semantiek + focus naar eerste veld/knop,
  // zodat toetsenbord- en schermlezergebruikers in de modal landen.
  const box = el.querySelector('.modal-box') || el;
  box.setAttribute('role', 'dialog');
  box.setAttribute('aria-modal', 'true');
  const first = box.querySelector(
    'input:not([type="hidden"]), select, textarea, button:not(.modal-close)'
  );
  if (first) first.focus();
}

export function closeModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.add('hidden');
  el.classList.remove('open');
  if (_lastFocused && typeof _lastFocused.focus === 'function') _lastFocused.focus();
  _lastFocused = null;
}

import { registerAction } from './actions.js';

// ── Global Search ──

// Klik op een zoekresultaat: dropdown dicht + naar het record.
registerAction('__searchNav', (type, id) => {
  document.getElementById('gs-drop').style.display = 'none';
  if (type.startsWith('customer')) { window.showKlant(id); window.show('klanten', null); }
  else if (type.startsWith('vehicle')) { window.vtOpenDetail(id); }
  else if (type.startsWith('workorder')) { window.openWO(id); }
  else if (type.startsWith('invoice')) { window.show('facturatie', null); }
});

let _gsTimer = null;

export function globalSearch(q) {
  const drop = document.getElementById('gs-drop');
  q = q.trim();
  if (q.length < 2) { drop.style.display = 'none'; return; }
  clearTimeout(_gsTimer);
  _gsTimer = setTimeout(async () => {
    drop.style.display = 'block';
    drop.innerHTML = '<div style="padding:12px 16px;color:#777;font-size:12px">Zoeken…</div>';
    try {
      const r = await apiFetchRaw(`${API}/search/quick?q=${encodeURIComponent(q)}`, {
        headers: { 'Authorization': `Bearer ${token}` }
      });
      const j = await r.json();
      const res = j.data?.results || j.results || [];
      if (!res.length && (!j.data || !Object.keys(j.data).length)) {
        drop.innerHTML = '<div style="padding:12px 16px;color:#555;font-size:12px">Geen resultaten</div>';
        return;
      }
      const items = Array.isArray(res) ? res : Object.entries(j.data || {}).flatMap(([type, arr]) =>
        (Array.isArray(arr) ? arr : []).map(x => ({ ...x, _type: type }))
      );
      const iconMap = { customer: '👤', customers: '👤', vehicle: '🚗', vehicles: '🚗', workorder: '🔧', workorders: '🔧', invoice: '🧾', invoices: '🧾' };
      drop.innerHTML = items.slice(0, 12).map(it => {
        const type = it._type || it.type || '';
        const icon = iconMap[type] || '🔍';
        const label = it.label || it.name || it.description || it.invoice_number || it.license_plate || it.plate || `#${it.id}`;
        const sub = it.email || it.customer_name || it.status || '';
        return `<div style="padding:10px 16px;cursor:pointer;border-bottom:1px solid #2e2e2e;display:flex;align-items:center;gap:10px" data-action-mousedown="__searchNav" data-args-mousedown='["${type}",${it.id}]' data-action-mouseover="__hoverStyle" data-args-mouseover='["#2a2a2a",null]' data-action-mouseout="__hoverStyle" data-args-mouseout='["",null]'>
          <span style="font-size:16px">${icon}</span>
          <div><div style="font-size:13px;font-weight:600;color:#e8e0cc">${esc(String(label).substring(0, 45))}</div>${sub ? `<div style="font-size:11px;color:#777">${esc(String(sub).substring(0, 40))}</div>` : ''}</div>
        </div>`;
      }).join('') || '<div style="padding:12px 16px;color:#555;font-size:12px">Geen resultaten</div>';
    } catch (e) {
      drop.innerHTML = '<div style="padding:12px 16px;color:#ef4444;font-size:12px">Zoekfout: ' + esc(e.message) + '</div>';
    }
  }, 280);
}

// ── Event Listeners ──

// ESC to close modals
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  const modals = [...document.querySelectorAll('.modal-bg:not(.hidden), [id^="mo-"]:not(.hidden)')
    .values()].filter(el => !el.classList.contains('hidden') && el.id !== 'login-overlay');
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
  }
});

// ── Toegankelijkheid ──

// Nav-items en tabs zijn divs met onclick: maak ze focusbaar en
// bedienbaar met Enter/Spatie; sluitknoppen krijgen een aria-label.
function initAccessibility() {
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
}
initAccessibility();

document.addEventListener('keydown', e => {
  if (e.key !== 'Enter' && e.key !== ' ') return;
  const el = e.target;
  if (el.classList?.contains('nav-item') || el.classList?.contains('tab')) {
    e.preventDefault();
    el.click();
  }
});

// ── Register globals ──
window.show = show;
window.openModal = openModal;
window.closeModal = closeModal;
window.globalSearch = globalSearch;
