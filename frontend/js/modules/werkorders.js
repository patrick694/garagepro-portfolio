/**
 * GaragePro — Werkorders Module
 * Kanban view, detail modal, new WO, status updates, werkregels, invoice-from-WO.
 *
 * @module modules/werkorders
 */

import { API, token, allWO, allKlanten, allFacturen, allBestellingen, DATA, setAllWO } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, woStatusBadge, invStatusBadge, WO_COLS, WO_STATUSES, WO_STATUS_SEQUENCE, woStatusLevel, WO_STATUS_COLORS } from '../utils.js';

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
    html += `<div class="k-col" style="min-width:200px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
        <span style="font-size:12px;font-weight:700;color:#e8e0cc">${col.label}</span>
        <span style="background:${col.color};color:white;font-size:10px;font-weight:700;border-radius:99px;padding:1px 7px">${colWOs.length}</span>
      </div>`;
    if (colWOs.length === 0) {
      html += `<div style="padding:14px;text-align:center;color:#444;font-size:12px;border:1px dashed #333;border-radius:8px">Leeg</div>`;
    } else {
      colWOs.slice(0,10).forEach(w => {
        const plate = w.vehicle_info || w.license_plate || '';
        const plateMatch = plate.match(/^([A-Z0-9][-A-Z0-9]*)/i);
        const plateDisp = plateMatch ? plateMatch[1] : plate;
        html += `<div class="k-card" data-action-click="openWO" data-args-click='[${w.id}]' style="cursor:pointer">
          <div style="display:flex;justify-content:space-between;margin-bottom:6px">
            <span style="font-weight:700;font-size:11px;color:#2563eb">${esc(w.workorder_number)}</span>
            <span style="font-size:10px;color:#777">${fmtDate(w.planned_date || w.start_date || w.created_at)}</span>
          </div>
          <div style="font-weight:600;font-size:13px;color:#e8e0cc;margin-bottom:3px">${esc(w.customer_name || w.customer_id || '—')}</div>
          ${plateDisp ? `<span class="plate" style="font-size:11px">${esc(plateDisp)}</span>` : ''}
          <div style="font-size:11px;color:#9a9a9a;margin-top:6px">${esc(w.description ? w.description.substring(0,40) : '—')}</div>
          ${w.monteur_name ? `<div style="margin-top:6px;font-size:10px;color:#555">👷 ${esc(w.monteur_name)}</div>` : ''}
        </div>`;
      });
    }
    html += `</div>`;
  });

  const kanban = document.getElementById('wo-kanban');
  const listEl = document.getElementById('wo-list');
  kanban.innerHTML = html || '<div style="color:#555;padding:20px">Geen werkorders</div>';
  if (listEl) {
    const rows = wos.map(w => `<tr data-action-click="openWO" data-args-click='[${w.id}]' style="cursor:pointer">
      <td style="padding:8px;font-weight:700;color:#2563eb">${esc(w.workorder_number)}</td>
      <td style="padding:8px">${esc(w.customer_name || w.customer_id || '—')}</td>
      <td style="padding:8px">${esc(w.vehicle_info || w.license_plate || '—')}</td>
      <td style="padding:8px">${woStatusBadge(w.status)}</td>
      <td style="padding:8px">${fmtDate(w.planned_date || w.start_date || w.created_at)}</td>
      <td style="padding:8px;color:#9a9a9a">${esc(w.description ? w.description.substring(0, 60) : '—')}</td>
    </tr>`).join('');
    listEl.innerHTML = wos.length
      ? `<table style="width:100%;border-collapse:collapse;font-size:13px"><thead><tr style="text-align:left;color:#888"><th style="padding:8px">Nummer</th><th style="padding:8px">Klant</th><th style="padding:8px">Voertuig</th><th style="padding:8px">Status</th><th style="padding:8px">Datum</th><th style="padding:8px">Omschrijving</th></tr></thead><tbody>${rows}</tbody></table>`
      : '<div style="color:#555;padding:20px">Geen werkorders</div>';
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

export async function openWO(id) {
  const wo = allWO.find(w => w.id == id);
  const mo = document.getElementById('mo-wo');
  document.getElementById('mo-wo-content').innerHTML = `<div style="text-align:center;padding:40px"><div class="spin" style="margin:0 auto 10px"></div>Laden…</div>`;
  mo.classList.remove('hidden');
  if (!wo) { document.getElementById('mo-wo-content').innerHTML = '<div style="color:#ef4444;padding:20px">Werkorder niet gevonden.</div>'; return; }

  const linesResp = await apiFetchMeta(`workorder-lines?workorder_id=${id}&per_page=100`);
  const lines = linesResp.data?.items || [];

  const statusOptions = WO_STATUSES.map(s =>
    `<option value="${s.code}" ${wo.status===s.code?'selected':''}>${s.label}</option>`
  ).join('');
  const [_sbg,_sfg] = (WO_STATUS_COLORS[wo.status]||'#2a2a2a,#aaa').split(',');

  document.getElementById('mo-wo-content').innerHTML = `
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' style="position:absolute;top:14px;right:14px;background:none;border:none;color:#777;font-size:22px;cursor:pointer;line-height:1">✕</button>
    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px;padding-right:30px">
      <div>
        <div style="font-size:20px;font-weight:800;color:#e8e0cc">Werkorder ${esc(wo.workorder_number||'#'+wo.id)}</div>
        <div style="font-size:13px;color:#9a9a9a;margin-top:4px">${esc(wo.customer_name||'—')} · ${esc(wo.vehicle_info||'—')}</div>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        <div style="font-size:10px;color:#777;text-align:right;margin-right:4px">Handmatige<br>correctie</div>
        <select id="wo-status-sel-${wo.id}" class="inp" style="width:auto;font-size:12px;background:${_sbg};color:${_sfg};border-color:${_sfg};font-weight:700" data-action-change="updateWOStatus" data-args-change='[${wo.id},{"$value":1},true]'>${statusOptions}</select>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px">
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Status</div><div class="wo-status-card" style="margin-top:4px">${woStatusBadge(wo.status)}</div></div>
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Prioriteit</div><div style="font-weight:700;margin-top:3px">${esc(wo.priority||'—')}</div></div>
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Monteur</div><div style="font-weight:700;margin-top:3px;font-size:12px">${esc(wo.monteur_name||'—')}</div></div>
      <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Kostprijs</div><div style="font-weight:700;color:#c18e1f;margin-top:3px">${fmtEur(wo.total_cost||wo.actual_cost)}</div></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;font-size:12px;color:#9a9a9a">
      <div>📅 Gepland: <strong>${fmtDate(wo.planned_date||wo.start_date)}</strong></div>
      <div>🏁 Afwerking: <strong>${fmtDate(wo.expected_completion)}</strong></div>
      <div>📍 Km in: <strong>${wo.km_in ? parseInt(wo.km_in).toLocaleString()+' km' : '—'}</strong></div>
      <div>📍 Km uit: <strong>${wo.km_out ? parseInt(wo.km_out).toLocaleString()+' km' : '—'}</strong></div>
    </div>
    ${wo.description ? `<div class="card" style="padding:12px;margin-bottom:14px;font-size:13px;color:#ccc;line-height:1.5">${esc(wo.description)}</div>` : ''}
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
      <div class="sec" style="font-size:13px">Werkregels (${lines.length})</div>
      <button class="btn-p" style="font-size:11px;padding:4px 10px" data-action-click="toggleWoLineForm" data-args-click='[${wo.id}]'>+ Werkregel</button>
    </div>
    <div id="wo-add-line-form" style="display:none;background:#252525;border-radius:8px;padding:12px;margin-bottom:10px">
      <div style="display:grid;grid-template-columns:1fr 2fr 80px 100px 70px auto;gap:8px;align-items:end">
        <div><div style="font-size:10px;color:#777;margin-bottom:3px">TYPE</div>
          <select id="wl-type" class="inp" style="font-size:12px" data-action-change="wlTypeChange" data-args-change='[{"$this":1}]'><option value="arbeid">Arbeid</option><option value="onderdeel">Onderdeel</option><option value="extern">Extern</option></select></div>
        <div><div style="font-size:10px;color:#777;margin-bottom:3px">OMSCHRIJVING *</div><input id="wl-desc" class="inp" style="font-size:12px" placeholder="Bijv. Olie verversen 5W30"></div>
        <div><div style="font-size:10px;color:#777;margin-bottom:3px">AANTAL</div><input id="wl-qty" class="inp" type="number" step="0.5" value="1" style="font-size:12px"></div>
        <div><div style="font-size:10px;color:#777;margin-bottom:3px">PRIJS (€)</div><input id="wl-price" class="inp" type="number" step="0.01" placeholder="0.00" style="font-size:12px"></div>
        <div><div style="font-size:10px;color:#777;margin-bottom:3px">BTW%</div><select id="wl-vat" class="inp" style="font-size:12px"><option value="21">21%</option><option value="6">6%</option><option value="0">0%</option></select></div>
        <div><button class="btn-p" id="wl-save-btn" style="font-size:12px;padding:6px 12px" data-action-click="saveWoLijn" data-args-click='[${wo.id}]'>&#43; Toevoegen</button></div>
      </div>
      <div id="wl-err" style="color:#f87171;font-size:12px;margin-top:6px;display:none"></div>
    </div>
    ${lines.length ? `<table class="tbl"><thead><tr><th>Type</th><th>Voorraad</th><th>Omschrijving</th><th>Aantal</th><th>Prijs/stuk</th><th>BTW%</th><th>Totaal excl.</th></tr></thead><tbody>
      ${lines.map(l => `<tr style="background:${l.from_stock ? '#052e16' : 'transparent'}">
        <td><span class="badge" style="background:${l.type==='arbeid'?'#14532d':'#1e3a5f'};color:${l.type==='arbeid'?'#86efac':'#93c5fd'};text-transform:capitalize">${esc(l.type||'—')}</span></td>
        <td style="text-align:center;padding:4px">${l.type==='onderdeel' ? `<label title="Uit eigen voorraad" style="cursor:${l.from_stock?'default':'pointer'};display:flex;align-items:center;justify-content:center;gap:4px"><input type="checkbox" ${l.from_stock?'checked disabled':''} data-action-change="markUitEigenVoorraad" data-args-change='[${l.id},{"$this":1}]' style="accent-color:#a3e635;cursor:${l.from_stock?'default':'pointer'}"> <span style="font-size:9px;color:${l.from_stock?'#a3e635':'#666'}">${l.from_stock?'✓ Eigen':'Eigen'}</span></label>` : '<span style="color:#444">—</span>'}</td>
        <td style="font-size:12px">${esc(l.description||'—')}</td>
        <td style="text-align:center">${parseFloat(l.quantity||1).toFixed(2)}</td>
        <td style="text-align:right">${fmtEur(l.unit_price)}</td>
        <td style="text-align:center;color:#777">${parseFloat(l.vat_percentage ?? 21).toFixed(0)}%</td>
        <td style="text-align:right;font-weight:700;color:${l.from_stock?'#a3e635':'inherit'}">${fmtEur(l.total)}</td>
      </tr>`).join('')}
    </tbody><tfoot>
      ${(() => {
        const exclBtw = lines.reduce((s,l)=>s+parseFloat(l.total||0),0);
        const btwAmt  = lines.reduce((s,l)=>s+parseFloat(l.total||0)*parseFloat(l.vat_percentage||0)/100,0);
        const inclBtw = exclBtw + btwAmt;
        return `<tr><td colspan="6" style="text-align:right;font-size:12px;color:#777;padding:4px 10px">Subtotaal excl. BTW</td><td style="text-align:right;padding:4px 10px;font-weight:600">${fmtEur(exclBtw)}</td></tr>
        <tr><td colspan="6" style="text-align:right;font-size:12px;color:#777;padding:4px 10px">BTW</td><td style="text-align:right;padding:4px 10px;color:#777">${fmtEur(btwAmt)}</td></tr>
        <tr style="border-top:2px solid #D4AF37"><td colspan="6" style="text-align:right;font-size:13px;font-weight:800;color:#D4AF37;padding:6px 10px">TOTAAL incl. BTW</td><td style="text-align:right;font-weight:900;color:#D4AF37;font-size:15px;padding:6px 10px">${fmtEur(inclBtw)}</td></tr>`;
      })()}
    </tfoot></table>`
    : '<div style="color:#555;font-size:13px;padding:8px 0">Nog geen werkregels toegevoegd.</div>'}
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      ${lines.some(l => l.type === 'onderdeel') ? `<button id="btn-bestel-${wo.id}" class="btn-g" style="border-color:#a3e635;color:#a3e635" data-action-click="bestelOnderdelenFromWO" data-args-click='[${wo.id}]'>🛒 Bestel onderdelen</button>` : ''}
      ${lines.length > 0 ? `<button class="btn-p" data-action-click="createInvoiceFromWO" data-args-click='[${wo.id}]'>📄 Factureer Werkbon</button>` : ''}
      <button class="btn-g" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["show","facturatie",null]]]'>→ Facturatie</button>
    </div>`;
}

export function toggleWoLineForm(woId) {
  const f = document.getElementById('wo-add-line-form');
  if (!f) return;
  const hidden = f.style.display === 'none';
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
    const j = await r.json();
    if (j.success || r.ok) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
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
  mo.classList.remove('hidden');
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
    const j = await r.json();
    if (j.success) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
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
      const labelOf = s => (WO_STATUSES.find(x=>x.code===s)||{label:s}).label;
      if (newLvl < curLvl) {
        const ok = confirm(`⚠️ Handmatige correctie — Terug in de flow\n\nVan: ${labelOf(wo.status)}\nNaar: ${labelOf(newStatus)}\n\nJe gaat terug in de workflow. Dit is toegestaan als de situatie het vereist.\nKlik OK om te bevestigen.`);
        if (!ok) { const sel = document.getElementById('wo-status-sel-'+id); if (sel) sel.value = wo.status; return false; }
      } else if (newLvl - curLvl > 3) {
        const ok = confirm(`⚠️ Statussprong — ${newLvl - curLvl - 1} stap(pen) overgeslagen\n\nVan: ${labelOf(wo.status)}\nNaar: ${labelOf(newStatus)}\n\nWeet je zeker dat je deze stappen wilt overslaan?\nKlik OK om te bevestigen.`);
        if (!ok) { const sel = document.getElementById('wo-status-sel-'+id); if (sel) sel.value = wo.status; return false; }
      }
    }
  }
  try {
    const r = await apiFetchRaw(`${API}/workorders/${id}`, {
      method: 'PUT',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify({status: newStatus}),
    });
    const j = await r.json();
    if (j.success) {
      const idx = allWO.findIndex(w => w.id == id);
      if (idx >= 0) allWO[idx].status = newStatus;
      renderWerkorders();
      import('./dashboard.js').then(m => m.renderDashboard());
      const statusCard = document.querySelector('#mo-wo-content .wo-status-card');
      if (statusCard) statusCard.innerHTML = woStatusBadge(newStatus);
    } else {
      alert('Fout: kon status niet wijzigen (' + (j.message||r.status) + ')'); return false;
    }
  } catch(e) { console.error('Status update failed', e); alert('Verbindingsfout bij statuswijziging'); return false; }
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
    alert('❌ Netwerkfout: ' + e.message);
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
    alert('❌ Netwerkfout: ' + e.message);
    if (btn) { btn.disabled = false; btn.innerHTML = '🛒 Bestel onderdelen'; }
  }
}

export async function createInvoiceFromWO(woId) {
  if (!confirm('Factuur aanmaken vanuit werkorder? Alle werkregels worden gekopieerd als factuurregels.')) return;
  try {
    const r = await apiFetchRaw(`${API}/invoices/from-workorder/${woId}`, {
      method: 'POST',
      headers: { 'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json' },
    });
    const j = await r.json();
    if (j.success) {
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
    alert('Verbindingsfout: ' + e.message);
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
