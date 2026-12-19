/**
 * GaragePro — Instellingen Module
 * Settings tabs: profiel, gebruikers, facturatie, email, automatie, integraties, backup, systeem.
 * Integration settings modals: DIV, Sepay, CarPass, Peppol, CODA.
 *
 * @module modules/instellingen
 */

import { API, token, DATA, getLaborRate, setLaborRate, currentRole } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, isValidEmailAddress } from '../utils.js';
import { t } from '../i18n.js';

let instInitialized = false;
let _editGebId = null;

// Instellingen-tabs per rol: integratie-instellingen, gebruikers,
// backup, systeem en audit zijn admin-only (backend 403); 2FA is
// voor iedereen (eigen account).
const INST_TAB_ROLES = {
  profiel: ['admin', 'receptie', 'boekhouding'],
  gebruikers: ['admin'],
  facturatie: ['admin', 'boekhouding'],
  boeken: ['admin'],
  email: ['admin', 'receptie'],
  automatie: ['admin'],
  integraties: ['admin'],
  backup: ['admin'],
  systeem: ['admin'],
  audit: ['admin'],
  beveiliging: ['admin', 'monteur', 'receptie', 'boekhouding'],
};
function canSeeInstTab(tab) {
  const role = currentRole();
  if (!['admin', 'monteur', 'receptie', 'boekhouding'].includes(role)) return true;
  return (INST_TAB_ROLES[tab] || []).includes(role);
}
function applyInstTabRoles() {
  document.querySelectorAll('#inst-tabs .nav-item').forEach(n => {
    let tab = null;
    try { tab = JSON.parse(n.dataset.argsClick || '[]')[0]; } catch (_) {}
    if (tab) n.style.display = canSeeInstTab(tab) ? '' : 'none';
  });
}

export function initInstellingen() {
  applyInstTabRoles();
  if (!instInitialized) {
    instInitialized = true;
    const first = canSeeInstTab('profiel') ? 'profiel' : 'beveiliging';
    showInstTab(first, document.querySelector(
      `#inst-tabs .nav-item[data-args-click*='"${first}"']`));
  }
}

export function showInstTab(tab, el) {
  applyInstTabRoles();
  if (!canSeeInstTab(tab)) {
    const c = document.getElementById('inst-content');
    if (c) c.innerHTML = `<div class="gp-warn" role="alert">${esc(t('common.forbidden'))}</div>`;
    return;
  }
  document.querySelectorAll('#inst-tabs .nav-item').forEach(n => {
    n.style.background = '';
    n.style.color = '';
    n.style.borderLeft = '';
  });
  if (el) {
    el.style.background = 'rgba(59,130,246,.15)';
    el.style.color = '#60a5fa';
    el.style.borderLeft = '3px solid #D4AF37';
  }
  const c = document.getElementById('inst-content');
  c.innerHTML = `<div class="u398"><div class="spin u30"></div>${esc(t('common.loading'))}</div>`;
  if (tab === 'profiel')       renderInstProfiel();
  else if (tab === 'gebruikers') renderInstGebruikers();
  else if (tab === 'facturatie') renderInstFacturatie();
  else if (tab === 'boeken')     renderInstBooking();
  else if (tab === 'email')      renderInstEmail();
  else if (tab === 'automatie')  renderInstAutomatie();
  else if (tab === 'integraties') renderInstIntegraties();
  else if (tab === 'backup')     renderInstBackup();
  else if (tab === 'systeem')    renderInstSysteem();
  else if (tab === 'audit')      renderInstAudit();
  else if (tab === 'beveiliging') import('./twofactor.js').then(m => m.renderInstBeveiliging());
}

// ──── Profiel ────
async function renderInstProfiel() {
  const el = document.getElementById('inst-content');
  el.innerHTML = `<div class="u42"><div class="spin u30"></div>${esc(t('common.loading'))}</div>`;
  const r = await apiFetchMeta('settings');
  const s = r.data || {};
  if (s.labor_rate !== undefined) setLaborRate(s.labor_rate);
  el.innerHTML = `
    <div class="sec u48">${esc(t('settings.tabProfile'))}</div>
    <div class="u108">
      <div><label class="lbl" for="isp-naam">${esc(t('settings.garageName'))}</label><input class="inp" id="isp-naam" value="${esc(s.company_name||'')}"></div>
      <div><label class="lbl" for="isp-vorm">${esc(t('settings.legalForm'))}</label><input class="inp" id="isp-vorm" value="${esc(s.legal_name||s.legal_form||'')}"></div>
      <div><label class="lbl" for="isp-vat">${esc(t('settings.vatNumber'))}</label><input class="inp" id="isp-vat" value="${esc(s.vat_number||'')}"></div>
      <div><label class="lbl" for="isp-kbo">${esc(t('settings.kboNumber'))}</label><input class="inp" id="isp-kbo" value="${esc(s.kbo_number||'')}"></div>
      <div><label class="lbl" for="isp-adres">${esc(t('common.address'))}</label><input class="inp" id="isp-adres" value="${esc(s.address||'')}"></div>
      <div><label class="lbl" for="isp-postcode">${esc(t('common.postalCode'))}</label><input class="inp" id="isp-postcode" value="${esc(s.postal_code||'')}"></div>
      <div><label class="lbl" for="isp-stad">${esc(t('common.city'))}</label><input class="inp" id="isp-stad" value="${esc(s.city||'')}"></div>
      <div><label class="lbl" for="isp-phone">${esc(t('common.phone'))}</label><input class="inp" id="isp-phone" value="${esc(s.phone||'')}"></div>
      <div><label class="lbl" for="isp-email">${esc(t('common.email'))}</label><input class="inp" type="email" id="isp-email" value="${esc(s.email||'')}"></div>
      <div><label class="lbl" for="isp-website">${esc(t('settings.website'))}</label><input class="inp" id="isp-website" value="${esc(s.website||'')}"></div>
      <div><label class="lbl" for="isp-iban">${esc(t('settings.iban'))}</label><input class="inp" id="isp-iban" value="${esc(s.iban||'')}"></div>
      <div><label class="lbl" for="isp-erkn">${esc(t('settings.recognition'))}</label><input class="inp" id="isp-erkn" value="${esc(s.erkenning||'')}"></div>
      <div><label class="lbl" for="isp-bruggen">${esc(t('settings.nrLifts'))}</label><input class="inp" type="number" min="1" max="20" id="isp-bruggen" value="${esc(localStorage.getItem('gp_nr_bruggen')||'2')}"></div>
      <div><label class="lbl" for="isp-uurtarief">${esc(t('settings.laborRate'))}</label><input class="inp" type="number" min="0" step="0.01" id="isp-uurtarief" value="${esc(String(s.labor_rate ?? getLaborRate()))}"></div>
      <div class="u1"><label class="lbl" for="isp-footer">${esc(t('settings.invoiceFooter'))}</label>
        <textarea class="inp u18" id="isp-footer" rows="2">${esc(s.invoice_footer||'')}</textarea>
      </div>
    </div>
    <div id="isp-msg" class="u146"></div>
    <div class="u105">
      <button class="btn-g" data-action-click="renderInstProfiel">${esc(t('common.cancel'))}</button>
      <button class="btn-p" id="isp-btn" data-action-click="saveInstProfiel">${esc(t('common.save'))}</button>
    </div>`;
}

export function saveWerkplaatsSettings() {
  // Alleen overschrijven als de velden echt in beeld staan; anders
  // reset een profiel-save de werkplaats-instellingen naar defaults.
  const bruggenEl = document.getElementById('isp-bruggen');
  const tariefEl = document.getElementById('isp-uurtarief');
  if (bruggenEl) {
    const n = parseInt(bruggenEl.value, 10);
    if (n >= 1 && n <= 20) localStorage.setItem('gp_nr_bruggen', n);
  }
  if (tariefEl) {
    const r = parseFloat(tariefEl.value);
    if (!Number.isNaN(r) && r >= 0) setLaborRate(r);
  }
}

export async function saveInstProfiel() {
  const btn = document.getElementById('isp-btn');
  const msg = document.getElementById('isp-msg');
  btn.disabled = true; btn.textContent = t('common.saving');
  msg.style.display = 'none';
  const payload = {
    company_name:   document.getElementById('isp-naam').value.trim(),
    legal_name:     document.getElementById('isp-vorm').value.trim(),
    vat_number:     document.getElementById('isp-vat').value.trim(),
    kbo_number:     document.getElementById('isp-kbo').value.trim(),
    address:        document.getElementById('isp-adres').value.trim(),
    postal_code:    document.getElementById('isp-postcode').value.trim(),
    city:           document.getElementById('isp-stad').value.trim(),
    phone:          document.getElementById('isp-phone').value.trim(),
    email:          document.getElementById('isp-email').value.trim(),
    website:        document.getElementById('isp-website').value.trim(),
    iban:           document.getElementById('isp-iban').value.trim(),
    erkenning:      document.getElementById('isp-erkn').value.trim(),
    invoice_footer: document.getElementById('isp-footer').value.trim(),
    labor_rate:     parseFloat(document.getElementById('isp-uurtarief')?.value || '60'),
  };
  // Backend accepteert alleen http(s)-URL's voor website; een kale
  // domeinnaam ("www.voorbeeld.be") aanvullen i.p.v. een 422 tonen.
  if (payload.website && !/^https?:\/\//i.test(payload.website)) {
    payload.website = 'https://' + payload.website;
  }
  if (!payload.company_name) {
    msg.style.display = 'block'; msg.style.color = '#ef4444';
    msg.textContent = t('settings.garageNameRequired');
    btn.disabled = false; btn.textContent = t('common.save'); return;
  }
  if (payload.email && !isValidEmailAddress(payload.email)) {
    msg.style.display = 'block'; msg.style.color = '#ef4444';
    msg.textContent = t('settings.validEmail');
    btn.disabled = false; btn.textContent = t('common.save'); return;
  }
  saveWerkplaatsSettings();
  try {
    const r = await apiFetchRaw(`${API}/settings`, {
      method:'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    msg.style.display = 'block';
    if (isApiSuccess(r, j)) { msg.style.color = '#16a34a'; msg.textContent = '\u2713 Wijzigingen opgeslagen'; }
    else { msg.style.color = '#ef4444'; msg.textContent = apiErrorMessage(j, 'Fout bij opslaan'); }
  } catch(e) {
    msg.style.display = 'block'; msg.style.color = '#ef4444';
    msg.textContent = networkErrorMessage(e);
  }
  btn.disabled = false; btn.textContent = t('common.save');
}

// ──── Gebruikers ────
async function renderInstGebruikers() {
  const r = await apiFetchMeta('users');
  const users = Array.isArray(r.data) ? r.data : (r.data?.items || []);
  DATA._allUsers = users;
  const roleMap = {admin:'u68',boekhouding:'u464',receptie:'u176',monteur:'u473'};
  document.getElementById('inst-content').innerHTML = `
    <div class="u5">
      <div class="sec u82">${esc(t('settings.tabUsers'))}</div>
      <button class="btn-p" data-action-click="openNewGebruiker">+ Gebruiker</button>
    </div>
    <table class="tbl">
      <thead><tr><th>${esc(t('common.name'))}</th><th>${esc(t('common.email'))}</th><th>Rol</th><th>${esc(t('common.status'))}</th><th>Laatste login</th><th></th></tr></thead>
      <tbody>
        ${users.map(u => {
          const roleCls = roleMap[u.role] || 'u480';
          return `<tr>
            <td class="u12">${esc(u.name)}</td>
            <td class="u96">${esc(u.email)}</td>
            <td><span class="badge ${roleCls}">${esc(u.role)}</span></td>
            <td>${u.is_active ? `<span class="badge u176">${esc(t('common.active'))}</span>` : `<span class="badge u34">${esc(t('common.inactive'))}</span>`}</td>
            <td class="u8">${fmtDate(u.last_login)}</td>
            <td><button class="btn-g u78" data-action-click="openEditGebruiker" data-args-click='[${Number(u.id)||0}]'>${esc(t('common.edit'))}</button></td>
          </tr>`;
        }).join('')}
      </tbody>
    </table>`;
}

export function openNewGebruiker() {
  _editGebId = null;
  ['ngb-name','ngb-email','ngb-pass'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('ngb-pass').placeholder = 'Min. 8 tekens';
  document.getElementById('ngb-role').value = 'monteur';
  document.getElementById('ngb-active').checked = true;
  document.getElementById('ngb-err').style.display = 'none';
  const btn = document.getElementById('ngb-btn');
  btn.disabled = false; btn.textContent = 'Gebruiker aanmaken';
  document.querySelector('#mo-new-gebruiker .modal-hdr span').textContent = 'Gebruiker toevoegen';
  window.openModal('mo-new-gebruiker');
}

/**
 * Enige submit-route van het gebruiker-formulier (form onsubmit).
 * Dispatch op edit-id: bewerken kan zo nooit per ongeluk een nieuwe
 * gebruiker aanmaken, en de in-flight guard voorkomt dubbele submits
 * (klik + Enter, dubbelklik) tijdens het opslaan.
 */
let _gebSaving = false;
export async function saveGebruiker() {
  if (_gebSaving) return;
  _gebSaving = true;
  try {
    if (_editGebId) await saveEditGebruiker();
    else await saveNewGebruiker();
  } finally {
    _gebSaving = false;
  }
}

export async function saveNewGebruiker() {
  const errEl = document.getElementById('ngb-err');
  const btn   = document.getElementById('ngb-btn');
  errEl.style.display = 'none';
  const name  = document.getElementById('ngb-name').value.trim();
  const email = document.getElementById('ngb-email').value.trim();
  const pass  = document.getElementById('ngb-pass').value;
  if (!name)  { errEl.textContent = 'Naam is verplicht'; errEl.style.display = 'block'; return; }
  if (!email) { errEl.textContent = 'E-mail is verplicht'; errEl.style.display = 'block'; return; }
  if (!isValidEmailAddress(email)) { errEl.textContent = 'Geef een geldig e-mailadres in'; errEl.style.display = 'block'; return; }
  if (!pass || pass.length < 8) { errEl.textContent = 'Wachtwoord min. 8 tekens'; errEl.style.display = 'block'; return; }
  const payload = { name, email, password: pass, role: document.getElementById('ngb-role').value, is_active: document.getElementById('ngb-active').checked ? 1 : 0 };
  btn.disabled = true; btn.textContent = 'Aanmaken\u2026';
  try {
    const r = await apiFetchRaw(`${API}/users`, { method:'POST', headers: { 'Content-Type': 'application/json' }, body:JSON.stringify(payload) });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) { window.closeModal('mo-new-gebruiker'); renderInstGebruikers(); }
    else { errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken'); errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Gebruiker aanmaken'; }
  } catch(e) { errEl.textContent = networkErrorMessage(e); errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Gebruiker aanmaken'; }
}

export function openEditGebruiker(id) {
  _editGebId = id;
  const u = (DATA._allUsers || []).find(x => x.id == id);
  if (u) {
    document.getElementById('ngb-name').value  = u.name  || '';
    document.getElementById('ngb-email').value = u.email || '';
    document.getElementById('ngb-pass').value  = '';
    document.getElementById('ngb-pass').placeholder = 'Leeg = wachtwoord ongewijzigd';
    document.getElementById('ngb-role').value  = u.role  || 'monteur';
    document.getElementById('ngb-active').checked = !!u.is_active;
  }
  document.querySelector('#mo-new-gebruiker .modal-hdr span').textContent = 'Gebruiker bewerken';
  document.getElementById('ngb-err').style.display = 'none';
  const btn = document.getElementById('ngb-btn');
  btn.disabled = false; btn.textContent = 'Opslaan';
  window.openModal('mo-new-gebruiker');
}

export async function saveEditGebruiker() {
  const errEl = document.getElementById('ngb-err');
  const btn   = document.getElementById('ngb-btn');
  errEl.style.display = 'none';
  const name  = document.getElementById('ngb-name').value.trim();
  const email = document.getElementById('ngb-email').value.trim();
  const pass  = document.getElementById('ngb-pass').value;
  if (!name)  { errEl.textContent = 'Naam is verplicht'; errEl.style.display = 'block'; return; }
  if (!email) { errEl.textContent = 'E-mail is verplicht'; errEl.style.display = 'block'; return; }
  if (!isValidEmailAddress(email)) { errEl.textContent = 'Geef een geldig e-mailadres in'; errEl.style.display = 'block'; return; }
  if (pass && pass.length < 8) { errEl.textContent = 'Wachtwoord min. 8 tekens'; errEl.style.display = 'block'; return; }
  const payload = { name, email, role: document.getElementById('ngb-role').value, is_active: document.getElementById('ngb-active').checked ? 1 : 0 };
  if (pass) payload.password = pass;
  btn.disabled = true; btn.textContent = t('common.saving');
  try {
    const r = await apiFetchRaw(`${API}/users/${_editGebId}`, { method:'PUT', headers: { 'Content-Type': 'application/json' }, body:JSON.stringify(payload) });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      window.closeModal('mo-new-gebruiker');
      document.querySelector('#mo-new-gebruiker .modal-hdr span').textContent = 'Gebruiker toevoegen';
      btn.textContent = 'Gebruiker aanmaken'; _editGebId = null;
      renderInstGebruikers();
    } else { errEl.textContent = apiErrorMessage(j, 'Fout bij opslaan'); errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Opslaan'; }
  } catch(e) { errEl.textContent = networkErrorMessage(e); errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Opslaan'; }
}

// ──── Facturatie ────
async function renderInstFacturatie() {
  const el = document.getElementById('inst-content');
  el.innerHTML = `<div class="u42"><div class="spin u30"></div>${esc(t('common.loading'))}</div>`;
  const r = await apiFetchMeta('settings');
  const s = r.data || {};
  const vatVal = Number.isNaN(parseInt(s.default_vat_rate)) ? 21 : parseInt(s.default_vat_rate);
  el.innerHTML = `
    <div class="sec u48">Facturatie &amp; BTW</div>
    <div class="u108">
      <div><label class="lbl">Standaard BTW-tarief</label>
        <select class="inp" id="isf-vat">
          <option value="21" ${vatVal===21?'selected':''}>21%</option>
          <option value="6" ${vatVal===6?'selected':''}>6%</option>
          <option value="0" ${vatVal===0?'selected':''}>0% (vrijgesteld)</option>
        </select>
      </div>
      <div><label class="lbl">Betaaltermijn (dagen)</label><input class="inp" type="number" id="isf-days" value="${esc(String(s.payment_days||30))}"></div>
      <div><label class="lbl">Factuurnummer prefix</label><input class="inp" id="isf-fprefix" value="${esc(s.invoice_prefix||'F-')}"></div>
      <div><label class="lbl">Werkbonnummer prefix</label><input class="inp" id="isf-wprefix" value="${esc(s.workorder_prefix||'WO-')}"></div>
      <div><label class="lbl" for="isp-iban">${esc(t('settings.iban'))}</label><input class="inp" id="isf-iban" value="${esc(s.iban||'')}"></div>
      <div><label class="lbl">BIC</label><input class="inp" id="isf-bic" value="${esc(s.bic||'')}"></div>
      <div class="u1"><label class="lbl">Betalingsinstructie op factuur</label>
        <textarea class="inp u18" id="isf-note" rows="2">${esc(s.payment_note||'')}</textarea>
      </div>
    </div>
    <div id="isf-msg" class="u146"></div>
    <div class="u105">
      <button class="btn-g" data-action-click="renderInstFacturatie">Annuleren</button>
      <button class="btn-p" id="isf-btn" data-action-click="saveInstFacturatie">Opslaan</button>
    </div>`;
}

export async function saveInstFacturatie() {
  const btn = document.getElementById('isf-btn');
  const msg = document.getElementById('isf-msg');
  btn.disabled = true; btn.textContent = t('common.saving');
  msg.style.display = 'none';
  const paymentDays = parseInt(document.getElementById('isf-days').value, 10);
  if (Number.isNaN(paymentDays) || paymentDays < 1 || paymentDays > 365) {
    msg.style.display = 'block'; msg.style.color = '#ef4444';
    msg.textContent = 'Betaaltermijn moet tussen 1 en 365 dagen liggen';
    btn.disabled = false; btn.textContent = t('common.save'); return;
  }
  const payload = {
    default_vat_rate: parseInt(document.getElementById('isf-vat').value),
    payment_days:     paymentDays,
    invoice_prefix:   document.getElementById('isf-fprefix').value.trim(),
    workorder_prefix: document.getElementById('isf-wprefix').value.trim(),
    iban:             document.getElementById('isf-iban').value.trim(),
    bic:              document.getElementById('isf-bic').value.trim(),
    payment_note:     document.getElementById('isf-note').value.trim(),
  };
  try {
    const r = await apiFetchRaw(`${API}/settings`, { method:'PUT', headers: { 'Content-Type': 'application/json' }, body:JSON.stringify(payload) });
    const j = await readJson(r);
    msg.style.display = 'block';
    if (isApiSuccess(r, j)) { msg.style.color = '#16a34a'; msg.textContent = '\u2713 Facturatie-instellingen opgeslagen'; }
    else { msg.style.color = '#ef4444'; msg.textContent = apiErrorMessage(j, 'Fout bij opslaan'); }
  } catch(e) { msg.style.display = 'block'; msg.style.color = '#ef4444'; msg.textContent = networkErrorMessage(e); }
  btn.disabled = false; btn.textContent = t('common.save');
}

// ──── Email ────
async function renderInstEmail() {
  const [eR, nR] = await Promise.all([apiFetchMeta('email/status'), apiFetchMeta('notifications/log?per_page=10')]);
  const em = eR.data || {};
  const notifs = (nR.data?.notifications) || [];
  const ok = em.available;
  document.getElementById('inst-content').innerHTML = `
    <div class="sec u48">E-mail &amp; notificaties</div>
    <div class="${ok ? 'u450' : 'u452'}">
      <span class="u61">${ok?'\u2705':'\u274c'}</span>
      <div>
        <div class="u85">${esc(em.provider||'E-mail')}</div>
        <div class="u79">${esc(em.message||'Status onbekend')}</div>
      </div>
    </div>
    <div class="u54">
      <div class="u92">
        <div class="u120">Notificaties</div>
        <div class="u230">
          <button class="btn-g u6" data-action-click="triggerAutomation" data-args-click='["notifications/process-reminders",{"$event":1}]'>\ud83d\udd14 Herinneringen uitvoeren</button>
          <button class="btn-g u6" data-action-click="renderInstEmail">\u21bb Vernieuwen</button>
        </div>
      </div>
      <div class="u92">
        <div class="u120">Test e-mail</div>
        <div class="u229">
          <div class="u267"><label class="lbl">Ontvanger</label><input class="inp" id="ise-to" type="email" placeholder="test@garage.be"></div>
          <button class="btn-p u6" id="ise-btn" data-action-click="sendInstTestEmail">Verstuur test</button>
        </div>
        <div id="ise-msg" class="u309"></div>
      </div>
    </div>
    <div class="sec u81">Recente notificaties</div>
    <table class="tbl">
      <thead><tr><th>Datum</th><th>Ontvanger</th><th>Onderwerp</th><th>Type</th><th>Status</th></tr></thead>
      <tbody>
        ${notifs.length ? notifs.map(n => `<tr>
            <td class="u291">${fmtDate(n.sent_at||n.created_at)}</td>
            <td class="u4">${esc(n.recipient_email||'\u2014')}</td>
            <td class="u4">${esc((n.subject||'').substring(0,45))}</td>
            <td class="u57">${esc(n.event_type||'\u2014')}</td>
            <td><span class="badge ${n.status==='SENT' ? 'u176' : 'u34'}">${esc(n.status)}</span></td>
          </tr>`).join('') : '<tr><td colspan="5" class="u192">Geen notificaties</td></tr>'}
      </tbody>
    </table>`;
}

export async function sendInstTestEmail() {
  const to = document.getElementById('ise-to').value.trim();
  const btn = document.getElementById('ise-btn');
  const msg = document.getElementById('ise-msg');
  msg.style.display = 'none';
  if (!to || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(to)) {
    msg.style.display = 'block'; msg.style.color = '#ef4444'; msg.textContent = t('settings.validEmail'); return;
  }
  btn.disabled = true; btn.textContent = 'Verzenden\u2026';
  const r = await apiFetch('email/send','','POST',{to, subject:'GaragePro test e-mail', body:'Dit is een testbericht vanuit Instellingen > E-mail & notificaties.'});
  msg.style.display = 'block';
  if (r?.success) { msg.style.color = '#16a34a'; msg.textContent = r.data?.message || '\u2713 Test e-mail verstuurd'; }
  else { msg.style.color = '#ef4444'; msg.textContent = r?.error?.message || r?.message || 'Fout bij verzenden van test e-mail'; }
  btn.disabled = false; btn.textContent = 'Verstuur test';
}

// ──── Automatie ────
async function renderInstAutomatie() {
  const r = await apiFetchMeta('automation/status');
  const data = r.data || {};
  const tasks = data.tasks || {};
  const health = data.cron_health || {};
  const summary = data.summary || {};
  const taskDefs = [
    ['keuring_reminder','\ud83d\udd14','Keuring Herinneringen','automation/keuring-reminders'],
    ['invoice_overdue_reminder','\ud83d\udcb6','Vervallen Facturen','automation/overdue-invoices'],
    ['contract_expiry_warning','\ud83d\udccb','Contract Verloop','automation/contract-expiry'],
    ['low_stock_alert','\ud83d\udce6','Lage Voorraad Alert','automation/low-stock'],
    ['backup','\ud83d\udcbe','Database Backup','automation/backup'],
  ];
  const hOk = health.status === 'ok';
  let html = `
    <div class="u5">
      <div class="sec u82">Automatie &amp; taken</div>
      <button class="btn-p" data-action-click="triggerAutomation" data-args-click='["automation/run",{"$event":1}]'>\u25b6 Alles uitvoeren</button>
    </div>
    <div class="u167">
      <div><div class="u11">Cron</div>
        <div class="${hOk ? 'u526' : 'u529'}">${hOk?'\u2705 Actief':'\u26a0\ufe0f Inactief'}</div></div>
      <div><div class="u11">Openst. facturen</div>
        <div class="u84">${summary.overdue_invoices||0}</div></div>
      <div><div class="u11">Lage voorraad</div>
        <div class="u84">${summary.low_stock_items||0} art.</div></div>
      <div><div class="u11">Verlopende contracten</div>
        <div class="u84">${summary.expiring_contracts||0}</div></div>
    </div>
    <div class="u101">`;
  taskDefs.forEach(([key, icon, label, endpoint]) => {
    const t = tasks[key] || {};
    const ok = t.last_status === 'SENT' || t.last_status === 'OK';
    const never = t.last_status === 'NEVER' || !t.last_status;
    const stCls = ok ? 'u176' : (never ? 'u480' : 'u485');
    html += `<div class="u166">
      <div class="u98"><span class="u325">${icon}</span>
        <div><div class="u49">${label}</div>
          <div class="u57">Laatste: ${t.last_run ? fmtDate(t.last_run) : 'Nooit uitgevoerd'}</div></div></div>
      <div class="u51">
        <span class="badge ${stCls}">${esc(t.last_status||'\u2014')}</span>
        <button class="btn-g u298" data-action-click="triggerAutomation" data-args-click='[${esc(JSON.stringify(endpoint))},{"$event":1}]'>\u25b6 Nu</button></div></div>`;
  });
  html += '</div>';
  document.getElementById('inst-content').innerHTML = html;
}

export async function triggerAutomation(endpoint, ev) {
  const btn = ev ? ev.target : event.target;
  const orig = btn.textContent;
  btn.disabled = true; btn.textContent = '\u2026';
  try {
    const r = await apiFetchRaw(`${API}/${endpoint}`, {method:'POST', headers: { 'Content-Type': 'application/json' }});
    const j = await readJson(r);
    btn.textContent = isApiSuccess(r, j) ? '\u2713' : '\u2717';
    if (!isApiSuccess(r, j)) btn.title = apiErrorMessage(j, 'Actie mislukt');
    setTimeout(() => { btn.textContent = orig; btn.disabled = false; }, 2500);
  } catch(e) { btn.textContent = '\u2717'; btn.disabled = false; }
}

// ──── Integraties ────
async function renderInstIntegraties() {
  if (!canSeeInstTab('integraties')) {
    document.getElementById('inst-content').innerHTML =
      `<div class="gp-warn" role="alert">${esc(t('common.forbidden'))}</div>`;
    return;
  }
  const [gR, eR, pR, cR, sR, dR, coR] = await Promise.all([
    apiFetchMeta('google/status'), apiFetchMeta('email/status'), apiFetchMeta('peppol/settings'),
    apiFetchMeta('carpass/settings'), apiFetchMeta('sepay/settings'), apiFetchMeta('div/settings'), apiFetchMeta('coda/settings'),
  ]);
  const g = gR.data||{}, em = eR.data||{}, p = pR.data||{}, cp = cR.data||{}, s = sR.data||{}, div = dR.data||{}, coda = coR.data||{};
  const codaAuto = coda.auto_match_enabled?.value === '1';
  const codaIban = coda.default_account_number?.value || '\u2014';
  const carpassActive = cp.is_active == 1;
  const sepayActive = s.is_active == 1;
  const peppolActive = p.is_active == 1;
  const divActive = div.is_active == 1;

  const carpassActions = carpassActive
    ? `<button class="btn-g u6" data-action-click="openCarpassSettings">Instellingen</button><button class="btn-g u6" data-action-click="testIntegration" data-args-click='["carpass/test",{"$event":1}]'>Test</button>`
    : `<button class="btn-p u6" data-action-click="openCarpassSettings">Verbinden</button>`;
  const sepayActions = sepayActive
    ? `<button class="btn-g u6" data-action-click="openSepaySettings">Instellingen</button><button class="btn-g u6" data-action-click="testIntegration" data-args-click='["sepay/test",{"$event":1}]'>Test</button>`
    : `<button class="btn-p u6" data-action-click="openSepaySettings">Verbinden</button>`;
  const peppolActions = peppolActive
    ? `<button class="btn-g u6" data-action-click="openPeppolSettings">Instellingen</button><button class="btn-g u6" data-action-click="testIntegration" data-args-click='["peppol/test",{"$event":1}]'>Test</button>`
    : `<button class="btn-p u6" data-action-click="openPeppolSettings">Verbinden</button>`;
  const divActions = divActive
    ? `<button class="btn-g u6" data-action-click="openDivSettings">Instellingen</button><button class="btn-g u6" data-action-click="testIntegration" data-args-click='["div/test",{"$event":1}]'>Test</button>`
    : `<button class="btn-p u6" data-action-click="openDivSettings">Verbinden</button>`;

  function integCard(icon, name, connected, detail, actionHtml) {
    const cardCls = connected ? 'u449' : 'u451';
    const badgeCls = connected ? 'u176' : 'u477';
    return `<div class="${cardCls}">
      <div class="u98"><span class="u61">${icon}</span>
        <div><div class="u85">${name}</div>
          <div class="u294">${esc(detail)}</div></div></div>
      <div class="u51"><span class="badge ${badgeCls}">${connected ? '\u2713 Verbonden' : 'Niet actief'}</span>${actionHtml || ''}</div></div>`;
  }

  const moduleScript = document.querySelector('script[type="module"][src]');
  const moduleSrc = moduleScript?.getAttribute('src') || '';
  const runtimeLabel = moduleSrc.includes('js/app.js')
    ? 'Modulaire frontend (frontend/js/app.js)'
    : (moduleSrc.includes('/assets/index-') ? 'Gebundelde frontend assets' : 'Onbekende runtime');
  const runtimeHint = moduleSrc || window.location.pathname;

  document.getElementById('inst-content').innerHTML = `
    <div class="sec u48">Integraties</div>
    <div class="u165">
      <div class="u296">Runtime check</div>
      <div class="u303">${esc(runtimeLabel)}</div>
      <div class="u292">${esc(runtimeHint)}</div>
    </div>
    <div class="u71">
      ${integCard('\ud83d\udcc5','Google Calendar', g.connected===true,
        g.connected ? `Verbonden als ${g.email||'\u2014'}` : 'Niet gekoppeld',
        g.connected ? `<button class="btn-g u6" data-action-click="triggerAutomation" data-args-click='["google/sync",{"$event":1}]'>Synchroniseer</button>` :
        `<button class="btn-p u6" data-action-click="connectGoogle" data-args-click='[{"$event":1}]'>Koppelen</button>`)}
      ${integCard('\ud83d\udce7','Gmail (E-mail)', em.available===true, em.message||'Status onbekend', '')}
      ${integCard('\ud83c\udff7\ufe0f','CarPass Belgi\u00eb', carpassActive,
        `Gebruiker: ${cp.username||'\u2014'} \u00b7 Bedrijf: ${cp.enterprise_number||'\u2014'} \u00b7 Sandbox: ${cp.sandbox?'Ja':'Nee'}`,
        carpassActions)}
      ${integCard('\ud83d\udcb3','Sepay (Online betalen)', sepayActive,
        `Login: ${s.login||'\u2014'} \u00b7 Terminal: ${s.terminal_id||'\u2014'} \u00b7 Auto-betaald: ${s.auto_mark_paid?'Ja':'Nee'}`,
        sepayActions)}
      ${integCard('\ud83d\udcc4','Peppol (E-facturatie)', peppolActive,
        `Peppol ID: ${p.peppol_id||'\u2014'} \u00b7 API key: ${p.has_api_key?'\u2713 Ingesteld':'Niet ingesteld'} \u00b7 Sandbox: ${p.sandbox?'Ja':'Nee'}`,
        peppolActions)}
      ${integCard('\ud83c\udfe6','CODA (Bankimport)', true,
        `Auto-match: ${codaAuto ? 'Ja' : 'Nee'} \u00b7 Standaard IBAN: ${codaIban}`,
        `<button class="btn-g u6" data-action-click="openCodaSettings">Instellingen</button><button class="btn-g u6" data-action-click="show" data-args-click='["kasboek",null]'>Open CODA</button>`)}
      ${integCard('\ud83d\ude97','DIV (Voertuiginschrijving)', divActive,
        div.webdiv_username ? `Gebruiker: ${div.webdiv_username} \u00b7 KBO: ${div.enterprise_number||'\u2014'} \u00b7 Paswoord: ${div.has_password?'\u2713 Ingesteld':'Niet ingesteld'}` : 'WebDIV portaal voor inschrijving van voertuigen',
        divActions)}
    </div>`;
}

export async function testIntegration(endpoint, ev) {
  const btn = ev ? ev.target : event.target;
  const orig = btn.textContent;
  btn.disabled = true; btn.textContent = '\u2026';
  try {
    const r = await apiFetchRaw(`${API}/${endpoint}`, {method:'POST', headers: { 'Content-Type': 'application/json' }});
    const j = await readJson(r);
    btn.textContent = isApiSuccess(r, j) ? '\u2713 OK' : '\u2717 Fout';
    btn.style.color = isApiSuccess(r, j) ? '#16a34a' : '#ef4444';
    if (!isApiSuccess(r, j)) btn.title = apiErrorMessage(j, 'Test mislukt');
    setTimeout(() => { btn.textContent = orig; btn.style.color = ''; btn.disabled = false; }, 3000);
  } catch(e) { btn.textContent = '\u2717'; btn.disabled = false; }
}

// ──── Integratie modals ────
export async function openDivSettings() {
  const r = await apiFetchMeta('div/settings'); const d = r.data||{};
  document.getElementById('div-ent').value  = d.enterprise_number||'';
  document.getElementById('div-user').value = d.webdiv_username||'';
  document.getElementById('div-pwd').value  = '';
  document.getElementById('div-pwd').placeholder = d.has_password ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022  (ongewijzigd)' : 'Wachtwoord';
  document.getElementById('div-active').checked = d.is_active==1;
  document.getElementById('div-err').textContent = '';
  window.openModal('mo-div-settings');
}
export async function saveDivSettings() {
  const errEl = document.getElementById('div-err'); errEl.textContent = '';
  const body = { enterprise_number:document.getElementById('div-ent').value.trim(), webdiv_username:document.getElementById('div-user').value.trim(), is_active:document.getElementById('div-active').checked?1:0 };
  const pwd = document.getElementById('div-pwd').value; if (pwd) body.webdiv_password = pwd;
  const btn = document.getElementById('div-save-btn'); btn.disabled=true; btn.textContent='\u2026';
  try { const r = await apiFetchRaw(`${API}/div/settings`,{method:'PUT',headers: { 'Content-Type': 'application/json' },body:JSON.stringify(body)}); const j=await readJson(r);
    if(isApiSuccess(r,j)){document.getElementById('mo-div-settings').classList.add('hidden');renderInstIntegraties();}else{errEl.textContent=apiErrorMessage(j,'Fout bij opslaan');}
  }catch(e){errEl.textContent=networkErrorMessage(e);}
  btn.disabled=false; btn.textContent='Opslaan';
}

export async function openSepaySettings() {
  const r = await apiFetchMeta('sepay/settings'); const d = r.data||{};
  document.getElementById('sepay-login').value=d.login||''; document.getElementById('sepay-terminal').value=d.terminal_id||'';
  document.getElementById('sepay-active').checked=d.is_active==1; document.getElementById('sepay-auto-paid').checked=!!d.auto_mark_paid;
  document.getElementById('sepay-err').textContent=''; window.openModal('mo-sepay-settings');
}
export async function saveSepaySettings() {
  const errEl=document.getElementById('sepay-err'); errEl.textContent='';
  const body={login:document.getElementById('sepay-login').value.trim(),terminal_id:document.getElementById('sepay-terminal').value.trim(),is_active:document.getElementById('sepay-active').checked?1:0,auto_mark_paid:document.getElementById('sepay-auto-paid').checked?1:0};
  const btn=document.getElementById('sepay-save-btn'); btn.disabled=true; btn.textContent='\u2026';
  try{const r=await apiFetchRaw(`${API}/sepay/settings`,{method:'PUT',headers: { 'Content-Type': 'application/json' },body:JSON.stringify(body)});const j=await readJson(r);
    if(isApiSuccess(r,j)){document.getElementById('mo-sepay-settings').classList.add('hidden');renderInstIntegraties();}else{errEl.textContent=apiErrorMessage(j,'Fout bij opslaan');}
  }catch(e){errEl.textContent=networkErrorMessage(e);}
  btn.disabled=false; btn.textContent='Opslaan';
}

export async function openCarpassSettings() {
  const r = await apiFetchMeta('carpass/settings'); const d = r.data||{};
  document.getElementById('carpass-ent').value=d.enterprise_number||''; document.getElementById('carpass-user').value=d.username||'';
  document.getElementById('carpass-pass').value=''; document.getElementById('carpass-active').checked=d.is_active==1;
  document.getElementById('carpass-sandbox').checked=!!d.sandbox; document.getElementById('carpass-err').textContent='';
  window.openModal('mo-carpass-settings');
}
export async function saveCarpassSettings() {
  const errEl=document.getElementById('carpass-err'); errEl.textContent='';
  const body={enterprise_number:document.getElementById('carpass-ent').value.trim(),username:document.getElementById('carpass-user').value.trim(),is_active:document.getElementById('carpass-active').checked?1:0,sandbox:document.getElementById('carpass-sandbox').checked?1:0};
  const password=document.getElementById('carpass-pass').value; if(password)body.password=password;
  const btn=document.getElementById('carpass-save-btn'); btn.disabled=true; btn.textContent='\u2026';
  try{const r=await apiFetchRaw(`${API}/carpass/settings`,{method:'PUT',headers: { 'Content-Type': 'application/json' },body:JSON.stringify(body)});const j=await readJson(r);
    if(isApiSuccess(r,j)){document.getElementById('mo-carpass-settings').classList.add('hidden');renderInstIntegraties();}else{errEl.textContent=apiErrorMessage(j,'Fout bij opslaan');}
  }catch(e){errEl.textContent=networkErrorMessage(e);}
  btn.disabled=false; btn.textContent='Opslaan';
}

export async function openPeppolSettings() {
  const r = await apiFetchMeta('peppol/settings'); const d = r.data||{};
  document.getElementById('peppol-id').value=d.peppol_id||'';
  document.getElementById('peppol-key').value=''; document.getElementById('peppol-active').checked=d.is_active==1;
  document.getElementById('peppol-sandbox').checked=!!d.sandbox; document.getElementById('peppol-err').textContent='';
  window.openModal('mo-peppol-settings');
}
export async function savePeppolSettings() {
  const errEl=document.getElementById('peppol-err'); errEl.textContent='';
  const body={peppol_id:document.getElementById('peppol-id').value.trim(),is_active:document.getElementById('peppol-active').checked?1:0,sandbox:document.getElementById('peppol-sandbox').checked?1:0};
  const key=document.getElementById('peppol-key').value.trim(); if(key)body.api_key=key;
  const btn=document.getElementById('peppol-save-btn'); btn.disabled=true; btn.textContent='\u2026';
  try{const r=await apiFetchRaw(`${API}/peppol/settings`,{method:'PUT',headers: { 'Content-Type': 'application/json' },body:JSON.stringify(body)});const j=await readJson(r);
    if(isApiSuccess(r,j)){document.getElementById('mo-peppol-settings').classList.add('hidden');renderInstIntegraties();}else{errEl.textContent=apiErrorMessage(j,'Fout bij opslaan');}
  }catch(e){errEl.textContent=networkErrorMessage(e);}
  btn.disabled=false; btn.textContent='Opslaan';
}

export async function openCodaSettings() {
  const r = await apiFetchMeta('coda/settings'); const s = r.data||{};
  const val = (key, def='') => s?.[key]?.value ?? def;
  document.getElementById('coda-auto-match').checked = val('auto_match_enabled','1')==='1';
  document.getElementById('coda-duplicate').checked = val('duplicate_check','1')==='1';
  document.getElementById('coda-ogm').checked = val('ogm_match_enabled','1')==='1';
  document.getElementById('coda-ref').checked = val('reference_match_enabled','1')==='1';
  document.getElementById('coda-amount').checked = val('amount_match_enabled','1')==='1';
  document.getElementById('coda-threshold').value = val('auto_reconcile_threshold','100');
  document.getElementById('coda-default-account').value = val('default_account_number','');
  document.getElementById('coda-match-days').value = val('amount_match_days','5');
  document.getElementById('coda-retention').value = val('retention_years','7');
  document.getElementById('coda-err').textContent=''; window.openModal('mo-coda-settings');
}
export async function saveCodaSettings() {
  const errEl=document.getElementById('coda-err'); const btn=document.getElementById('coda-save-btn'); errEl.textContent='';
  const threshold=parseInt(document.getElementById('coda-threshold').value||'100',10);
  const matchDays=parseInt(document.getElementById('coda-match-days').value||'5',10);
  const retentionYears=parseInt(document.getElementById('coda-retention').value||'7',10);
  if(Number.isNaN(threshold)||threshold<0||threshold>100){errEl.textContent='Auto-afstemming drempel moet tussen 0 en 100 liggen';return;}
  if(Number.isNaN(matchDays)||matchDays<1||matchDays>60){errEl.textContent='Bedrag match venster moet tussen 1 en 60 dagen liggen';return;}
  if(Number.isNaN(retentionYears)||retentionYears<7||retentionYears>20){errEl.textContent='Bewaartermijn moet tussen 7 en 20 jaar liggen';return;}
  const payload={auto_match_enabled:document.getElementById('coda-auto-match').checked?'1':'0',duplicate_check:document.getElementById('coda-duplicate').checked?'1':'0',ogm_match_enabled:document.getElementById('coda-ogm').checked?'1':'0',reference_match_enabled:document.getElementById('coda-ref').checked?'1':'0',amount_match_enabled:document.getElementById('coda-amount').checked?'1':'0',auto_reconcile_threshold:String(threshold),default_account_number:document.getElementById('coda-default-account').value.trim(),amount_match_days:String(matchDays),retention_years:String(retentionYears)};
  btn.disabled=true; btn.textContent='\u2026';
  try{const r=await apiFetchRaw(`${API}/coda/settings`,{method:'PUT',headers: { 'Content-Type': 'application/json' },body:JSON.stringify(payload)});const j=await readJson(r);
    if(isApiSuccess(r,j)){document.getElementById('mo-coda-settings').classList.add('hidden');renderInstIntegraties();}else{errEl.textContent=apiErrorMessage(j,'Fout bij opslaan');}
  }catch(e){errEl.textContent=networkErrorMessage(e);}
  btn.disabled=false; btn.textContent='Opslaan';
}

// ──── Backup ────
function renderInstBackup() {
  document.getElementById('inst-content').innerHTML = `
    <div class="sec u48">Backup &amp; data</div>
    <div class="u249">
      <div class="u93">
        <div class="u117">\ud83d\udce6 Database Export</div>
        <div class="u122">Volledige export van alle data (werkorders, klanten, facturen\u2026) als JSON.</div>
        <label class="u57" for="backup-password" data-i18n="settings.backupPassword">Bevestig met je huidige wachtwoord</label>
        <input type="password" id="backup-password" autocomplete="current-password" class="u261">
        <button data-action-click="downloadBackup" data-args-click='[{"$event":1}]' class="btn-p u261">\ud83d\udcbe Download backup</button>
      </div>
      <div class="u93">
        <div class="u117">\ud83d\udd12 GDPR &amp; Privacy</div>
        <div class="u122">Klantgegevens exporteren of verwijderen via de klantenkaart.</div>
        <button class="btn-g u4" data-action-click="show" data-args-click='["klanten",null]'>\u2192 Naar klanten</button>
      </div>
    </div>
    <div class="sec u81">Backup via automatie</div>
    <div class="u168">
      <div><div class="u49">\ud83d\udcbe Database Backup</div>
        <div class="u57">Handmatig een backup-taak uitvoeren</div></div>
      <button class="btn-p u4" data-action-click="triggerAutomation" data-args-click='["automation/backup",{"$event":1}]'>\u25b6 Backup starten</button>
    </div>`;
}

// ──── Systeem ────
async function renderInstSysteem() {
  const r = await apiFetchMeta('health');
  const h = r.data || {};
  const checks = h.checks || {};
  function checkRow(label, c) {
    if (!c) return '';
    const ok = c.status === 'ok';
    const extra = [c.version?c.version:null, c.latency_ms?Math.round(c.latency_ms)+'ms':null, c.free_mb?`${Math.round(c.free_mb/1024)}GB vrij (${c.used_pct}% gebruik)`:null, c.memory_limit?`Memory: ${c.memory_limit}`:null, c.pending!==undefined?`Queue: ${c.pending} pending / ${c.failed} failed`:null, c.message||null].filter(Boolean).join(' \u00b7 ');
    return `<div class="u237">
      <div><div class="u49">${label}</div>${extra?`<div class="u289">${esc(extra)}</div>`:''}</div>
      <span class="badge ${ok ? 'u176' : 'u34'}">${ok?'OK':'Probleem'}</span></div>`;
  }
  document.getElementById('inst-content').innerHTML = `
    <div class="u5">
      <div class="sec u82">Systeem &amp; gezondheid</div>
      <span class="badge ${h.status==='ok' ? 'u469' : 'u484'}">\u25cf ${h.status==='ok'?'Alles OK':'Probleem'}</span>
    </div>
    <div class="u356">
      ${checkRow('Database (MariaDB)', checks.database)}
      ${checkRow('PHP Runtime', checks.php)}
      ${checkRow('Schijfruimte', checks.disk)}
      ${checkRow('Upload map', checks.uploads?{...checks.uploads,status:checks.uploads.writable?'ok':'error'}:null)}
      ${checkRow('Job Queue', checks.job_queue)}
    </div>
    <div class="u285">Gemeten op ${fmtDate(h.timestamp)} \u00b7 responstijd: ${Math.round(h.response_ms||0)}ms</div>`;
}

// Register globals
window.initInstellingen = initInstellingen;

// ──── Audit-log (admin, defensief) ────
// Contract: GET audit-log?limit=50 → items met source
// (garage_register|peppol|invoice_email|security), entity_id,
// action, actor, created_at en error (alleen peppol).
async function renderInstAudit() {
  const el = document.getElementById('inst-content');
  el.innerHTML = `<div class="sec u48">${esc(t('settings.tabAudit'))}</div><div class="u42"><div class="spin u30"></div>${esc(t('common.loading'))}</div>`;
  try {
    const r = await apiFetchRaw(`${API}/audit-log?limit=50`,
      {});
    if (r.status === 404) {
      el.innerHTML = `<div class="sec u48">${esc(t('settings.tabAudit'))}</div>
        <div class="gp-warn">Het audit-log is nog niet beschikbaar op de server (endpoint ontbreekt).</div>`;
      return;
    }
    if (r.status === 403) {
      el.innerHTML = `<div class="sec u48">${esc(t('settings.tabAudit'))}</div>
        <div class="gp-warn">Alleen een beheerder kan het audit-log bekijken.</div>`;
      return;
    }
    const j = await readJson(r);
    if (!isApiSuccess(r, j)) {
      el.innerHTML = `<div class="sec u48">${esc(t('settings.tabAudit'))}</div>
        <div class="gp-err" role="alert">${esc(apiErrorMessage(j, 'Audit-log laden mislukt.'))}</div>`;
      return;
    }
    const items = j.data?.items || j.data || j.items || [];
    const list = Array.isArray(items) ? items : [];
    el.innerHTML = `<div class="sec u48">${esc(t('settings.tabAudit'))}</div>
      ${list.length ? `<table class="tbl"><thead><tr><th>${esc(t('common.when'))}</th><th>${esc(t('common.source'))}</th><th>${esc(t('common.user'))}</th><th>${esc(t('common.action'))}</th><th>${esc(t('common.item'))}</th><th>${esc(t('common.error'))}</th></tr></thead>
      <tbody>${list.map(x => `<tr>
        <td class="u8">${fmtDate(x.created_at || x.timestamp)}</td>
        <td>${esc(x.source || '—')}</td>
        <td>${esc(x.user_name || x.user || x.actor || '—')}</td>
        <td>${esc(x.action || x.event || '—')}</td>
        <td>${esc([x.entity || x.resource || x.model, x.entity_id ?? x.resource_id].filter(v => v !== null && v !== undefined && v !== '').join(' #') || '—')}</td>
        <td class="u4">${esc(x.error || (typeof (x.details || x.description) === 'string'
          ? (x.details || x.description)
          : JSON.stringify(x.details || x.description || '')) || '—')}</td>
      </tr>`).join('')}</tbody></table>`
      : `<div class="gp-plate-hint">${esc(t('settings.noAudit'))}</div>`}`;
  } catch (e) {
    el.innerHTML = `<div class="sec u48">${esc(t('settings.tabAudit'))}</div>
      <div class="gp-err" role="alert">${esc(networkErrorMessage(e))}</div>`;
  }
}


// ──── Online boeken (booking-instellingen) ────
// Contract (SettingsController-allowlist + OnlineBookingService):
// GET/PUT /api/v1/settings met booking_enabled (0/1),
// booking_open_time / booking_close_time (HH:MM),
// booking_slot_minutes, booking_capacity_per_slot.
// Backend valideert: slot 15–480 min, capaciteit 1–50,
// opening < sluiting en slot past in het venster (422 met
// veld-fouten in error.details). De UI spiegelt dat client-side,
// zodat de gebruiker de fout meteen bij het veld ziet.
let _bookingSaving = false;

function bookingSettingsFrom(s) {
  const time = (v, dflt) => {
    const m = String(v ?? '').match(/^([01][0-9]|2[0-3]):[0-5][0-9]/);
    return m ? m[0] : dflt;
  };
  const slot = parseInt(s?.booking_slot_minutes, 10);
  const cap = parseInt(s?.booking_capacity_per_slot, 10);
  return {
    // Ontbrekend/null = aan (zelfde default als de service).
    enabled: s?.booking_enabled === undefined || s?.booking_enabled === null
      ? true : Number(s.booking_enabled) !== 0,
    open: time(s?.booking_open_time, '08:00'),
    close: time(s?.booking_close_time, '17:00'),
    slot: Number.isFinite(slot) && slot >= 15 && slot <= 480 ? slot : 60,
    capacity: Number.isFinite(cap) ? Math.min(50, Math.max(1, cap)) : 2,
  };
}

function bookingSummaryText(v) {
  return v.enabled
    ? t('bookingSettings.summary', { open: v.open, close: v.close, slot: v.slot, capacity: v.capacity })
    : t('bookingSettings.disabledSummary');
}

export async function renderInstBooking() {
  const el = document.getElementById('inst-content');
  el.innerHTML = `<div class="u42"><div class="spin u30"></div>${esc(t('common.loading'))}</div>`;
  const r = await apiFetchMeta('settings');
  if (!r || r.success === false) {
    el.innerHTML = `
      <div class="sec u48">${esc(t('bookingSettings.title'))}</div>
      <div class="gp-err" role="alert">${esc(t('bookingSettings.loadFailed'))}</div>
      <div class="u105"><button class="btn-g" data-action-click="renderInstBooking">${esc(t('common.retry'))}</button></div>`;
    return;
  }
  const v = bookingSettingsFrom(r.data || {});
  el.innerHTML = `
    <div class="sec u48">${esc(t('bookingSettings.title'))}</div>
    <p class="gp-plate-hint">${esc(t('bookingSettings.intro'))}</p>
    <div class="u108">
      <div class="u1">
        <label class="lbl" for="isb-enabled">
          <input type="checkbox" id="isb-enabled" ${v.enabled ? 'checked' : ''} aria-describedby="isb-enabled-hint">
          ${esc(t('bookingSettings.enabled'))}
        </label>
        <div class="gp-plate-hint" id="isb-enabled-hint">${esc(t('bookingSettings.enabledHint'))}</div>
      </div>
      <div>
        <label class="lbl" for="isb-open">${esc(t('bookingSettings.openTime'))}</label>
        <input class="inp" type="time" id="isb-open" value="${esc(v.open)}" required>
      </div>
      <div>
        <label class="lbl" for="isb-close">${esc(t('bookingSettings.closeTime'))}</label>
        <input class="inp" type="time" id="isb-close" value="${esc(v.close)}" required>
      </div>
      <div>
        <label class="lbl" for="isb-slot">${esc(t('bookingSettings.slotMinutes'))}</label>
        <input class="inp" type="number" id="isb-slot" min="15" max="480" step="5"
          value="${esc(String(v.slot))}" aria-describedby="isb-slot-hint" required>
        <div class="gp-plate-hint" id="isb-slot-hint">${esc(t('bookingSettings.slotHint'))}</div>
      </div>
      <div>
        <label class="lbl" for="isb-capacity">${esc(t('bookingSettings.capacity'))}</label>
        <input class="inp" type="number" id="isb-capacity" min="1" max="50" step="1"
          value="${esc(String(v.capacity))}" aria-describedby="isb-capacity-hint" required>
        <div class="gp-plate-hint" id="isb-capacity-hint">${esc(t('bookingSettings.capacityHint'))}</div>
      </div>
    </div>
    <p class="gp-plate-hint" id="isb-summary">${esc(bookingSummaryText(v))}</p>
    <div id="isb-msg" class="u146" role="alert"></div>
    <div class="u105">
      <button class="btn-g" data-action-click="renderInstBooking">${esc(t('common.cancel'))}</button>
      <button class="btn-p" id="isb-btn" data-action-click="saveInstBooking">${esc(t('bookingSettings.save'))}</button>
    </div>`;
}

export async function saveInstBooking() {
  if (_bookingSaving) return; // dubbele submit (dubbelklik/Enter)
  const btn = document.getElementById('isb-btn');
  const msg = document.getElementById('isb-msg');
  if (!btn || !msg) return;
  const showError = (text) => {
    msg.style.display = 'block'; msg.style.color = '#ef4444';
    msg.textContent = text;
  };
  const enabled = document.getElementById('isb-enabled').checked;
  const open = document.getElementById('isb-open').value;
  const close = document.getElementById('isb-close').value;
  const slot = parseInt(document.getElementById('isb-slot').value, 10);
  const capacity = parseInt(document.getElementById('isb-capacity').value, 10);

  // Client-validatie spiegelt het effectieve backend-gedrag, zodat
  // een 422 of stille terugval naar defaults niet nodig is.
  const timeRe = /^([01][0-9]|2[0-3]):[0-5][0-9]$/;
  if (!timeRe.test(open) || !timeRe.test(close)) { showError(t('bookingSettings.errTimeFormat')); return; }
  if (close <= open) { showError(t('bookingSettings.errCloseAfterOpen')); return; }
  if (!Number.isInteger(slot) || slot < 15 || slot > 480) { showError(t('bookingSettings.errSlot')); return; }
  if (!Number.isInteger(capacity) || capacity < 1 || capacity > 50) { showError(t('bookingSettings.errCapacity')); return; }
  const toMin = (s) => Number(s.slice(0, 2)) * 60 + Number(s.slice(3, 5));
  if (slot > toMin(close) - toMin(open)) { showError(t('bookingSettings.errSlotTooLong')); return; }

  _bookingSaving = true;
  btn.disabled = true; btn.textContent = t('bookingSettings.saving');
  msg.style.display = 'none';
  try {
    const r = await apiFetchRaw(`${API}/settings`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        booking_enabled: enabled ? 1 : 0,
        booking_open_time: open,
        booking_close_time: close,
        booking_slot_minutes: slot,
        booking_capacity_per_slot: capacity,
      }),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = bookingSettingsFrom(j.data || {
        booking_enabled: enabled ? 1 : 0, booking_open_time: open,
        booking_close_time: close, booking_slot_minutes: slot,
        booking_capacity_per_slot: capacity,
      });
      const summary = document.getElementById('isb-summary');
      if (summary) summary.textContent = bookingSummaryText(saved);
      msg.style.display = 'block'; msg.style.color = '#16a34a';
      msg.textContent = '✓ ' + t('bookingSettings.saved');
    } else if (r.status === 422) {
      // Backend-melding noemt het veld (bv. "booking_slot_minutes
      // moet 15-480 zijn"): vertaal naar een nette veldmelding in
      // de gekozen taal i.p.v. de ruwe veldnaam te tonen.
      const raw = String(j?.error?.message || j?.message || '');
      // Kruiscontroles eerst: die noemen ook een veldnaam, maar
      // de melding gaat over de combinatie, niet het formaat.
      if (/vóór de sluitingstijd/.test(raw)) { showError(t('bookingSettings.errCloseAfterOpen')); return; }
      if (/past niet in het venster/.test(raw)) { showError(t('bookingSettings.errSlotTooLong')); return; }
      const fieldErrors = {
        booking_open_time: 'bookingSettings.errTimeFormat',
        booking_close_time: 'bookingSettings.errTimeFormat',
        booking_slot_minutes: 'bookingSettings.errSlot',
        booking_capacity_per_slot: 'bookingSettings.errCapacity',
        booking_enabled: 'bookingSettings.saveFailed',
      };
      const field = Object.keys(fieldErrors).find(f => raw.includes(f));
      showError(t(field ? fieldErrors[field] : 'bookingSettings.saveFailed'));
    } else {
      showError(apiErrorMessage(j, t('bookingSettings.saveFailed')));
    }
  } catch (e) {
    showError(networkErrorMessage(e));
  } finally {
    _bookingSaving = false;
    btn.disabled = false; btn.textContent = t('bookingSettings.save');
  }
}


window.showInstTab = showInstTab;
window.saveInstProfiel = saveInstProfiel;
window.renderInstBooking = renderInstBooking;
window.saveInstBooking = saveInstBooking;
window.saveInstFacturatie = saveInstFacturatie;
window.saveWerkplaatsSettings = saveWerkplaatsSettings;
window.openNewGebruiker = openNewGebruiker;
window.saveNewGebruiker = saveNewGebruiker;
window.saveGebruiker = saveGebruiker;
window.openEditGebruiker = openEditGebruiker;
window.saveEditGebruiker = saveEditGebruiker;
window.renderInstProfiel = renderInstProfiel;
window.renderInstFacturatie = renderInstFacturatie;
window.renderInstEmail = renderInstEmail;
window.sendInstTestEmail = sendInstTestEmail;
window.triggerAutomation = triggerAutomation;
window.connectGoogle = async function connectGoogle(ev) {
  // /google/auth vereist een Bearer-token; een gewone link geeft 401.
  // Haal de OAuth-URL geauthenticeerd op en open die daarna.
  const btn = ev?.target;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchMeta('google/auth');
    const url = r?.data?.auth_url;
    // Alleen https-URL's openen (geen javascript:/data: uit een
    // gecompromitteerde of foute API-response) en zonder opener-toegang.
    if (url && /^https:\/\//i.test(url)) window.open(url, '_blank', 'noopener,noreferrer');
    else alert(apiErrorMessage(r, 'Google-koppeling kon niet gestart worden'));
  } catch (e) {
    alert(networkErrorMessage(e));
  }
  if (btn) btn.disabled = false;
};
window.testIntegration = testIntegration;
window.openDivSettings = openDivSettings;
window.saveDivSettings = saveDivSettings;
window.openSepaySettings = openSepaySettings;
window.saveSepaySettings = saveSepaySettings;
window.openCarpassSettings = openCarpassSettings;
window.saveCarpassSettings = saveCarpassSettings;
window.openPeppolSettings = openPeppolSettings;
window.savePeppolSettings = savePeppolSettings;
window.openCodaSettings = openCodaSettings;
window.saveCodaSettings = saveCodaSettings;


export async function downloadBackup(ev) {
  ev?.preventDefault();
  const btn = ev?.target?.closest?.('button, a');
  if (btn?.disabled) return;
  if (btn) btn.disabled = true;
  const pwField = document.getElementById('backup-password');
  const currentPassword = pwField?.value || '';
  if (!currentPassword) { alert(t('tfa.reauthFailed')); pwField?.focus(); return; }
  try {
    const r = await apiFetchRaw(`${API}/backup`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ current_password: currentPassword }),
    });
    if (pwField) pwField.value = '';
    if (!r.ok) {
      alert(r.status === 401 ? t('tfa.reauthFailed') : t('msg.backupFailed'));
      return;
    }
    const backupType = (r.headers.get('content-type') || '').toLowerCase();
    if (backupType && !backupType.includes('json')
        && !backupType.includes('octet-stream')) {
      alert(t('msg.backupFailed')); return;
    }
    // Download de backup zelf (data), niet de API-envelop, zodat
    // het bestand ongewijzigd naar /restore teruggestuurd kan
    // worden (met current_password erbij).
    const payload = await r.json();
    const blob = new Blob(
      [JSON.stringify(payload?.data ?? payload, null, 2)],
      { type: 'application/json' }
    );
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'garagepro-backup.json';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 5000);
  } catch (e) {
    alert(t('msg.backupConnFailed'));
  } finally {
    if (btn) btn.disabled = false;
  }
}
window.downloadBackup = downloadBackup;
