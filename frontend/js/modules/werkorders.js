/**
 * GaragePro — Werkorders Module
 * Kanban view, detail modal, new WO, status updates, werkregels, invoice-from-WO.
 *
 * @module modules/werkorders
 */

import { API, token, allWO, allKlanten, allFacturen, allBestellingen, DATA, setAllWO } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, woStatusBadge, woStatusLabel, invStatusBadge, WO_COLS, WO_STATUSES, WO_STATUS_SEQUENCE, woStatusLevel, WO_STATUS_SELECT_CLASS } from '../utils.js';

let woFilter = '', woStatusFilter = '';
let woView = 'kanban';
let LABOR_RATE = parseInt(localStorage.getItem('gp_labor_rate')||'60',10) || 60;
const LABOR_VAT = 21;

export function renderWerkorders(list) {
  const wos = list || allWO;
  const total = wos.length;
  document.getElementById('wo-subtitle').textContent = `${total} ${total === 1 ? 'werkorder' : 'werkorders'}`;

  let html = '';
  WO_COLS.forEach(col => {
    let colWOs = wos.filter(w => col.keys.includes(w.status));
    html += `<div class="k-col u370">
      <div class="u72">
        <span class="u308">${col.label}</span>
        <span class="${col.cls}">${colWOs.length}</span>
      </div>`;
    if (colWOs.length === 0) {
      html += `<div class="u393">Leeg</div>`;
    } else {
      colWOs.slice(0,10).forEach(w => {
        const plate = w.vehicle_info || w.license_plate || '';
        const plateMatch = plate.match(/^([A-Z0-9][-A-Z0-9]*)/i);
        const plateDisp = plateMatch ? plateMatch[1] : plate;
        html += `<div class="k-card u27" data-action-click="openWO" data-args-click='[${w.id}]'>
          <div class="u245">
            <span class="u346">${esc(w.workorder_number)}</span>
            <span class="u55">${fmtDate(w.planned_date || w.start_date || w.created_at)}</span>
          </div>
          <div class="u341">${esc(w.customer_name || w.customer_id || '—')}</div>
          ${plateDisp ? `<span class="plate u6">${esc(plateDisp)}</span>` : ''}
          <div class="u295">${esc(w.description ? w.description.substring(0,40) : '—')}</div>
          ${w.monteur_name ? `<div class="u366">👷 ${esc(w.monteur_name)}</div>` : ''}
        </div>`;
      });
    }
    html += `</div>`;
  });

  const kanban = document.getElementById('wo-kanban');
  const listEl = document.getElementById('wo-list');
  kanban.innerHTML = html || '<div class="u95">Geen werkorders</div>';
  if (listEl) {
    const rows = wos.map(w => `<tr data-action-click="openWO" data-args-click='[${w.id}]' class="u27">
      <td class="u401">${esc(w.workorder_number)}</td>
      <td class="u25">${esc(w.customer_name || w.customer_id || '—')}</td>
      <td class="u25">${esc(w.vehicle_info || w.license_plate || '—')}</td>
      <td class="u25">${woStatusBadge(w.status)}</td>
      <td class="u25">${fmtDate(w.planned_date || w.start_date || w.created_at)}</td>
      <td class="u400">${esc(w.description ? w.description.substring(0, 60) : '—')}</td>
    </tr>`).join('');
    listEl.innerHTML = wos.length
      ? `<table class="u424"><thead><tr class="u412"><th class="u25">Nummer</th><th class="u25">Klant</th><th class="u25">Voertuig</th><th class="u25">Status</th><th class="u25">Datum</th><th class="u25">Omschrijving</th></tr></thead><tbody>${rows}</tbody></table>`
      : '<div class="u95">Geen werkorders</div>';
  }
  kanban.style.display = woView === 'kanban' ? 'flex' : 'none';
  if (listEl) listEl.style.display = woView === 'list' ? 'block' : 'none';
  const btn = document.getElementById('wo-view-btn');
  if (btn) btn.textContent = woView === 'kanban' ? 'Lijst' : 'Kanban';
}

export function toggleWOView() {
  woView = woView === 'kanban' ? 'list' : 'kanban';
  applyWOFilter();
}

export function filterWO(q) { woFilter = q.toLowerCase(); applyWOFilter(); }
export function filterWOStatus(s) { woStatusFilter = s; applyWOFilter(); }
function applyWOFilter() {
  let list = allWO;
  if (woStatusFilter) list = list.filter(w => w.status === woStatusFilter);
  if (woFilter) list = list.filter(w => JSON.stringify(w).toLowerCase().includes(woFilter));
  renderWerkorders(list);
}

let _woDetailSeq = 0;
export async function openWO(id) {
  const seq = ++_woDetailSeq;
  const wo = allWO.find(w => w.id == id);
  const mo = document.getElementById('mo-wo');
  document.getElementById('mo-wo-content').innerHTML = `<div class="u42"><div class="spin u30"></div>Laden…</div>`;
  window.openModal('mo-wo');
  if (!wo) { document.getElementById('mo-wo-content').innerHTML = '<div class="u70">Werkorder niet gevonden.</div>'; return; }

  const linesResp = await apiFetchMeta(`workorder-lines?workorder_id=${id}&per_page=100`);
  if (seq !== _woDetailSeq) return; // nieuwere werkorder geopend: stale antwoord negeren
  const lines = linesResp.data?.items || [];

  // Huidige status altijd als optie tonen, ook als het een legacy
  // NL-flowcode is die niet in WO_STATUSES (canonieke Engelse codes)
  // zit; anders toont de select misleidend OPEN als huidige status.
  // De legacy-optie is disabled: de frontend stuurt alleen canonieke
  // Engelse codes terug, NL is alleen weergave.
  const statusOptions = (WO_STATUSES.some(s => s.code === wo.status)
    ? WO_STATUSES
    : [{ code: wo.status, label: woStatusLabel(wo.status), legacy: true }, ...WO_STATUSES]
  ).map(s =>
    `<option value="${esc(s.code)}" ${wo.status===s.code?'selected':''}${s.legacy?' disabled':''}>${esc(s.label)}</option>`
  ).join('');
  const _scls = WO_STATUS_SELECT_CLASS[wo.status] || 'u540';

  document.getElementById('mo-wo-content').innerHTML = `
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' class="u10">✕</button>
    <div class="u106">
      <div>
        <div class="u59">Werkorder ${esc(wo.workorder_number||'#'+wo.id)}</div>
        <div class="u126">${esc(wo.customer_name||'—')} · ${esc(wo.vehicle_info||'—')}</div>
      </div>
      <div class="u51">
        <div class="u273">Handmatige<br>correctie</div>
        <select id="wo-status-sel-${wo.id}" class="inp ${_scls}" data-action-change="updateWOStatus" data-args-change='[${wo.id},{"$value":1},true]'>${statusOptions}</select>
      </div>
    </div>
    <div class="u73">
      <div class="card u17"><div class="u11">Status</div><div class="wo-status-card u365">${woStatusBadge(wo.status)}</div></div>
      <div class="card u17"><div class="u11">Prioriteit</div><div class="u86">${esc(wo.priority||'—')}</div></div>
      <div class="card u17"><div class="u11">Monteur</div><div class="u350">${esc(wo.monteur_name||'—')}</div></div>
      <div class="card u17"><div class="u11">Kostprijs</div><div class="u344">${fmtEur(wo.total_cost||wo.actual_cost)}</div></div>
    </div>
    <div class="u252">
      <div>📅 Gepland: <strong>${fmtDate(wo.planned_date||wo.start_date)}</strong></div>
      <div>🏁 Afwerking: <strong>${fmtDate(wo.expected_completion)}</strong></div>
      <div>📍 Km in: <strong>${wo.km_in ? parseInt(wo.km_in).toLocaleString()+' km' : '—'}</strong></div>
      <div>📍 Km uit: <strong>${wo.km_out ? parseInt(wo.km_out).toLocaleString()+' km' : '—'}</strong></div>
    </div>
    ${wo.description ? `<div class="card u387">${esc(wo.description)}</div>` : ''}
    <div class="u235">
      <div class="sec u3">Werkregels (${lines.length})</div>
      <button class="btn-p u121" data-action-click="toggleWoLineForm" data-args-click='[${wo.id}]'>+ Werkregel</button>
    </div>
    <div id="wo-add-line-form" class="u263">
      <div class="u254">
        <div><div class="u36">TYPE</div>
          <select id="wl-type" class="inp u4" data-action-change="wlTypeChange" data-args-change='[{"$this":1}]'><option value="arbeid">Arbeid</option><option value="onderdeel">Onderdeel</option><option value="extern">Extern</option></select></div>
        <div><div class="u36">OMSCHRIJVING *</div><input id="wl-desc" class="inp u4" placeholder="Bijv. Olie verversen 5W30"></div>
        <div><div class="u36">AANTAL</div><input id="wl-qty" class="inp u4" type="number" step="0.5" value="1"></div>
        <div><div class="u36">PRIJS (€)</div><input id="wl-price" class="inp u4" type="number" step="0.01" placeholder="0.00"></div>
        <div><div class="u36">BTW%</div><select id="wl-vat" class="inp u4"><option value="21">21%</option><option value="6">6%</option><option value="0">0%</option></select></div>
        <div><button class="btn-p u310" id="wl-save-btn" data-action-click="saveWoLijn" data-args-click='[${wo.id}]'>&#43; Toevoegen</button></div>
      </div>
      <div id="wl-err" class="u97"></div>
    </div>
    ${lines.length ? `<table class="tbl"><thead><tr><th>Type</th><th>Voorraad</th><th>Omschrijving</th><th>Aantal</th><th>Prijs/stuk</th><th>BTW%</th><th>Totaal excl.</th></tr></thead><tbody>
      ${lines.map(l => `<tr class="${l.from_stock ? 'u440' : 'u496'}">
        <td><span class="badge ${l.type==='arbeid' ? 'u444' : 'u447'}">${esc(l.type||'—')}</span></td>
        <td class="u411">${l.type==='onderdeel' ? `<label title="Uit eigen voorraad" class="${l.from_stock ? 'u510' : 'u511'}"><input type="checkbox" ${l.from_stock?'checked disabled':''} data-action-change="markUitEigenVoorraad" data-args-change='[${l.id},{"$this":1}]' class="${l.from_stock ? 'u438' : 'u439'}"> <span class="${l.from_stock ? 'u523' : 'u522'}">${l.from_stock?'✓ Eigen':'Eigen'}</span></label>` : '<span class="u185">—</span>'}</td>
        <td class="u4">${esc(l.description||'—')}</td>
        <td class="u142">${parseFloat(l.quantity||1).toFixed(2)}</td>
        <td class="u31">${fmtEur(l.unit_price)}</td>
        <td class="u408">${parseFloat(l.vat_percentage ?? 21).toFixed(0)}%</td>
        <td class="${l.from_stock ? 'u537' : 'u538'}">${fmtEur(l.total)}</td>
      </tr>`).join('')}
    </tbody><tfoot>
      ${(() => {
        const exclBtw = lines.reduce((s,l)=>s+parseFloat(l.total||0),0);
        const btwAmt  = lines.reduce((s,l)=>s+parseFloat(l.total||0)*parseFloat(l.vat_percentage||0)/100,0);
        const inclBtw = exclBtw + btwAmt;
        return `<tr><td colspan="6" class="u144">Subtotaal excl. BTW</td><td class="u422">${fmtEur(exclBtw)}</td></tr>
        <tr><td colspan="6" class="u144">BTW</td><td class="u421">${fmtEur(btwAmt)}</td></tr>
        <tr class="u184"><td colspan="6" class="u415">TOTAAL incl. BTW</td><td class="u420">${fmtEur(inclBtw)}</td></tr>`;
      })()}
    </tfoot></table>`
    : '<div class="u190">Nog geen werkregels toegevoegd.</div>'}
    <div class="u104">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      ${lines.some(l => l.type === 'onderdeel') ? `<button id="btn-bestel-${wo.id}" class="btn-g u182" data-action-click="bestelOnderdelenFromWO" data-args-click='[${wo.id}]'>🛒 Bestel onderdelen</button>` : ''}
      ${lines.length > 0 ? `<button class="btn-p" data-action-click="createInvoiceFromWO" data-args-click='[${wo.id}]'>📄 Factureer Werkbon</button>` : ''}
      <button class="btn-g" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["show","facturatie",null]]]'>→ Facturatie</button>
    </div>`;
}

export function toggleWoLineForm(woId) {
  const f = document.getElementById('wo-add-line-form');
  if (!f) return;
  const hidden = getComputedStyle(f).display === 'none';
  f.style.display = hidden ? 'block' : 'none';
  if (hidden) {
    document.getElementById('wl-desc').value  = '';
    document.getElementById('wl-qty').value   = '1';
    document.getElementById('wl-price').value = LABOR_RATE;
    document.getElementById('wl-type').value  = 'arbeid';
    document.getElementById('wl-err').style.display = 'none';
    const btn = document.getElementById('wl-save-btn');
    if (btn) { btn.disabled = false; btn.innerHTML = '&#43; Toevoegen'; }
  }
}

export async function saveWoLijn(woId) {
  const desc  = document.getElementById('wl-desc').value.trim();
  const errEl = document.getElementById('wl-err');
  const btn   = document.getElementById('wl-save-btn');
  errEl.style.display = 'none';
  if (!desc) { errEl.textContent = 'Omschrijving is verplicht'; errEl.style.display = 'block'; return; }

  const qty   = parseFloat(document.getElementById('wl-qty').value) || 1;
  const price = parseFloat(document.getElementById('wl-price').value) || 0;
  const vatRaw = parseFloat(document.getElementById('wl-vat').value); const vat = Number.isNaN(vatRaw) ? 21 : vatRaw;
  if (qty <= 0) { errEl.textContent = 'Aantal moet groter dan 0 zijn'; errEl.style.display = 'block'; return; }
  if (price < 0) { errEl.textContent = 'Prijs mag niet negatief zijn'; errEl.style.display = 'block'; return; }
  if (vat < 0 || vat > 100) { errEl.textContent = 'BTW moet tussen 0 en 100 liggen'; errEl.style.display = 'block'; return; }
  const total = qty * price;

  const payload = {
    workorder_id:   woId,
    type:           document.getElementById('wl-type').value,
    description:    desc,
    quantity:       qty,
    unit_price:     price,
    vat_percentage: vat,
  };

  btn.disabled = true; btn.textContent = 'Opslaan…';
  try {
    const r = await apiFetchRaw(`${API}/workorder-lines`, {
      method: 'POST',
      headers: {Authorization: `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const woIdx = allWO.findIndex(w => w.id == woId);
      if (woIdx >= 0) {
        allWO[woIdx].total_cost = (parseFloat(allWO[woIdx].total_cost||0) + total).toFixed(2);
      }
      await openWO(woId);
      setTimeout(() => {
        const f = document.getElementById('wo-add-line-form');
        if (f) f.style.display = 'block';
      }, 100);
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij toevoegen');
      errEl.style.display = 'block';
      btn.disabled = false; btn.innerHTML = '&#43; Toevoegen';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.innerHTML = '&#43; Toevoegen';
  }
}

export function openNewWO(vehicleId) {
  const mo = document.getElementById('mo-new-wo');
  const klantSel = document.getElementById('nwo-klant');
  klantSel.innerHTML = '<option value="">— Selecteer klant —</option>' +
    allKlanten.slice(0,500).map(k => `<option value="${k.id}">${esc(k.name)}</option>`).join('');
  const monteurSel = document.getElementById('nwo-monteur');
  monteurSel.innerHTML = '<option value="">— Geen —</option>' +
    (DATA.personeel||[]).map(p => `<option value="${p.id}">${esc(p.name||p.first_name||'#'+p.id)}</option>`).join('');
  if (vehicleId) {
    const v = (DATA.voertuigen||[]).find(x => x.id == vehicleId);
    if (v && v.customer_id) {
      klantSel.value = v.customer_id;
      nwoLoadVoertuigen(vehicleId);
    }
  } else {
    document.getElementById('nwo-voertuig').innerHTML = '<option value="">— Selecteer eerst klant —</option>';
  }
  document.getElementById('nwo-datum').value = new Date().toISOString().split('T')[0];
  document.getElementById('nwo-err').style.display = 'none';
  const btn = document.getElementById('nwo-save-btn');
  btn.disabled = false; btn.textContent = 'Werkorder aanmaken';
  window.openModal('mo-new-wo');
}

export function nwoLoadVoertuigen(preSelectId) {
  const klantId = document.getElementById('nwo-klant').value;
  const vSel = document.getElementById('nwo-voertuig');
  if (!klantId) { vSel.innerHTML = '<option value="">— Selecteer eerst klant —</option>'; return; }
  const vts = (DATA.voertuigen||[]).filter(v => v.customer_id == klantId);
  vSel.innerHTML = '<option value="">— Geen voertuig —</option>' +
    vts.map(v => `<option value="${v.id}" ${v.id==preSelectId?'selected':''}>${esc(v.license_plate)} – ${esc(v.make||'')} ${esc(v.model||'')}</option>`).join('');
}

export async function saveNewWO() {
  const klantId = document.getElementById('nwo-klant').value;
  const voertuigId = document.getElementById('nwo-voertuig').value;
  const desc = document.getElementById('nwo-desc').value.trim();
  const kmRaw = document.getElementById('nwo-km').value;
  const urenRaw = document.getElementById('nwo-uren').value;
  const errEl = document.getElementById('nwo-err');
  if (!klantId) { errEl.textContent = 'Selecteer een klant.'; errEl.style.display='block'; return; }
  if (!voertuigId) { errEl.textContent = 'Selecteer een voertuig (verplicht).'; errEl.style.display='block'; return; }
  if (!desc)    { errEl.textContent = 'Vul een omschrijving in.'; errEl.style.display='block'; return; }
  if (kmRaw && parseInt(kmRaw, 10) < 0) { errEl.textContent = 'Km in moet 0 of hoger zijn.'; errEl.style.display='block'; return; }
  if (urenRaw && parseFloat(urenRaw) < 0) { errEl.textContent = 'Geschatte uren mogen niet negatief zijn.'; errEl.style.display='block'; return; }
  errEl.style.display = 'none';
  const btn = document.getElementById('nwo-save-btn');
  btn.disabled = true; btn.textContent = 'Opslaan…';

  const body = {
    customer_id: parseInt(klantId),
    vehicle_id: voertuigId ? parseInt(voertuigId) : null,
    description: desc,
    priority: document.getElementById('nwo-prioriteit').value,
    assigned_to: document.getElementById('nwo-monteur').value || null,
    planned_date: document.getElementById('nwo-datum').value || null,
    estimated_completion_date: document.getElementById('nwo-klaar').value || null,
    km_in: document.getElementById('nwo-km').value ? parseInt(document.getElementById('nwo-km').value) : null,
    estimated_hours: document.getElementById('nwo-uren').value ? parseFloat(document.getElementById('nwo-uren').value) : null,
    notes: document.getElementById('nwo-note').value || null,
    status: 'OPEN',
  };
  try {
    const r = await apiFetchRaw(`${API}/workorders`, {
      method: 'POST',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(body),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const newWO = j.data;
      allWO.unshift(newWO);
      renderWerkorders();
      import('./dashboard.js').then(m => m.renderDashboard());
      window.closeModal('mo-new-wo');
      if (newWO?.id) setTimeout(() => openWO(newWO.id), 200);
    } else {
      errEl.textContent = apiErrorMessage(j, 'Onbekende fout.');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Werkorder aanmaken';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Werkorder aanmaken';
  }
}

export async function updateWOStatus(id, newStatus, withWarning = false) {
  if (withWarning) {
    const wo = allWO.find(w => w.id == id);
    if (wo && newStatus !== wo.status) {
      const curLvl = woStatusLevel(wo.status);
      const newLvl = woStatusLevel(newStatus);
      const labelOf = s => woStatusLabel(s);
      if (newLvl < curLvl) {
        const ok = confirm(`⚠️ Handmatige correctie — Terug in de flow\n\nVan: ${labelOf(wo.status)}\nNaar: ${labelOf(newStatus)}\n\nJe gaat terug in de workflow. Dit is toegestaan als de situatie het vereist.\nKlik OK om te bevestigen.`);
        if (!ok) { const sel = document.getElementById('wo-status-sel-'+id); if (sel) sel.value = wo.status; return false; }
      } else if (newLvl - curLvl > 3) {
        const ok = confirm(`⚠️ Statussprong — ${newLvl - curLvl - 1} stap(pen) overgeslagen\n\nVan: ${labelOf(wo.status)}\nNaar: ${labelOf(newStatus)}\n\nWeet je zeker dat je deze stappen wilt overslaan?\nKlik OK om te bevestigen.`);
        if (!ok) { const sel = document.getElementById('wo-status-sel-'+id); if (sel) sel.value = wo.status; return false; }
      }
    }
  }
  const sel = document.getElementById('wo-status-sel-'+id);
  if (sel) sel.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/workorders/${id}`, {
      method: 'PUT',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify({status: newStatus}),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = allWO.findIndex(w => w.id == id);
      if (idx >= 0) allWO[idx].status = newStatus;
      renderWerkorders();
      import('./dashboard.js').then(m => m.renderDashboard());
      const statusCard = document.querySelector('#mo-wo-content .wo-status-card');
      if (statusCard) statusCard.innerHTML = woStatusBadge(newStatus);
    } else {
      alert('Fout: kon status niet wijzigen (' + apiErrorMessage(j, 'HTTP ' + r.status) + ')');
      const wo = allWO.find(w => w.id == id);
      if (sel && wo) sel.value = wo.status;
      return false;
    }
  } catch(e) {
    console.error('Status update failed', e);
    alert('Verbindingsfout bij statuswijziging');
    const wo = allWO.find(w => w.id == id);
    if (sel && wo) sel.value = wo.status;
    return false;
  } finally {
    if (sel) sel.disabled = false;
  }
  return true;
}

export async function markUitEigenVoorraad(lineId, checkboxEl) {
  if (!checkboxEl.checked) return;
  checkboxEl.disabled = true;
  try {
    const res = await apiFetch('/api/v1/workorder-lines/' + lineId + '/from-stock', '', 'POST', {});
    if (res && res.success) {
      const row = checkboxEl.closest('tr');
      if (row) row.style.background = '#052e16';
      checkboxEl.checked  = true;
      checkboxEl.disabled = true;
      const lastTd = row ? row.querySelector('td:last-child') : null;
      if (lastTd) lastTd.style.color = '#a3e635';
      const lbl = checkboxEl.closest('label');
      if (lbl) { const sp = lbl.querySelector('span'); if(sp){sp.textContent='✓ Eigen';sp.style.color='#a3e635';} }
    } else {
      checkboxEl.checked  = false;
      checkboxEl.disabled = false;
      const msg = (res && res.error && res.error.message) ? res.error.message : 'Onbekende fout';
      alert('❌ ' + msg);
    }
  } catch(e) {
    checkboxEl.checked  = false;
    checkboxEl.disabled = false;
    alert('❌ ' + networkErrorMessage(e));
  }
}

export async function bestelOnderdelenFromWO(woId) {
  const btn = document.getElementById('btn-bestel-' + woId);
  if (btn) { btn.disabled = true; btn.textContent = '⏳ Bezig…'; }
  try {
    const res = await apiFetch('/api/v1/orders/from-workorder/' + woId, '', 'POST', {});
    if (res && res.success) {
      const d = res.data;
      if (d.orders_created === 0) {
        alert('ℹ️ ' + d.message);
        if (btn) { btn.disabled = false; btn.innerHTML = '🛒 Bestel onderdelen'; }
        return;
      }
      window.closeModal('mo-wo');
      const details = d.orders.map(o => `Order #${o.order_id}: ${o.items_count} regel(s)`).join('\n');
      alert(`✅ ${d.message}\n\n${details}`);
    } else {
      const msg = (res && res.error && res.error.message) ? res.error.message : 'Onbekende fout';
      alert('❌ Fout: ' + msg);
      if (btn) { btn.disabled = false; btn.innerHTML = '🛒 Bestel onderdelen'; }
    }
  } catch (e) {
    alert('❌ ' + networkErrorMessage(e));
    if (btn) { btn.disabled = false; btn.innerHTML = '🛒 Bestel onderdelen'; }
  }
}

let _creatingInvoice = false;
export async function createInvoiceFromWO(woId) {
  if (_creatingInvoice) return;
  if (!confirm('Factuur aanmaken vanuit werkorder? Alle werkregels worden gekopieerd als factuurregels.')) return;
  _creatingInvoice = true;
  try {
    const r = await apiFetchRaw(`${API}/invoices/from-workorder/${woId}`, {
      method: 'POST',
      headers: { 'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json' },
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const inv   = j.data?.invoice || {};
      const lines = j.data?.lines  || [];
      allFacturen.unshift({ ...inv, lines });
      window.closeModal('mo-wo');
      window.show('facturatie', null);
      setTimeout(() => alert(`✅ Factuur ${inv.invoice_number} aangemaakt met ${lines.length} regel${lines.length !== 1 ? 's' : ''}.`), 200);
    } else {
      alert('Fout: ' + (j.error?.message || j.message || 'Onbekende fout'));
    }
  } catch (e) {
    alert('Verbindingsfout — probeer opnieuw');
  } finally {
    _creatingInvoice = false;
  }
}

// Export LABOR_RATE for werkbrug
export { LABOR_RATE, LABOR_VAT };

// Register globals
window.renderWerkorders = renderWerkorders;
window.filterWO = filterWO;
window.toggleWOView = toggleWOView;
window.filterWOStatus = filterWOStatus;
window.openWO = openWO;
window.openNewWO = openNewWO;
window.saveNewWO = saveNewWO;
window.updateWOStatus = updateWOStatus;
window.toggleWoLineForm = toggleWoLineForm;
window.saveWoLijn = saveWoLijn;
window.nwoLoadVoertuigen = nwoLoadVoertuigen;
window.createInvoiceFromWO = createInvoiceFromWO;
window.markUitEigenVoorraad = markUitEigenVoorraad;
window.wlTypeChange = function (select) {
  const price = document.getElementById('wl-price');
  const desc = document.getElementById('wl-desc');
  if (select.value === 'arbeid') {
    price.value = LABOR_RATE;
    desc.placeholder = 'Arbeidsuren';
  } else {
    price.value = '';
    desc.placeholder = 'Bijv. Olie verversen 5W30';
  }
};
window.bestelOnderdelenFromWO = bestelOnderdelenFromWO;
window.LABOR_RATE = LABOR_RATE;
