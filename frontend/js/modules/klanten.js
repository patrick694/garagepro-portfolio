/**
 * GaragePro — Klanten Module
 * Customer list, detail view with tabs, filter, create/edit.
 *
 * @module modules/klanten
 */

import { API, allWO, allKlanten, allFacturen, DATA } from '../state.js';
import { apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, fmtEur, initials, woStatusBadge, invStatusBadge, isValidEmailAddress, vinHTML } from '../utils.js';
import { beErrorMessage, downloadResponseBlob, guardStart, guardEnd } from './wetgeving.js';
import { t } from '../i18n.js';

let _selectedKlantId = null;
let _klantQuery = '';

export function renderKlanten(list) {
  if (list === undefined && _klantQuery) {
    renderKlanten(allKlanten.filter(k => JSON.stringify(k).toLowerCase().includes(_klantQuery)));
    return;
  }
  const klanten = list || allKlanten;
  document.getElementById('klanten-subtitle').textContent =
    t(klanten.length === 1 ? 'customers.countOne' : 'customers.countMany', { count: klanten.length });
  document.getElementById('klanten-list-header').textContent = `${t('customers.title')} (${klanten.length})`;

  document.getElementById('klanten-list').innerHTML = (klanten.length
    ? klanten.slice(0,100).map(k => `
    <div class="kl-item ${k.id == _selectedKlantId ? 'active' : ''}" tabindex="0" role="button" data-action-click="showKlant" data-args-click='[${Number(k.id)||0}]'>
      <div class="u49">${esc(k.name)}</div>
      ${k.email ? `<div class="u2">${esc(k.email)}</div>` : ''}
      ${k.phone ? `<div class="u119">${esc(k.phone)}</div>` : ''}
    </div>`).join('')
      + (klanten.length > 100
        ? `<div class="u69">${esc(t('customers.first100', { count: klanten.length }))}</div>` : '')
    : `<div class="u69">${esc(t('customers.none'))}</div>`);

  if (!list) {
    // Refresh mag de geopende klant niet terugzetten naar de eerste;
    // alleen bij eerste render (of als de klant verdwenen is) kiezen.
    const keep = klanten.find(k => k.id == _selectedKlantId);
    if (keep) showKlant(keep.id);
    else if (klanten.length > 0) showKlant(klanten[0].id);
    else {
      _selectedKlantId = null;
      document.getElementById('klant-detail').innerHTML =
        `<div class="u69">${esc(t('customers.empty'))}</div>`;
    }
  }
}

export function showKlant(id) {
  const k = allKlanten.find(x => x.id == id);
  if (!k) return;
  _selectedKlantId = k.id;
  document.querySelectorAll('#klanten-list .kl-item').forEach(el => {
    let active = false;
    try { active = JSON.parse(el.dataset.argsClick || '[]')[0] == id; } catch (_) { /* geen args */ }
    el.classList.toggle('active', active);
  });

  const ini = initials(k.name);
  const klantVtg   = (DATA.voertuigen||[]).filter(v => v.customer_id == id);
  const klantWO    = allWO.filter(w => w.customer_id == id);
  const klantFact  = allFacturen.filter(f => f.customer_id == id);
  const openAmt    = klantFact.filter(f => ['concept','open','verstuurd','deels_betaald','vervallen'].includes(f.payment_status)).reduce((s,f)=>s+parseFloat(f.total_amount||f.total||0),0);

  const tabClass = (active) => `class="${active ? 'u536' : 'u535'}"`;

  document.getElementById('klant-detail').innerHTML = `
    <div class="u390">
      <div class="u241">
        <div class="u223">
          <div class="u435">${esc(ini)}</div>
          <div>
            <div class="u83">${esc(k.name)}</div>
            <div class="u8">Klant #${k.id}${k.customer_number ? ' \xb7 '+esc(k.customer_number) : ''}</div>
          </div>
        </div>
        <div class="u9"><button class="btn-g" data-action-click="gdprExportKlant" data-args-click='[${Number(k.id)||0},{"$this":1}]'>GDPR-export</button><button class="btn-g" data-action-click="gdprAnonimiseerKlant" data-args-click='[${Number(k.id)||0},{"$this":1}]'>Anonimiseer</button><button class="btn-g" data-action-click="openEditKlant" data-args-click='[${Number(k.id)||0}]'>Bewerken</button><button class="btn-g" data-action-click="openNewVoertuig" data-args-click='[${Number(k.id)||0}]'>+ Voertuig</button><button class="btn-p" data-action-click="openNewWOForKlant" data-args-click='[${Number(k.id)||0}]'>+ Werkorder</button></div>
      </div>
      <div class="u102">
        <button data-action-click="showKlantTab" data-args-click='["info"]'        id="ktab-info"        ${tabClass(true)}>Info</button>
        <button data-action-click="showKlantTab" data-args-click='["voertuigen"]'  id="ktab-voertuigen"  ${tabClass(false)}>Voertuigen (${klantVtg.length})</button>
        <button data-action-click="showKlantTab" data-args-click='["werkorders"]'  id="ktab-werkorders"  ${tabClass(false)}>Werkorders (${klantWO.length})</button>
        <button data-action-click="showKlantTab" data-args-click='["facturen"]'    id="ktab-facturen"    ${tabClass(false)}>Facturen (${klantFact.length})</button>
      </div>
    </div>
    <div id="klant-tab-content">
      <div class="u140">
        <div><div class="lbl">Email</div><div class="u3">${esc(k.email||'\u2014')}</div></div>
        <div><div class="lbl">Telefoon</div><div class="u3">${esc(k.phone||'\u2014')}</div></div>
        <div><div class="lbl">Adres</div><div class="u3">${esc([k.address,k.postal_code,k.city].filter(Boolean).join(', ')||'\u2014')}</div></div>
        <div><div class="lbl">BTW-nummer</div><div class="u3">${esc(k.vat_number||'\u2014')}</div></div>
        <div><div class="lbl">Land</div><div class="u3">${esc(k.country||'Belgi\xeb')}</div></div>
        <div><div class="lbl">Status</div><div class="u3">${k.is_active ? '<span class="badge u32">Actief</span>' : '<span class="badge u34">Inactief</span>'}</div></div>
        ${openAmt > 0 ? `<div class="u1"><div class="lbl">Openstaand saldo</div><div class="u127">${fmtEur(openAmt)}</div></div>` : ''}
        ${k.notes ? `<div class="u1"><div class="lbl">Notities</div><div class="u124">${esc(k.notes)}</div></div>` : ''}
      </div>
    </div>`;

  document.getElementById('klant-detail')._klantData = {k, klantVtg, klantWO, klantFact};
}

export function showKlantTab(tab) {
  const el = document.getElementById('klant-detail');
  const data = el._klantData;
  if (!data) return;
  const {k, klantVtg, klantWO, klantFact} = data;

  ['info','voertuigen','werkorders','facturen'].forEach(t => {
    const btn = document.getElementById(`ktab-${t}`);
    if (!btn) return;
    const active = t === tab;
    btn.style.fontWeight  = active ? 700 : 400;
    btn.style.background  = active ? '#D4AF37' : 'transparent';
    btn.style.color       = active ? '#1a1a1a' : '#aaa';
  });

  const tc = document.getElementById('klant-tab-content');
  if (tab === 'info') {
    const openAmt = klantFact.filter(f => ['concept','open','verstuurd','deels_betaald','vervallen'].includes(f.payment_status)).reduce((s,f)=>s+parseFloat(f.total_amount||f.total||0),0);
    tc.innerHTML = `<div class="u140">
      <div><div class="lbl">Email</div><div class="u3">${esc(k.email||'\u2014')}</div></div>
      <div><div class="lbl">Telefoon</div><div class="u3">${esc(k.phone||'\u2014')}</div></div>
      <div><div class="lbl">Adres</div><div class="u3">${esc([k.address,k.postal_code,k.city].filter(Boolean).join(', ')||'\u2014')}</div></div>
      <div><div class="lbl">BTW-nummer</div><div class="u3">${esc(k.vat_number||'\u2014')}</div></div>
      ${openAmt > 0 ? `<div class="u1"><div class="lbl">Openstaand saldo</div><div class="u127">${fmtEur(openAmt)}</div></div>` : ''}
      ${k.notes ? `<div class="u1"><div class="lbl">Notities</div><div class="u124">${esc(k.notes)}</div></div>` : ''}
    </div>`;
  } else if (tab === 'voertuigen') {
    tc.innerHTML = `<div class="u389">` + (klantVtg.length
      ? klantVtg.map(v => `<div class="u238" data-action-click="vtOpenDetail" data-args-click='[${Number(v.id)||0}]'>
          <div>
            <div class="u29">${esc(v.license_plate||'\u2014')}</div>
            <div class="u123">${esc(v.make||'')} ${esc(v.model||'')}${v.year?' ('+esc(v.year)+')':''}</div>
            <div>${vinHTML(v, { missing: true })}</div>
          </div>
          <div class="u414">
            ${v.fuel_type ? `<div class="u423">${esc(v.fuel_type)}</div>` : ''}
            ${v.mileage   ? `<div>${parseInt(v.mileage).toLocaleString()} km</div>` : ''}
          </div>
        </div>`).join('')
      : '<div class="u69">Geen voertuigen geregistreerd</div>') + `</div>`;
  } else if (tab === 'werkorders') {
    tc.innerHTML = klantWO.length
      ? `<table class="tbl"><thead><tr><th>WO#</th><th>Status</th><th>Omschrijving</th><th>Datum</th><th>Kostprijs</th></tr></thead><tbody>
          ${klantWO.map(w => `<tr class="u27" data-action-click="openWO" data-args-click='[${Number(w.id)||0}]'>
            <td class="u29">${esc(w.workorder_number||'#'+w.id)}</td>
            <td>${woStatusBadge(w.status)}</td>
            <td class="u4">${esc((w.description||'\u2014').substring(0,40))}</td>
            <td class="u8">${fmtDate(w.created_at)}</td>
            <td class="u12">${fmtEur(w.total_cost||w.actual_cost)}</td>
          </tr>`).join('')}
        </tbody></table>`
      : '<div class="u69">Geen werkorders gevonden</div>';
  } else if (tab === 'facturen') {
    tc.innerHTML = klantFact.length
      ? `<table class="tbl"><thead><tr><th>Factuur#</th><th>Datum</th><th>Totaal</th><th>Status</th></tr></thead><tbody>
          ${klantFact.map(f => `<tr class="u27" data-action-click="openFactuurDetail" data-args-click='[${Number(f.id)||0}]'>
            <td class="u29">${esc(f.invoice_number||'#'+f.id)}</td>
            <td class="u8">${fmtDate(f.issue_date)}</td>
            <td class="u12">${fmtEur(f.total_amount||f.total)}</td>
            <td>${invStatusBadge(f.payment_status)}</td>
          </tr>`).join('')}
        </tbody></table>`
      : '<div class="u69">Geen facturen gevonden</div>';
  }
}

export function filterKlanten(q) {
  _klantQuery = String(q || '').toLowerCase();
  renderKlanten();
}

export function openNewKlant() {
  document.getElementById('nkl-id').value = '';
  document.getElementById('nkl-title').textContent = 'Nieuwe Klant';
  document.getElementById('nkl-save-btn').textContent = 'Klant aanmaken';
  document.getElementById('nkl-type').value = 'particulier';
  ['nkl-naam','nkl-voornaam','nkl-bedrijf','nkl-email','nkl-phone','nkl-adres','nkl-postcode','nkl-gemeente','nkl-vat','nkl-note'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nkl-land').value = 'Belgi\xeb';
  document.getElementById('nkl-gdpr').checked = false;
  document.getElementById('nkl-err').style.display = 'none';
  const next = document.getElementById('nkl-next');
  if (next) { next.classList.add('hidden'); next.innerHTML = ''; }
  nklToggleType();
  window.openModal('mo-new-klant');
}

export function openEditKlant(id) {
  const k = allKlanten.find(x => x.id == id);
  if (!k) return;
  document.getElementById('nkl-id').value = k.id;
  document.getElementById('nkl-title').textContent = 'Klant bewerken';
  document.getElementById('nkl-save-btn').textContent = 'Wijzigingen opslaan';
  document.getElementById('nkl-type').value = k.type || 'particulier';
  document.getElementById('nkl-naam').value = k.name || '';
  document.getElementById('nkl-voornaam').value = k.first_name || '';
  document.getElementById('nkl-bedrijf').value = k.company_name || '';
  document.getElementById('nkl-email').value = k.email || '';
  document.getElementById('nkl-phone').value = k.phone || '';
  document.getElementById('nkl-adres').value = k.address || '';
  document.getElementById('nkl-postcode').value = k.postal_code || '';
  document.getElementById('nkl-gemeente').value = k.city || '';
  document.getElementById('nkl-land').value = k.country || 'Belgi\xeb';
  document.getElementById('nkl-vat').value = k.vat_number || '';
  document.getElementById('nkl-note').value = k.notes || '';
  document.getElementById('nkl-gdpr').checked = !!k.gdpr_consent;
  document.getElementById('nkl-err').style.display = 'none';
  nklToggleType();
  window.openModal('mo-new-klant');
}

export function nklToggleType() {
  const isBedrijf = document.getElementById('nkl-type').value === 'zakelijk';
  document.getElementById('nkl-row-vat').style.display = isBedrijf ? '' : 'none';
}

export async function saveKlant() {
  const id = document.getElementById('nkl-id').value;
  const naam = document.getElementById('nkl-naam').value.trim();
  const email = document.getElementById('nkl-email').value.trim();
  const errEl = document.getElementById('nkl-err');
  const btn = document.getElementById('nkl-save-btn');
  errEl.style.display = 'none';
  if (!naam) { errEl.textContent = 'Naam is verplicht'; errEl.style.display = 'block'; return; }
  if (email && !isValidEmailAddress(email)) { errEl.textContent = 'Geef een geldig e-mailadres in'; errEl.style.display = 'block'; return; }

  const payload = {
    name: naam,
    type: document.getElementById('nkl-type').value,
    first_name: document.getElementById('nkl-voornaam').value.trim() || undefined,
    company_name: document.getElementById('nkl-bedrijf').value.trim() || undefined,
    email: document.getElementById('nkl-email').value.trim() || undefined,
    phone: document.getElementById('nkl-phone').value.trim() || undefined,
    address: document.getElementById('nkl-adres').value.trim() || undefined,
    postal_code: document.getElementById('nkl-postcode').value.trim() || undefined,
    city: document.getElementById('nkl-gemeente').value.trim() || undefined,
    country: document.getElementById('nkl-land').value.trim() || 'Belgi\xeb',
    vat_number: document.getElementById('nkl-vat').value.trim() || undefined,
    notes: document.getElementById('nkl-note').value.trim() || undefined,
    gdpr_consent: document.getElementById('nkl-gdpr').checked ? 1 : 0,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true;
  btn.textContent = 'Opslaan\u2026';
  try {
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${API}/customers/${id}` : `${API}/customers`;
    const r = await apiFetchRaw(url, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.customer || j;
      if (id) {
        const idx = allKlanten.findIndex(x => x.id == id);
        if (idx >= 0) allKlanten[idx] = { ...allKlanten[idx], ...saved, ...payload };
      } else {
        const newKl = { id: saved.id || saved.customer_id || Date.now(), is_active: 1, ...payload, ...saved };
        allKlanten.unshift(newKl);
      }
      renderKlanten();
      if (id) {
        window.closeModal('mo-new-klant');
      } else {
        // GP-081: succes + vervolgactie i.p.v. stil sluiten.
        const newId = saved.id || saved.customer_id;
        const next = document.getElementById('nkl-next');
        btn.disabled = true;
        if (next && newId) {
          next.classList.remove('hidden');
          next.innerHTML = `
            <div class="gp-ok" role="status">✓ ${esc(t('intake.customerSaved', { name: naam }))}</div>
            <div class="gp-next-actions">
              <button class="btn-p" data-action-click="klantNextVoertuig" data-args-click='[${Number(newId)||0}]'>${esc(t('intake.nextVehicle'))}</button>
              <button class="btn-g" data-action-click="klantNextWO" data-args-click='[${Number(newId)||0}]'>${esc(t('intake.nextWorkorder'))}</button>
              <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-new-klant"]'>${esc(t('intake.nextClose'))}</button>
            </div>`;
          next.querySelector('button')?.focus();
        } else {
          window.closeModal('mo-new-klant');
        }
      }
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = id ? 'Wijzigingen opslaan' : 'Klant aanmaken';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = id ? 'Wijzigingen opslaan' : 'Klant aanmaken';
  }
}

// ── GDPR: export + anonimisering (defensief) ──
// Aangenomen: GET customers/{id}/gdpr-export (bestand),
// POST customers/{id}/gdpr-erase.
export async function gdprExportKlant(id, btn) {
  const key = `gdpr-export-${id}`;
  if (!guardStart(key)) return;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/customers/${id}/gdpr-export`,
      {});
    if (!r.ok) {
      const j = await readJson(r);
      alert(beErrorMessage(r.status, j, t('msg.gdprExportFailed')));
      return;
    }
    const type = r.headers.get('content-type') || '';
    const ext = type.includes('zip') ? 'zip' : 'json';
    await downloadResponseBlob(r, `klant-${id}-gdpr-export.${ext}`);
  } catch (e) {
    alert(networkErrorMessage(e));
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

export async function gdprAnonimiseerKlant(id, btn) {
  const key = `gdpr-anon-${id}`;
  if (!guardStart(key)) return;
  const klant = allKlanten.find(k => k.id == id);
  const naam = klant?.name || `klant #${id}`;
  if (!confirm(`Persoonsgegevens van ${naam} anonimiseren? Dit kan niet ongedaan worden gemaakt. Facturen blijven bewaard voor de boekhouding.`)) {
    guardEnd(key); return;
  }
  if (!confirm(t('msg.anonymiseConfirm2'))) {
    guardEnd(key); return;
  }
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/customers/${id}/gdpr-erase`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({}),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data?.customer || j.data || {};
      const idx = allKlanten.findIndex(k => k.id == id);
      if (idx >= 0) {
        allKlanten[idx] = { ...allKlanten[idx], ...saved,
          name: saved.name || 'Geanonimiseerde klant', email: saved.email || '',
          phone: saved.phone || '', address: saved.address || '' };
      }
      renderKlanten();
      alert(t('msg.anonymised'));
    } else {
      alert(beErrorMessage(r.status, j, t('msg.anonymiseFailed')));
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    alert(networkErrorMessage(e));
    if (btn) btn.disabled = false;
  } finally { guardEnd(key); }
}


export function klantNextVoertuig(klantId) {
  window.closeModal('mo-new-klant');
  window.openNewVoertuig(klantId);
}
export function klantNextWO(klantId) {
  window.closeModal('mo-new-klant');
  window.openNewWOForKlant(klantId);
}

// Register globals
window.renderKlanten = renderKlanten;
window.showKlant = showKlant;
window.showKlantTab = showKlantTab;
window.filterKlanten = filterKlanten;
window.openNewKlant = openNewKlant;
window.openEditKlant = openEditKlant;
window.nklToggleType = nklToggleType;
window.saveKlant = saveKlant;
window.klantNextVoertuig = klantNextVoertuig;
window.klantNextWO = klantNextWO;
window.gdprExportKlant = gdprExportKlant;
window.gdprAnonimiseerKlant = gdprAnonimiseerKlant;
