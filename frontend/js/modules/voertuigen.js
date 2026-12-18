/**
 * GaragePro — Voertuigen Module
 * Vehicle list, detail, filters, create.
 *
 * @module modules/voertuigen
 */

import { API, token, allWO, allKlanten, DATA } from '../state.js';
import { apiErrorMessage, apiFetchRaw } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, woStatusBadge } from '../utils.js';

let vtFilter = '', vtBrandstof = '';

export function renderVoertuigen(list) {
  const vts = list !== undefined ? list : (DATA.voertuigen || []);
  const subtitleEl = document.getElementById('vt-subtitle');
  if (subtitleEl) subtitleEl.textContent = `${vts.length} ${vts.length === 1 ? 'voertuig' : 'voertuigen'}`;
  const tbody = document.getElementById('vt-tbody');
  if (!tbody) return;
  if (!vts.length) {
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:#555;padding:20px">Geen voertuigen gevonden</td></tr>';
    return;
  }
  const now = new Date();
  tbody.innerHTML = vts.slice(0, 200).map(v => {
    const klant = allKlanten.find(k => k.id == v.customer_id);
    const kd = v.keurings_datum ? new Date(v.keurings_datum) : null;
    const expired = kd && kd < now;
    const soon = kd && !expired && (kd - now) < 60 * 86400e3;
    const keurCell = !kd ? '<span style="color:#555;font-size:11px">\u2014</span>'
      : expired ? `<span class="badge" style="background:#fee2e2;color:#b91c1c">\u26a0\ufe0f ${fmtDate(v.keurings_datum)}</span>`
      : soon    ? `<span class="badge" style="background:#fef3c7;color:#92400e">\ud83d\udd50 ${fmtDate(v.keurings_datum)}</span>`
                : `<span style="font-size:12px;color:#777">${fmtDate(v.keurings_datum)}</span>`;
    const klantCell = klant
      ? `<span style="font-weight:500">${esc(klant.name)}</span>`
      : (v.customer_id ? `<span style="color:#555">#${v.customer_id}</span>` : '\u2014');
    return `<tr style="cursor:pointer" data-action-click="vtOpenDetail" data-args-click='[${v.id}]'>
      <td>${plateHTML(v.license_plate)}</td>
      <td style="font-weight:600">${esc(v.make||'\u2014')} ${esc(v.model||'')}</td>
      <td style="color:#9a9a9a;font-size:12px">${v.year||'\u2014'}</td>
      <td style="font-size:12px;text-transform:capitalize">${esc(v.fuel_type||'\u2014')}</td>
      <td style="font-size:12px">${v.mileage ? parseInt(v.mileage).toLocaleString()+' km' : '\u2014'}</td>
      <td>${klantCell}</td>
      <td>${keurCell}</td>
      <td data-action-click="__stop" data-args-click='[{"$event":1}]'><button class="btn-p" style="font-size:11px;padding:3px 8px" data-action-click="openNewWO" data-args-click='[${v.id}]'>+ WO</button></td>
    </tr>`;
  }).join('');
}

export function filterVoertuigen(q) { vtFilter = q.toLowerCase(); applyVtFilter(); }
export function filterVoertuigenBrandstof(b) { vtBrandstof = b; applyVtFilter(); }
function applyVtFilter() {
  let list = DATA.voertuigen || [];
  if (vtBrandstof) list = list.filter(v => (v.fuel_type||'').toLowerCase().includes(vtBrandstof));
  if (vtFilter) list = list.filter(v => JSON.stringify(v).toLowerCase().includes(vtFilter));
  renderVoertuigen(list);
}

export function openNewVoertuig(preKlantId) {
  const sel = document.getElementById('nvt-klant');
  sel.innerHTML = '<option value="">\u2014 Selecteer klant \u2014</option>' +
    allKlanten.slice(0,500).map(k => `<option value="${k.id}">${esc(k.name)}</option>`).join('');
  if (preKlantId) sel.value = preKlantId;
  ['nvt-kenteken','nvt-merk','nvt-model','nvt-vin','nvt-kleur','nvt-note'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nvt-brandstof').value = '';
  document.getElementById('nvt-jaar').value = '';
  document.getElementById('nvt-km').value = '';
  document.getElementById('nvt-keur').value = '';
  document.getElementById('nvt-err').style.display = 'none';
  const btn = document.getElementById('nvt-btn');
  btn.disabled = false; btn.textContent = 'Voertuig toevoegen';
  window.openModal('mo-new-vt');
}

export async function saveNewVoertuig() {
  const errEl = document.getElementById('nvt-err');
  const btn   = document.getElementById('nvt-btn');
  errEl.style.display = 'none';
  const klantId  = document.getElementById('nvt-klant').value;
  const kenteken = document.getElementById('nvt-kenteken').value.trim();
  const jaarRaw = document.getElementById('nvt-jaar').value;
  const kmRaw = document.getElementById('nvt-km').value;
  if (!klantId)  { errEl.textContent = 'Selecteer een klant.';         errEl.style.display = 'block'; return; }
  if (!kenteken) { errEl.textContent = 'Kenteken is verplicht.';        errEl.style.display = 'block'; return; }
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
    vin:            document.getElementById('nvt-vin').value.trim() || undefined,
    color:          document.getElementById('nvt-kleur').value.trim() || undefined,
    keurings_datum: document.getElementById('nvt-keur').value || undefined,
    notes:          document.getElementById('nvt-note').value.trim() || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/vehicles`, {
      method: 'POST',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success || r.ok) {
      const saved = j.data || {};
      const klant = allKlanten.find(k => k.id == klantId);
      const newVt = { id: saved.id || Date.now(), ...payload, customer_name: klant?.name || '', ...saved };
      if (!DATA.voertuigen) DATA.voertuigen = [];
      DATA.voertuigen.unshift(newVt);
      renderVoertuigen();
      window.closeModal('mo-new-vt');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Voertuig toevoegen';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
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
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' style="position:absolute;top:14px;right:14px;background:none;border:none;color:#777;font-size:22px;cursor:pointer;line-height:1">\u2715</button>
    <div style="display:flex;align-items:center;gap:16px;margin-bottom:20px">
      <span style="font-size:40px">\ud83d\ude97</span>
      <div>
        <div style="margin-bottom:4px">${plateHTML(v.license_plate)}</div>
        <div style="font-size:17px;font-weight:700;color:#c18e1f">${esc(v.make||'')} ${esc(v.model||'')}${v.year?' ('+v.year+')':''}</div>
        ${klant ? `<div style="font-size:12px;color:#9a9a9a;margin-top:3px">Klant: <a href="#" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["showKlant",${klant.id}],["show","klanten",null]]]' style="color:#c18e1f">${esc(klant.name)}</a></div>` : ''}
      </div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px">
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Brandstof</div><div style="font-weight:700;margin-top:3px;text-transform:capitalize">${esc(v.fuel_type||'\u2014')}</div></div>
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Km-stand</div><div style="font-weight:700;margin-top:3px">${v.mileage ? parseInt(v.mileage).toLocaleString() : '\u2014'}</div></div>
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Keuring</div><div style="font-weight:700;margin-top:3px;font-size:13px">${fmtDate(v.keurings_datum)}</div></div>
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Werkorders</div><div style="font-weight:700;margin-top:3px">${woList.length}</div></div>
    </div>
    ${v.vin ? `<div style="font-size:11px;color:#555;margin-bottom:12px">VIN: ${esc(v.vin)}</div>` : ''}
    <div class="sec" style="font-size:13px;margin-bottom:8px">Werkorders voor dit voertuig</div>
    ${woList.length ? `<table class="tbl"><thead><tr><th>WO#</th><th>Status</th><th>Omschrijving</th><th>Datum</th><th>Kostprijs</th></tr></thead><tbody>
      ${woList.map(w => `<tr style="cursor:pointer" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["openWO",${w.id}]]]'>
        <td style="font-weight:700;color:#c18e1f">${esc(w.workorder_number||'#'+w.id)}</td>
        <td>${woStatusBadge(w.status)}</td>
        <td style="font-size:12px">${esc((w.description||'\u2014').substring(0,40))}</td>
        <td style="font-size:12px;color:#777">${fmtDate(w.created_at)}</td>
        <td style="font-weight:600">${fmtEur(w.total_cost||w.actual_cost)}</td>
      </tr>`).join('')}
    </tbody></table>` : '<div style="color:#555;font-size:13px;padding:10px 0">Geen werkorders voor dit voertuig.</div>'}
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      <button class="btn-p" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["openNewWO",${v.id}]]]'>+ Nieuw werkorder</button>
    </div>`;
  document.getElementById('mo-wo').classList.remove('hidden');
}

// Register globals
window.renderVoertuigen = renderVoertuigen;
window.filterVoertuigen = filterVoertuigen;
window.filterVoertuigenBrandstof = filterVoertuigenBrandstof;
window.openNewVoertuig = openNewVoertuig;
window.saveNewVoertuig = saveNewVoertuig;
window.vtOpenDetail = vtOpenDetail;
