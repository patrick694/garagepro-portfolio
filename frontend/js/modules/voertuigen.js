/**
 * GaragePro — Voertuigen Module
 * Vehicle list, detail, filters, create.
 *
 * @module modules/voertuigen
 */

import { API, allWO, allKlanten, DATA } from '../state.js';
import { apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, woStatusBadge, formatPlateBE, normalizeVin, isValidVin, vinOf, vinHTML, truncatedRow, truncatedOption } from '../utils.js';
import { vinServerError } from './wetgeving.js';
import { t } from '../i18n.js';

let vtFilter = '', vtBrandstof = '';

export function renderVoertuigen(list) {
  if (list === undefined && (vtFilter || vtBrandstof)) { applyVtFilter(); return; }
  const vts = list !== undefined ? list : (DATA.voertuigen || []);
  const subtitleEl = document.getElementById('vt-subtitle');
  if (subtitleEl) subtitleEl.textContent = t(vts.length === 1 ? 'vehicles.countOne' : 'vehicles.countMany', { count: vts.length });
  const tbody = document.getElementById('vt-tbody');
  if (!tbody) return;
  if (!vts.length) {
    tbody.innerHTML = `<tr><td colspan="9" class="u7">${esc(t('vehicles.none'))}</td></tr>`;
    return;
  }
  const now = new Date();
  tbody.innerHTML = vts.slice(0, 200).map(v => {
    const klant = allKlanten.find(k => k.id == v.customer_id);
    const kd = v.keurings_datum ? new Date(v.keurings_datum) : null;
    const expired = kd && kd < now;
    const soon = kd && !expired && (kd - now) < 60 * 86400e3;
    const keurCell = !kd ? '<span class="u186">\u2014</span>'
      : expired ? `<span class="badge u179">\u26a0\ufe0f ${fmtDate(v.keurings_datum)}</span>`
      : soon    ? `<span class="badge u68">\ud83d\udd50 ${fmtDate(v.keurings_datum)}</span>`
                : `<span class="u8">${fmtDate(v.keurings_datum)}</span>`;
    const klantCell = klant
      ? `<span class="u28">${esc(klant.name)}</span>`
      : (v.customer_id ? `<span class="u94">#${v.customer_id}</span>` : '\u2014');
    return `<tr class="u27" data-action-click="vtOpenDetail" data-args-click='[${Number(v.id)||0}]'>
      <td>${plateHTML(v.license_plate)}</td>
      <td>${vinHTML(v, { label: false, missing: true })}</td>
      <td class="u12">${esc(v.make||'\u2014')} ${esc(v.model||'')}</td>
      <td class="u96">${esc(v.year||'\u2014')}</td>
      <td class="u125">${esc(v.fuel_type||'\u2014')}</td>
      <td class="u4">${v.mileage ? parseInt(v.mileage).toLocaleString()+' km' : '\u2014'}</td>
      <td>${klantCell}</td>
      <td>${keurCell}</td>
      <td data-action-click="__stop" data-args-click='[{"$event":1}]'><button class="btn-p u78" data-action-click="openNewWO" data-args-click='[${Number(v.id)||0}]'>+ WO</button></td>
    </tr>`;
  }).join('') + truncatedRow(200, vts.length, 9);
}

export function filterVoertuigen(q) { vtFilter = q.toLowerCase(); applyVtFilter(); }
export function filterVoertuigenBrandstof(b) { vtBrandstof = b; applyVtFilter(); }
function applyVtFilter() {
  let list = DATA.voertuigen || [];
  if (vtBrandstof) list = list.filter(v => (v.fuel_type||'').toLowerCase().includes(vtBrandstof));
  if (vtFilter) {
    const vinKey = normalizeVin(vtFilter);
    list = list.filter(v => JSON.stringify(v).toLowerCase().includes(vtFilter)
      || (vinKey.length >= 3 && vinOf(v).includes(vinKey)));
  }
  renderVoertuigen(list);
}

export function openNewVoertuig(preKlantId, prePlate, preVin) {
  const sel = document.getElementById('nvt-klant');
  sel.innerHTML = '<option value="">\u2014 Selecteer klant \u2014</option>' +
    allKlanten.slice(0,500).map(k => `<option value="${Number(k.id)||0}">${esc(k.name)}</option>`).join('') + truncatedOption(500, allKlanten.length);
  if (preKlantId) sel.value = preKlantId;
  ['nvt-kenteken','nvt-merk','nvt-model','nvt-vin','nvt-kleur','nvt-note'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nvt-brandstof').value = '';
  document.getElementById('nvt-jaar').value = '';
  document.getElementById('nvt-km').value = '';
  document.getElementById('nvt-keur').value = '';
  // Nummerplaat-intake: onbekende plaat vooraf ingevuld (Belgisch formaat).
  if (prePlate) document.getElementById('nvt-kenteken').value = formatPlateBE(prePlate);
  // Nummerplaat/VIN-intake: onbekend chassisnummer vooraf ingevuld.
  if (preVin) document.getElementById('nvt-vin').value = normalizeVin(preVin);
  document.getElementById('nvt-err').style.display = 'none';
  // GP-081: inline-klantformulier + vervolgpaneel resetten; de
  // ingevulde plaat/VIN hierboven blijven staan.
  document.getElementById('nvt-inline-klant')?.classList.add('hidden');
  ['nvt-new-naam', 'nvt-new-phone', 'nvt-new-email'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  const next = document.getElementById('nvt-next');
  if (next) { next.classList.add('hidden'); next.innerHTML = ''; }
  const btn = document.getElementById('nvt-btn');
  btn.disabled = false; btn.textContent = 'Voertuig toevoegen';
  window.openModal('mo-new-vt');
}

export async function saveNewVoertuig() {
  const errEl = document.getElementById('nvt-err');
  const btn   = document.getElementById('nvt-btn');
  errEl.style.display = 'none';
  const klantId  = document.getElementById('nvt-klant').value;
  const kenteken = formatPlateBE(document.getElementById('nvt-kenteken').value.trim());
  const jaarRaw = document.getElementById('nvt-jaar').value;
  const kmRaw = document.getElementById('nvt-km').value;
  if (!klantId)  { errEl.textContent = 'Selecteer een klant.';         errEl.style.display = 'block'; return; }
  if (!kenteken) { errEl.textContent = 'Kenteken is verplicht.';        errEl.style.display = 'block'; return; }
  const vin = normalizeVin(document.getElementById('nvt-vin').value);
  document.getElementById('nvt-vin').value = vin;
  if (vin && !isValidVin(vin)) {
    errEl.textContent = t('vin.invalid'); errEl.style.display = 'block';
    document.getElementById('nvt-vin').focus(); return;
  }
  if (jaarRaw) {
    const jaar = parseInt(jaarRaw, 10);
    const thisYear = new Date().getFullYear() + 1;
    if (Number.isNaN(jaar) || jaar < 1900 || jaar > thisYear) {
      errEl.textContent = `Bouwjaar moet tussen 1900 en ${thisYear} liggen.`;
      errEl.style.display = 'block'; return;
    }
  }
  if (kmRaw) {
    const km = parseInt(kmRaw, 10);
    if (Number.isNaN(km) || km < 0) {
      errEl.textContent = 'Kilometerstand moet 0 of hoger zijn.';
      errEl.style.display = 'block'; return;
    }
  }
  const payload = {
    customer_id:    parseInt(klantId),
    license_plate:  kenteken,
    make:           document.getElementById('nvt-merk').value.trim() || undefined,
    model:          document.getElementById('nvt-model').value.trim() || undefined,
    year:           document.getElementById('nvt-jaar').value ? parseInt(document.getElementById('nvt-jaar').value) : undefined,
    fuel_type:      document.getElementById('nvt-brandstof').value || undefined,
    mileage:        document.getElementById('nvt-km').value ? parseInt(document.getElementById('nvt-km').value) : undefined,
    vin:            vin || undefined,
    color:          document.getElementById('nvt-kleur').value.trim() || undefined,
    keurings_datum: document.getElementById('nvt-keur').value || undefined,
    notes:          document.getElementById('nvt-note').value.trim() || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/vehicles`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || {};
      const klant = allKlanten.find(k => k.id == klantId);
      const newVt = { id: saved.id || Date.now(), ...payload, customer_name: klant?.name || '', ...saved };
      if (!DATA.voertuigen) DATA.voertuigen = [];
      DATA.voertuigen.unshift(newVt);
      renderVoertuigen();
      // GP-081: succesmelding + vervolgactie (werkorder/afspraak)
      // in plaats van stil sluiten en de intake opnieuw zoeken.
      showVoertuigNext(newVt);
    } else {
      errEl.textContent = vinServerError(r.status, j) || apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block';
      if (r.status === 422 || r.status === 409) document.getElementById('nvt-vin').focus();
      btn.disabled = false; btn.textContent = 'Voertuig toevoegen';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Voertuig toevoegen';
  }
}

export function vtOpenDetail(vid) {
  const v = (DATA.voertuigen||[]).find(x => x.id == vid);
  if (!v) return;
  const klant = allKlanten.find(k => k.id == v.customer_id);
  const woList = allWO.filter(w => w.vehicle_id == vid);
  document.getElementById('mo-wo-content').innerHTML = `
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' class="u10">\u2715</button>
    <div class="u215">
      <span class="u335">\ud83d\ude97</span>
      <div>
        <div class="u359">${plateHTML(v.license_plate)}</div>
        <div class="u323">${esc(v.make||'')} ${esc(v.model||'')}${v.year?' ('+esc(v.year)+')':''}</div>
        ${klant ? `<div class="u302">Klant: <a href="#" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["showKlant",${Number(klant.id)||0}],["show","klanten",null]]]' class="u200">${esc(klant.name)}</a></div>` : ''}
      </div>
    </div>
    <div class="u73">
      <div class="card u17"><div class="u11">Brandstof</div><div class="u130">${esc(v.fuel_type||'\u2014')}</div></div>
      <div class="card u17"><div class="u11">Km-stand</div><div class="u86">${v.mileage ? parseInt(v.mileage).toLocaleString() : '\u2014'}</div></div>
      <div class="card u17"><div class="u11">Keuring</div><div class="u62">${fmtDate(v.keurings_datum)}</div></div>
      <div class="card u17"><div class="u11">Werkorders</div><div class="u86">${woList.length}</div></div>
    </div>
    <div class="u283">${vinHTML(v, { missing: true })}</div>
    <div class="sec u81">Werkorders voor dit voertuig</div>
    ${woList.length ? `<table class="tbl"><thead><tr><th>WO#</th><th>Status</th><th>Omschrijving</th><th>Datum</th><th>Kostprijs</th></tr></thead><tbody>
      ${woList.map(w => `<tr class="u27" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["openWO",${Number(w.id)||0}]]]'>
        <td class="u29">${esc(w.workorder_number||'#'+w.id)}</td>
        <td>${woStatusBadge(w.status)}</td>
        <td class="u4">${esc((w.description||'\u2014').substring(0,40))}</td>
        <td class="u8">${fmtDate(w.created_at)}</td>
        <td class="u12">${fmtEur(w.total_cost||w.actual_cost)}</td>
      </tr>`).join('')}
    </tbody></table>` : '<div class="u189">Geen werkorders voor dit voertuig.</div>'}
    ${voertuigEditHTML(v)}
    <div id="vt-edit-msg" aria-live="polite"></div>
    <div class="u104">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      <button class="btn-g" id="vt-edit-btn" data-action-click="toggleVoertuigEdit" aria-expanded="false" aria-controls="vt-edit-form">✏️ ${esc(t('vehicles.edit'))}</button>
      <button class="btn-g" data-action-click="deleteVoertuig" data-args-click='[${Number(v.id)||0},{"$this":1}]'>🗑️ ${esc(t('common.delete'))}</button>
      <button class="btn-p" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["openNewWO",${Number(v.id)||0}]]]'>+ Nieuw werkorder</button>
    </div>`;
  window.openModal('mo-wo');
}


// ── GP-081: inline nieuwe klant vanuit voertuigmodal ───────────────
// De ingetypt plaat/VIN blijven in het formulier staan; na aanmaken
// wordt de klant geselecteerd en kan het voertuig meteen opgeslagen
// worden. Contract: bestaand POST customers {name,type,phone,email}.
export function toggleInlineKlant() {
  const f = document.getElementById('nvt-inline-klant');
  if (!f) return;
  const show = f.classList.contains('hidden');
  f.classList.toggle('hidden', !show);
  if (show) document.getElementById('nvt-new-naam')?.focus();
}

export async function saveInlineKlant(btn) {
  const naam = document.getElementById('nvt-new-naam')?.value.trim() || '';
  const errEl = document.getElementById('nvt-err');
  const plate = document.getElementById('nvt-kenteken')?.value.trim() || '';
  if (!naam) {
    errEl.textContent = t('intake.customerNameRequired');
    errEl.style.display = 'block';
    document.getElementById('nvt-new-naam')?.focus();
    return;
  }
  const payload = { name: naam, type: 'particulier' };
  const phone = document.getElementById('nvt-new-phone')?.value.trim();
  const email = document.getElementById('nvt-new-email')?.value.trim();
  if (phone) payload.phone = phone;
  if (email) payload.email = email;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/customers`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.customer || {};
      const klant = { id: saved.id || saved.customer_id, is_active: 1, ...payload, ...saved };
      allKlanten.unshift(klant);
      const sel = document.getElementById('nvt-klant');
      const opt = document.createElement('option');
      opt.value = klant.id; opt.textContent = klant.name;
      sel.appendChild(opt);
      sel.value = klant.id;
      document.getElementById('nvt-inline-klant')?.classList.add('hidden');
      // Plaat expliciet terugzetten/bevestigen: nooit verloren.
      if (plate) document.getElementById('nvt-kenteken').value = formatPlateBE(plate);
      errEl.textContent = t('intake.customerCreated', { name: klant.name, plate: plate || '—' });
      errEl.style.display = 'block';
      document.getElementById('nvt-merk')?.focus();
    } else {
      errEl.textContent = apiErrorMessage(j, t('intake.customerFailed'));
      errEl.style.display = 'block';
    }
  } catch (e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
  } finally {
    if (btn) btn.disabled = false;
  }
}

function showVoertuigNext(v) {
  const next = document.getElementById('nvt-next');
  const btn = document.getElementById('nvt-btn');
  if (btn) btn.disabled = true;
  if (!next) { window.closeModal('mo-new-vt'); return; }
  next.classList.remove('hidden');
  next.innerHTML = `
    <div class="gp-ok" role="status">✓ ${esc(t('intake.vehicleSaved', { plate: v.license_plate || '' }))}</div>
    <div class="gp-next-actions">
      <button class="btn-p" data-action-click="voertuigNextWO" data-args-click='[${Number(v.id)||0}]'>${esc(t('intake.nextWorkorder'))}</button>
      <button class="btn-g" data-action-click="voertuigNextAfspraak" data-args-click='[${Number(v.id)||0}]'>${esc(t('intake.nextAppointment'))}</button>
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-new-vt"]'>${esc(t('intake.nextClose'))}</button>
    </div>`;
  next.querySelector('button')?.focus();
}

export function voertuigNextWO(vehicleId) {
  window.closeModal('mo-new-vt');
  window.openNewWO(vehicleId);
}

export function voertuigNextAfspraak(vehicleId) {
  const v = (DATA.voertuigen || []).find(x => x.id == vehicleId);
  const klant = allKlanten.find(k => k.id == v?.customer_id);
  window.closeModal('mo-new-vt');
  window.openNewAfspraak(null, {
    title: `Intake ${v ? formatPlateBE(v.license_plate) : ''}${klant ? ' — ' + klant.name : ''}`.trim(),
    description: v
      ? `Nummerplaat-intake: ${formatPlateBE(v.license_plate)} (${v.make || ''} ${v.model || ''}), klant ${klant?.name || ''}.`
      : '',
  });
}

// ── GP-080: voertuig bewerken/verwijderen ──────────────────────────
// Contract (bestaand): PUT/DELETE vehicles/{id}; VIN-uniek 409,
// ongeldige VIN 422 (vinServerError toont de veldmelding).
function voertuigEditHTML(v) {
  const klantOpts = allKlanten.slice(0, 500).map(k =>
    `<option value="${Number(k.id)||0}"${k.id == v.customer_id ? ' selected' : ''}>${esc(k.name)}</option>`).join('');
  const fuelOpts = ['', 'diesel', 'benzine', 'elektrisch', 'hybride', 'lpg'].map(f =>
    `<option value="${esc(f)}"${(v.fuel_type || '') === f ? ' selected' : ''}>${esc(f || 'Onbekend')}</option>`).join('');
  return `
  <div id="vt-edit-form" class="gp-edit-form hidden">
    <div class="gp-section-title">${esc(t('vehicles.edit'))}</div>
    <div class="gp-edit-grid">
      <div><label class="lbl" for="vte-klant">${esc(t('common.customer'))} *</label>
        <select id="vte-klant" class="inp">${klantOpts}</select></div>
      <div><label class="lbl" for="vte-kenteken">Kenteken *</label>
        <input id="vte-kenteken" class="inp" value="${esc(v.license_plate || '')}" data-action-input="__uppercase"></div>
      <div><label class="lbl" for="vte-merk">Merk</label>
        <input id="vte-merk" class="inp" value="${esc(v.make || '')}"></div>
      <div><label class="lbl" for="vte-model">Model</label>
        <input id="vte-model" class="inp" value="${esc(v.model || '')}"></div>
      <div><label class="lbl" for="vte-jaar">Bouwjaar</label>
        <input id="vte-jaar" class="inp" type="number" value="${esc(v.year ?? '')}"></div>
      <div><label class="lbl" for="vte-brandstof">Brandstof</label>
        <select id="vte-brandstof" class="inp">${fuelOpts}</select></div>
      <div><label class="lbl" for="vte-km">Km-stand</label>
        <input id="vte-km" class="inp" type="number" min="0" value="${esc(v.mileage ?? '')}"></div>
      <div><label class="lbl" for="vte-vin">${esc(t('vin.label'))}</label>
        <input id="vte-vin" class="inp gp-vin-input" maxlength="17" value="${esc(vinOf(v))}"
          data-action-input="vinInput" data-args-input='[{"$this":1}]'></div>
      <div><label class="lbl" for="vte-kleur">Kleur</label>
        <input id="vte-kleur" class="inp" value="${esc(v.color || '')}"></div>
      <div><label class="lbl" for="vte-keur">Keuringsdatum</label>
        <input id="vte-keur" class="inp" type="date" value="${esc((v.keurings_datum || '').slice(0, 10))}"></div>
    </div>
    <div class="gp-actions">
      <button class="btn-p gp-touch" data-action-click="saveVoertuigEdit" data-args-click='[${Number(v.id)||0},{"$this":1}]'>${esc(t('common.save'))}</button>
      <button class="btn-g gp-touch" data-action-click="toggleVoertuigEdit">${esc(t('common.cancel'))}</button>
    </div>
  </div>`;
}

export function toggleVoertuigEdit() {
  const f = document.getElementById('vt-edit-form');
  const btn = document.getElementById('vt-edit-btn');
  if (!f) return;
  const show = f.classList.contains('hidden');
  f.classList.toggle('hidden', !show);
  if (btn) btn.setAttribute('aria-expanded', String(show));
  if (show) document.getElementById('vte-kenteken')?.focus();
}

function vtMsg(html, cls) {
  const el = document.getElementById('vt-edit-msg');
  if (el) el.innerHTML = `<div class="${cls || 'gp-ok'}" role="status">${esc(html)}</div>`;
}

export async function saveVoertuigEdit(vid, btn) {
  const v = (DATA.voertuigen || []).find(x => x.id == vid);
  if (!v) return;
  const kenteken = formatPlateBE(document.getElementById('vte-kenteken')?.value.trim() || '');
  const vin = normalizeVin(document.getElementById('vte-vin')?.value || '');
  if (!kenteken) { vtMsg(t('vehicles.saveFailed'), 'gp-warn'); return; }
  if (vin && !isValidVin(vin)) {
    vtMsg(t('vin.invalid'), 'gp-warn');
    document.getElementById('vte-vin')?.focus(); return;
  }
  if ((kenteken !== formatPlateBE(v.license_plate || '') || vin !== vinOf(v))
      && !confirm(t('vehicles.identityConfirm', { plate: v.license_plate || '' }))) return;
  const jaarRaw = document.getElementById('vte-jaar')?.value;
  const kmRaw = document.getElementById('vte-km')?.value;
  const payload = {
    customer_id: parseInt(document.getElementById('vte-klant')?.value, 10) || v.customer_id,
    license_plate: kenteken,
    make: document.getElementById('vte-merk')?.value.trim() || null,
    model: document.getElementById('vte-model')?.value.trim() || null,
    year: jaarRaw ? parseInt(jaarRaw, 10) : null,
    fuel_type: document.getElementById('vte-brandstof')?.value || null,
    mileage: kmRaw ? parseInt(kmRaw, 10) : null,
    vin: vin || null,
    color: document.getElementById('vte-kleur')?.value.trim() || null,
    keurings_datum: document.getElementById('vte-keur')?.value || null,
  };
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/vehicles/${vid}`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      Object.assign(v, payload, j.data || {});
      renderVoertuigen();
      vtOpenDetail(vid);
      vtMsg(t('vehicles.saved'));
    } else {
      vtMsg(vinServerError(r.status, j) || apiErrorMessage(j, t('vehicles.saveFailed')), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    vtMsg(networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  }
}

export async function deleteVoertuig(vid, btn) {
  const v = (DATA.voertuigen || []).find(x => x.id == vid);
  if (!v) return;
  const woCount = allWO.filter(w => w.vehicle_id == vid).length;
  if (!confirm(t('vehicles.deleteConfirm', {
    plate: v.license_plate || ('#' + vid),
    warning: woCount ? t('vehicles.deleteHasWo', { count: woCount }) : '',
  }))) return;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/vehicles/${vid}`, { method: 'DELETE' });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      DATA.voertuigen = (DATA.voertuigen || []).filter(x => x.id != vid);
      renderVoertuigen();
      window.closeModal('mo-wo');
      alert('✓ ' + t('vehicles.deleted'));
    } else {
      vtMsg(apiErrorMessage(j, t('vehicles.saveFailed')), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    vtMsg(networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  }
}

// Register globals
window.renderVoertuigen = renderVoertuigen;
window.filterVoertuigen = filterVoertuigen;
window.filterVoertuigenBrandstof = filterVoertuigenBrandstof;
window.openNewVoertuig = openNewVoertuig;
window.saveNewVoertuig = saveNewVoertuig;
window.vtOpenDetail = vtOpenDetail;
window.toggleInlineKlant = toggleInlineKlant;
window.saveInlineKlant = saveInlineKlant;
window.voertuigNextWO = voertuigNextWO;
window.voertuigNextAfspraak = voertuigNextAfspraak;
window.toggleVoertuigEdit = toggleVoertuigEdit;
window.saveVoertuigEdit = saveVoertuigEdit;
window.deleteVoertuig = deleteVoertuig;
