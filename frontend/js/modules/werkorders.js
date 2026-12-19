/**
 * GaragePro — Werkorders Module
 * Kanban view, detail modal, new WO, status updates, werkregels, invoice-from-WO.
 *
 * @module modules/werkorders
 */

import { API, allWO, allKlanten, allFacturen, DATA, getLaborRate } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage, fetchAll } from '../api.js';
import { esc, fmtDate, fmtEur, woStatusBadge, woStatusLabel, WO_COLS, WO_STATUSES, woStatusLevel, WO_STATUS_SELECT_CLASS, vinOf, vinHTML, compatibleVinsOf, truncatedNote, truncatedOption, todayISO } from '../utils.js';
import { beErrorMessage, copyText, guardStart, guardEnd, pick, carpassBadge, carpassStatusOf, vinServerError } from './wetgeving.js';
import { t } from '../i18n.js';

let woFilter = '', woStatusFilter = '';
let _currentWoId = null;

/** VIN van een werkorder: eigen veld of via het gekoppelde voertuig. */
export function vinOfWo(wo) {
  if (!wo) return '';
  return vinOf(wo) || vinOf((DATA.voertuigen || []).find(v => v.id == wo.vehicle_id) || {});
}
function plateOfWo(wo) {
  const v = (DATA.voertuigen || []).find(x => x.id == wo?.vehicle_id);
  return v?.license_plate || wo?.license_plate || wo?.vehicle_info || '—';
}
let woView = 'kanban';
const LABOR_VAT = 21;

// GP-080/082/083: vergrendelde statussen (canoniek + legacy NL).
// Bewerken kan tot facturatie/aflevering/annulering; daarna alleen
// nog creditnota/nieuwe werkorder. De server dwingt dit ook af (422).
const WO_LOCKED_STATUSES = ['INVOICED', 'CANCELLED', 'DELIVERED',
  'GEFACTUREERD', 'GEANNULEERD', 'BETAALD', 'AFGELEVERD'];
// Backend (InvoiceService::createFromWorkOrder, GP-083) factureert
// alleen COMPLETED of DELIVERED (auto al mee vóór facturatie); de UI
// spiegelt dat i.p.v. een knop te tonen die 422 geeft.
const WO_INVOICEABLE_STATUSES = ['COMPLETED', 'DELIVERED'];
const WO_DELIVERABLE_STATUSES = ['COMPLETED', 'INVOICED', 'KLAAR',
  'AFGEWERKT', 'KWALITEITSCONTROLE', 'GEFACTUREERD', 'BETAALD'];
let _currentLines = [];
let _currentWoTotalIncl = 0;
function woLocked(wo) { return WO_LOCKED_STATUSES.includes(wo?.status); }
function invoiceForWo(woId) {
  return (allFacturen || []).find(f =>
    (f.workorder_id ?? f.work_order_id) == woId
    && String(f.type || 'factuur').toLowerCase() !== 'creditnota'
    && f.payment_status !== 'geannuleerd') || null;
}
function woMsgBox(id, html, cls) {
  const el = document.getElementById(id);
  if (el) el.innerHTML = `<div class="${cls || 'gp-ok'}" role="status">${esc(html)}</div>`;
}

export function renderWerkorders(list) {
  // Refresh (geen lijst) behoudt zoek-/statusfilter i.p.v. te resetten.
  if (list === undefined && (woFilter || woStatusFilter)) { applyWOFilter(); return; }
  const wos = list || allWO;
  const total = wos.length;
  document.getElementById('wo-subtitle').textContent = t(total === 1 ? 'wo.countOne' : 'wo.countMany', { count: total });

  let html = '';
  WO_COLS.forEach(col => {
    let colWOs = wos.filter(w => col.keys.includes(w.status));
    html += `<div class="k-col u370">
      <div class="u72">
        <span class="u308">${esc(col.labelKey ? t(col.labelKey) : col.label)}</span>
        <span class="${col.cls}">${colWOs.length}</span>
      </div>`;
    if (colWOs.length === 0) {
      html += `<div class="u393">${esc(t('wo.empty'))}</div>`;
    } else {
      colWOs.slice(0,10).forEach(w => {
        const plate = w.vehicle_info || w.license_plate || '';
        const plateMatch = plate.match(/^([A-Z0-9][-A-Z0-9]*)/i);
        const plateDisp = plateMatch ? plateMatch[1] : plate;
        html += `<div class="k-card u27" data-action-click="openWO" data-args-click='[${Number(w.id)||0}]'>
          <div class="u245">
            <span class="u346">${esc(w.workorder_number)}</span>
            <span class="u55">${fmtDate(w.planned_date || w.start_date || w.created_at)}</span>
          </div>
          <div class="u341">${esc(w.customer_name || w.customer_id || '—')}</div>
          ${plateDisp ? `<span class="plate u6">${esc(plateDisp)}</span>` : ''}
          ${vinOfWo(w) ? `<div>${vinHTML(vinOfWo(w))}</div>` : ''}
          <div class="u295">${esc(w.description ? w.description.substring(0,40) : '—')}</div>
          ${w.monteur_name ? `<div class="u366">👷 ${esc(w.monteur_name)}</div>` : ''}
        </div>`;
      });
      html += truncatedNote(10, colWOs.length);
    }
    html += `</div>`;
  });

  const kanban = document.getElementById('wo-kanban');
  const listEl = document.getElementById('wo-list');
  kanban.innerHTML = html || `<div class="u95">${esc(t('wo.none'))}</div>`;
  if (listEl) {
    const rows = wos.map(w => `<tr data-action-click="openWO" data-args-click='[${Number(w.id)||0}]' class="u27">
      <td class="u401">${esc(w.workorder_number)}</td>
      <td class="u25">${esc(w.customer_name || w.customer_id || '—')}</td>
      <td class="u25">${esc(w.vehicle_info || w.license_plate || '—')}${vinOfWo(w) ? `<div>${vinHTML(vinOfWo(w))}</div>` : ''}</td>
      <td class="u25">${woStatusBadge(w.status)}</td>
      <td class="u25">${fmtDate(w.planned_date || w.start_date || w.created_at)}</td>
      <td class="u400">${esc(w.description ? w.description.substring(0, 60) : '—')}</td>
    </tr>`).join('');
    listEl.innerHTML = wos.length
      ? `<table class="u424"><thead><tr class="u412"><th class="u25">${esc(t('wo.colNumber'))}</th><th class="u25">${esc(t('common.customer'))}</th><th class="u25">${esc(t('common.vehicle'))}</th><th class="u25">${esc(t('common.status'))}</th><th class="u25">${esc(t('common.date'))}</th><th class="u25">${esc(t('common.description'))}</th></tr></thead><tbody>${rows}</tbody></table>`
      : `<div class="u95">${esc(t('wo.none'))}</div>`;
  }
  kanban.style.display = woView === 'kanban' ? 'flex' : 'none';
  if (listEl) listEl.style.display = woView === 'list' ? 'block' : 'none';
  const btn = document.getElementById('wo-view-btn');
  if (btn) btn.textContent = woView === 'kanban' ? t('wo.list') : t('wo.kanban');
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
  if (woFilter) list = list.filter(w => JSON.stringify(w).toLowerCase().includes(woFilter)
    || vinOfWo(w).toLowerCase().includes(woFilter.replace(/[\s-]/g, '')));
  renderWerkorders(list);
}

let _woDetailSeq = 0;
export async function openWO(id) {
  _currentWoId = id;
  const seq = ++_woDetailSeq;
  const wo = allWO.find(w => w.id == id);
  const mo = document.getElementById('mo-wo');
  document.getElementById('mo-wo-content').innerHTML = `<div class="u42"><div class="spin u30"></div>${esc(t('common.loading'))}</div>`;
  window.openModal('mo-wo');
  if (!wo) { document.getElementById('mo-wo-content').innerHTML = `<div class="u70">${esc(t('wo.notFound'))}</div>`; return; }

  const [linesResp] = await Promise.all([
    apiFetchMeta(`workorder-lines?workorder_id=${id}&per_page=100`),
    syncCarpassDetail(wo),
  ]);
  if (seq !== _woDetailSeq) return; // nieuwere werkorder geopend: stale antwoord negeren
  const lines = linesResp.data?.items || [];
  _currentLines = lines;
  _currentWoTotalIncl = lines.reduce((sum, l) =>
    sum + parseFloat(l.total || 0) * (1 + parseFloat(l.vat_percentage || 0) / 100), 0);

  // Huidige status altijd als optie tonen, ook als het een legacy
  // NL-flowcode is die niet in WO_STATUSES (canonieke Engelse codes)
  // zit; anders toont de select misleidend OPEN als huidige status.
  // De legacy-optie is disabled: de frontend stuurt alleen canonieke
  // Engelse codes terug, NL is alleen weergave.
  const statusOptions = (WO_STATUSES.some(s => s.code === wo.status)
    ? WO_STATUSES
    : [{ code: wo.status, label: woStatusLabel(wo.status), legacy: true }, ...WO_STATUSES]
  ).map(s =>
    `<option value="${esc(s.code)}" ${wo.status===s.code?'selected':''}${s.legacy?' disabled':''}>${esc(s.labelKey ? t(s.labelKey) : s.label)}</option>`
  ).join('');
  const _scls = WO_STATUS_SELECT_CLASS[wo.status] || 'u540';

  document.getElementById('mo-wo-content').innerHTML = `
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' class="u10">✕</button>
    <div class="u106">
      <div>
        <div class="u59">Werkorder ${esc(wo.workorder_number||'#'+wo.id)}</div>
        <div class="u126">${esc(wo.customer_name||'—')} · ${esc(wo.vehicle_info||'—')}</div>
        <div>${vinHTML(vinOfWo(wo), { missing: true })}</div>
      </div>
      <div class="u51">
        <div class="u273">Handmatige<br>correctie</div>
        <select id="wo-status-sel-${Number(wo.id)||0}" class="inp ${_scls}" data-action-change="updateWOStatus" data-args-change='[${Number(wo.id)||0},{"$value":1},true]'>${statusOptions}</select>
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
      <div>🏁 Afwerking: <strong>${fmtDate(wo.estimated_completion_date || wo.expected_completion)}</strong></div>
      <div>📍 Km in: <strong>${wo.km_in ? parseInt(wo.km_in).toLocaleString()+' km' : '—'}</strong></div>
      <div>📍 Km uit: <strong>${wo.km_out ? parseInt(wo.km_out).toLocaleString()+' km' : '—'}</strong></div>
    </div>
    ${wo.description ? `<div class="card u387">${esc(wo.description)}</div>` : ''}
    ${woEditHeadHTML(wo)}
    <div class="u235">
      <div class="sec u3">Werkregels (${lines.length})</div>
      ${woLocked(wo) ? '' : `<button class="btn-p u121" data-action-click="toggleWoLineForm" data-args-click='[${Number(wo.id)||0}]'>+ Werkregel</button>`}
    </div>
    <div id="wo-add-line-form" class="u263">
      <div id="wl-stock-wrap" class="hidden gp-stock-wrap">
        <div class="u36">${esc(t('wo.stockItem'))}</div>
        <input id="wl-stock" class="inp u4" list="wl-stock-list" autocomplete="off"
          placeholder="${esc(t('wo.stockSearchPlaceholder'))}"
          data-action-input="wlStockInput" data-args-input='[{"$this":1}]'>
        <datalist id="wl-stock-list"></datalist>
        <div id="wl-stock-vin" class="gp-vin-context" aria-live="polite"></div>
        <div id="wl-stock-hint" class="gp-stock-hint">${esc(t('wo.stockHint'))}</div>
      </div>
      <div class="u254">
        <div><div class="u36">TYPE</div>
          <select id="wl-type" class="inp u4" data-action-change="wlTypeChange" data-args-change='[{"$this":1}]'><option value="arbeid">Arbeid</option><option value="onderdeel">Onderdeel</option><option value="extern">Extern</option></select></div>
        <div><div class="u36">OMSCHRIJVING *</div><input id="wl-desc" class="inp u4" placeholder="Bijv. Olie verversen 5W30"></div>
        <div><div class="u36">AANTAL</div><input id="wl-qty" class="inp u4" type="number" step="0.5" value="1"></div>
        <div><div class="u36">PRIJS (€)</div><input id="wl-price" class="inp u4" type="number" step="0.01" placeholder="0.00"></div>
        <div><div class="u36">BTW%</div><select id="wl-vat" class="inp u4"><option value="21">21%</option><option value="6">6%</option><option value="0">0%</option></select></div>
        <div><button class="btn-p u310" id="wl-save-btn" data-action-click="saveWoLijn" data-args-click='[${Number(wo.id)||0}]'>&#43; Toevoegen</button></div>
      </div>
      <div id="wl-err" class="u97"></div>
    </div>
    ${woLocked(wo) && lines.length ? `<div class="gp-warn" role="note">${esc(t('wo.lineLocked'))}</div>` : ''}
    ${lines.length ? `<div class="gp-table-wrap"><table class="tbl"><thead><tr><th>Type</th><th>Voorraad</th><th>Omschrijving</th><th>Aantal</th><th>Prijs/stuk</th><th>BTW%</th><th>Totaal excl.</th>${woLocked(wo) ? '' : `<th>${esc(t('common.actions'))}</th>`}</tr></thead><tbody>
      ${lines.map(l => `<tr class="${l.from_stock ? 'u440' : 'u496'}">
        <td><span class="badge ${l.type==='arbeid' ? 'u444' : 'u447'}">${esc(l.type||'—')}</span></td>
        <td class="u411">${l.type==='onderdeel' ? `<label title="Uit eigen voorraad" class="${l.from_stock ? 'u510' : 'u511'}"><input type="checkbox" ${l.from_stock?'checked disabled':''} data-action-change="markUitEigenVoorraad" data-args-change='[${Number(l.id)||0},{"$this":1}]' class="${l.from_stock ? 'u438' : 'u439'}"> <span class="${l.from_stock ? 'u523' : 'u522'}">${l.from_stock?'✓ Eigen':'Eigen'}</span></label>` : '<span class="u185">—</span>'}</td>
        <td class="u4">${esc(l.description||'—')}${l.stock_item_id ? `<div class="gp-stock-code">${esc(stockCodeOf(l.stock_item_id))}</div>` : ''}</td>
        <td class="u142">${(parseFloat(l.quantity) || 1).toFixed(2)}</td>
        <td class="u31">${fmtEur(l.unit_price)}</td>
        <td class="u408">${l.vat_percentage == null ? '—' : (parseFloat(l.vat_percentage) || 0).toFixed(0) + '%'}</td>
        <td class="${l.from_stock ? 'u537' : 'u538'}">${fmtEur(l.total)}</td>
        ${woLocked(wo) ? '' : `<td><div class="gp-row-actions">
          <button class="btn-g" data-action-click="editWoLine" data-args-click='[${Number(l.id)||0}]' aria-label="${esc(t('wo.lineEdit'))}: ${esc(l.description || '')}">✏️ ${esc(t('common.edit'))}</button>
          <button class="btn-g" data-action-click="deleteWoLine" data-args-click='[${Number(l.id)||0},${Number(wo.id)||0},{"$this":1}]' aria-label="${esc(t('common.delete'))}: ${esc(l.description || '')}">🗑️ ${esc(t('common.delete'))}</button>
        </div></td>`}
      </tr>`).join('')}
    </tbody><tfoot>
      ${(() => {
        const exclBtw = lines.reduce((s,l)=>s+parseFloat(l.total||0),0);
        const btwAmt  = lines.reduce((s,l)=>s+parseFloat(l.total||0)*parseFloat(l.vat_percentage||0)/100,0);
        const inclBtw = exclBtw + btwAmt;
        return `<tr><td colspan="${woLocked(wo) ? 6 : 7}" class="u144">Subtotaal excl. BTW</td><td class="u422">${fmtEur(exclBtw)}</td></tr>
        <tr><td colspan="${woLocked(wo) ? 6 : 7}" class="u144">BTW</td><td class="u421">${fmtEur(btwAmt)}</td></tr>
        <tr class="u184"><td colspan="${woLocked(wo) ? 6 : 7}" class="u415">TOTAAL incl. BTW</td><td class="u420">${fmtEur(inclBtw)}</td></tr>`;
      })()}
    </tfoot></table></div>`
    : '<div class="u190">Nog geen werkregels toegevoegd.</div>'}
    <div id="wo-line-msg" aria-live="polite"></div>
    ${woEditLineFormHTML(wo)}
    ${woWetgevingHTML(wo)}
    ${woInspectieHTML(wo)}
    ${woDeliveryHTML(wo, lines)}
    <div class="u104">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      ${lines.some(l => l.type === 'onderdeel') ? `<button id="btn-bestel-${Number(wo.id)||0}" class="btn-g u182" data-action-click="bestelOnderdelenFromWO" data-args-click='[${Number(wo.id)||0}]'>🛒 Bestel onderdelen</button>` : ''}
      ${lines.length > 0 && WO_INVOICEABLE_STATUSES.includes(wo.status) && !invoiceForWo(wo.id)
        ? `<button class="btn-p" id="wo-invoice-btn" data-action-click="createInvoiceFromWO" data-args-click='[${Number(wo.id)||0}]'>${esc(t('wo.invoiceBtn'))} · ${fmtEur(_currentWoTotalIncl)}</button>`
        : (lines.length > 0 && !woLocked(wo)
          ? `<span class="gp-plate-hint" id="wo-invoice-hint" role="note">${esc(t('wo.invoiceOnlyCompleted', { status: woStatusLabel(wo.status) }))}</span>` : '')}
      <button class="btn-g" data-action-click="registerFromWO" data-args-click='[${Number(wo.id)||0}]'>${esc(t('wo.registerIntake'))}</button>
      <button class="btn-g" data-action-click="__seq" data-args-click='[[["closeModal","mo-wo"],["show","facturatie",null]]]'>→ Facturatie</button>
    </div>`;
  loadInspectionPhotos(wo);
}

export function toggleWoLineForm(woId) {
  const f = document.getElementById('wo-add-line-form');
  if (!f) return;
  const hidden = getComputedStyle(f).display === 'none';
  f.style.display = hidden ? 'block' : 'none';
  if (hidden) {
    document.getElementById('wl-desc').value  = '';
    document.getElementById('wl-qty').value   = '1';
    document.getElementById('wl-price').value = getLaborRate();
    document.getElementById('wl-type').value  = 'arbeid';
    resetWlStock();
    document.getElementById('wl-err').style.display = 'none';
    const btn = document.getElementById('wl-save-btn');
    if (btn) { btn.disabled = false; btn.innerHTML = '&#43; Toevoegen'; }
  }
}

export async function saveWoLijn(woId) {
  const woGuard = allWO.find(w => w.id == woId);
  if (woGuard && woLocked(woGuard)) { alert(t('wo.lineLocked')); return; }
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

  const lineType = document.getElementById('wl-type').value;
  // Onderdeel-regel zonder stock_item_id kan nooit besteld worden
  // (orders/from-workorder groepeert via het artikel + leverancier),
  // dus een keuze afdwingen i.p.v. stil een dode regel opslaan.
  // Arbeid/extern blijven bewust zonder stock-koppeling.
  if (lineType === 'onderdeel' && !_wlStockId) {
    errEl.textContent = t('wo.stockRequired');
    errEl.style.display = 'block';
    document.getElementById('wl-stock')?.focus();
    return;
  }
  const payload = {
    workorder_id:   woId,
    type:           lineType,
    description:    desc,
    quantity:       qty,
    unit_price:     price,
    vat_percentage: vat,
  };
  if (lineType === 'onderdeel' && _wlStockId) payload.stock_item_id = _wlStockId;

  btn.disabled = true; btn.textContent = 'Opslaan…';
  try {
    const r = await apiFetchRaw(`${API}/workorder-lines`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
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
    allKlanten.slice(0,500).map(k => `<option value="${Number(k.id)||0}">${esc(k.name)}</option>`).join('') + truncatedOption(500, allKlanten.length);
  const monteurSel = document.getElementById('nwo-monteur');
  monteurSel.innerHTML = '<option value="">— Geen —</option>' +
    (DATA.personeel||[]).map(p => `<option value="${Number(p.id)||0}">${esc(p.name||p.first_name||'#'+p.id)}</option>`).join('');
  if (vehicleId) {
    const v = (DATA.voertuigen||[]).find(x => x.id == vehicleId);
    if (v && v.customer_id) {
      klantSel.value = v.customer_id;
      nwoLoadVoertuigen(vehicleId);
    }
  } else {
    document.getElementById('nwo-voertuig').innerHTML = '<option value="">— Selecteer eerst klant —</option>';
  }
  nwoVehicleChange();
  ['nwo-desc', 'nwo-note', 'nwo-km', 'nwo-uren', 'nwo-klaar'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nwo-datum').value = todayISO();
  document.getElementById('nwo-err').style.display = 'none';
  const btn = document.getElementById('nwo-save-btn');
  btn.disabled = false; btn.textContent = 'Werkorder aanmaken';
  window.openModal('mo-new-wo');
}

export function openNewWOForKlant(klantId) {
  openNewWO();
  const sel = document.getElementById('nwo-klant');
  if (sel) sel.value = klantId;
  nwoLoadVoertuigen();
}

export function nwoLoadVoertuigen(preSelectId) {
  const klantId = document.getElementById('nwo-klant').value;
  const vSel = document.getElementById('nwo-voertuig');
  if (!klantId) { vSel.innerHTML = '<option value="">— Selecteer eerst klant —</option>'; return; }
  const vts = (DATA.voertuigen||[]).filter(v => v.customer_id == klantId);
  vSel.innerHTML = '<option value="">— Geen voertuig —</option>' +
    vts.map(v => `<option value="${Number(v.id)||0}" ${v.id==preSelectId?'selected':''}>${esc(v.license_plate)} – ${esc(v.make||'')} ${esc(v.model||'')}${vinOf(v) ? ' · VIN ' + esc(vinOf(v)) : ''}</option>`).join('');
  nwoVehicleChange();
}

/** Toon de VIN van het gekozen voertuig bij werkorder-aanmaak. */
export function nwoVehicleChange() {
  const el = document.getElementById('nwo-vin-context');
  if (!el) return;
  const vid = document.getElementById('nwo-voertuig')?.value;
  const v = (DATA.voertuigen || []).find(x => x.id == vid);
  el.innerHTML = v ? vinHTML(v, { missing: true }) : '';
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
      headers: { 'Content-Type': 'application/json' },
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
      errEl.textContent = vinServerError(r.status, j) || apiErrorMessage(j, 'Onbekende fout.');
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
  // GP-082: Afgeleverd alleen vanuit afgewerkt/gefactureerd en met
  // checklist-bevestiging, ook via de handmatige status-select.
  if (newStatus === 'DELIVERED') {
    const woD = allWO.find(w => w.id == id);
    const selD = document.getElementById('wo-status-sel-' + id);
    if (!woD || !WO_DELIVERABLE_STATUSES.includes(woD.status)) {
      alert(t('wo.deliverOnlyReady', { status: woStatusLabel(woD?.status) }));
      if (selD && woD) selD.value = woD.status;
      return false;
    }
    const openD = woDeliveryChecks(woD).filter(c => c.state !== 'done').map(c => c.label);
    if (!confirm(t('wo.deliverConfirm', {
      number: woD.workorder_number || ('#' + id),
      open: openD.length ? openD.join(', ') : t('wo.deliverNoneOpen'),
    }))) {
      if (selD) selD.value = woD.status;
      return false;
    }
  }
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
      headers: { 'Content-Type': 'application/json' },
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
      alert(t('msg.statusChangeFailed') + ' (' + apiErrorMessage(j, 'HTTP ' + r.status) + ')');
      const wo = allWO.find(w => w.id == id);
      if (sel && wo) sel.value = wo.status;
      return false;
    }
  } catch(e) {
    console.error('Status update failed', e);
    alert(t('msg.statusConnFailed'));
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
      if (window.refreshData) window.refreshData(true);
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
  const wo = allWO.find(w => w.id == woId);
  // GP-083: UI-guard spiegelt de backend; nooit factureren vanuit
  // OPEN/GEANNULEERD/enz., ook niet via een oude gerenderde knop.
  if (!wo || !WO_INVOICEABLE_STATUSES.includes(wo.status)) {
    alert(t('wo.invoiceOnlyCompleted', { status: woStatusLabel(wo?.status) }));
    return;
  }
  if (!confirm(t('wo.invoiceConfirm', {
    number: wo.workorder_number || ('#' + woId),
    status: woStatusLabel(wo.status),
    count: _currentLines.length,
    amount: fmtEur(_currentWoTotalIncl),
  }))) return;
  _creatingInvoice = true;
  try {
    const r = await apiFetchRaw(`${API}/invoices/from-workorder/${woId}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const inv   = j.data?.invoice || {};
      const lines = j.data?.lines  || [];
      allFacturen.unshift({ ...inv, lines });
      const widx = allWO.findIndex(w => w.id == woId);
      if (widx >= 0) allWO[widx].status = 'INVOICED';
      renderWerkorders();
      window.closeModal('mo-wo');
      window.show('facturatie', null);
      // GP-081: land in het factuurdetail (vervolgactie), niet alleen
      // in de lijst met een alert.
      if (inv.id && window.openFactuurDetail) {
        setTimeout(() => window.openFactuurDetail(inv.id), 200);
      } else {
        setTimeout(() => alert('✅ ' + t('msg.invoiceCreated', { nr: inv.invoice_number, count: lines.length })), 200);
      }
    } else {
      // Nette 422-melding van de server (statusguard/duplicaat).
      alert(t('wo.invoiceFailed', {
        error: apiErrorMessage(j, t('msg.unknownError')),
      }));
    }
  } catch (e) {
    alert(t('msg.connRetry'));
  } finally {
    _creatingInvoice = false;
  }
}

// ── Werkbon afronden: Car-Pass, auto klaar, betaallink, inspectie ──
// Backend-contract (docs/BELGISCHE_WETGEVING.md + sync-ronde):
//   GET  carpass/workorder-status/{woId} → {status, observation{...}}
//   GET  carpass/standard-terms          → {activities[], templates[]}
//   POST carpass/queue/{woId}            {mileage?, work_description?} → queued
//   POST carpass/retry/{woId}            alleen na failed/issue/rejected
//   POST workorders/{id}/notify-ready    → {queued, sent, message|reason}
//   GET  workorders/{id}/payment-link    → {payment_link, invoice_id, ...}
//   POST workorders/{id}/inspection      multipart: items(JSON), notes, photos[]
// Legacy carpass/submit+description blijven alleen als 404-fallback.
// Werkordervelden tolerant: carpass_status, carpass_error,
// work_description|werkenbeschrijving, carpass_terms|standard_terms,
// payment_link|portal_url, approval_status.

let _carpassTermsPromise = null;
function fetchCarpassTerms() {
  if (!_carpassTermsPromise) {
    _carpassTermsPromise = (async () => {
      try {
        const r = await apiFetchRaw(`${API}/carpass/standard-terms`,
          {});
        if (!r.ok) return null;
        const j = await readJson(r);
        if (!isApiSuccess(r, j)) return null;
        const d = j.data || {};
        const labels = [
          ...(Array.isArray(d.templates) ? d.templates : []),
          ...(Array.isArray(d.activities)
            ? d.activities.map(a => a?.label_nl || a?.label || a).filter(Boolean)
            : []),
        ].map(String);
        return [...new Set(labels)];
      } catch (_) {
        return null;
      }
    })();
  }
  return _carpassTermsPromise;
}

// Haal Car-Pass-status + standaardtermen op en merge in de werkbon.
// Tolerant: bij fout blijft de bestaande (legacy) weergave staan.
async function syncCarpassDetail(wo) {
  try {
    const [statusResp, terms] = await Promise.all([
      apiFetchRaw(`${API}/carpass/workorder-status/${wo.id}`,
        {})
        .then(async r => (r.ok ? readJson(r) : null))
        .catch(() => null),
      fetchCarpassTerms(),
    ]);
    const d = statusResp?.data;
    if (d) {
      if (d.status) wo.carpass_status = d.status;
      wo.carpass_description_pending = !!d.description_pending;
      const obs = d.observation;
      if (obs) {
        wo.carpass = obs;
        if (obs.request_guid) wo.carpass_guid = obs.request_guid;
        if (obs.error) wo.carpass_error = obs.error;
        if (obs.work_description && !wo.work_description) {
          wo.work_description = obs.work_description;
        }
      }
    }
    if (Array.isArray(terms) && terms.length) wo.standard_terms = terms;
  } catch (_) { /* tolerant: detail opent ook zonder Car-Pass-sync */ }
}

const CARPASS_STANDAARDTERMEN = [
  'Onderhoud uitgevoerd volgens voorschrift',
  'Olie en oliefilter vervangen',
  'Remmen gecontroleerd',
  'Remblokken vervangen',
  'Banden vervangen',
  'Diagnose uitgevoerd',
  'Keuring voorbereid / herkeuring',
  'Airco onderhoud uitgevoerd',
  'Distributie vervangen',
  'Batterij vervangen',
];

function woWetgevingHTML(wo) {
  const status = carpassStatusOf(wo);
  const error = pick(wo, ['carpass_error', 'car_pass_error']) || wo.carpass?.error;
  const beschrijving = pick(wo, ['work_description', 'werkenbeschrijving', 'carpass_description'])
    || wo.carpass?.description || '';
  const termen = pick(wo, ['carpass_terms', 'standard_terms', 'standaardtermen']);
  const termList = (Array.isArray(termen) && termen.length ? termen : CARPASS_STANDAARDTERMEN)
    .map(t => (typeof t === 'string' ? t : (t?.label_nl || t?.label || ''))).filter(Boolean);
  const klaar = ['COMPLETED', 'KLAAR', 'AFGEWERKT', 'KWALITEITSCONTROLE', 'AFGELEVERD', 'DELIVERED'].includes(wo.status);
  return `
  <div class="gp-section" aria-label="Car-Pass en afronding">
    <div class="gp-section-title">Afronding &amp; Car-Pass ${carpassBadge(wo)}</div>
    <div>${vinHTML(vinOfWo(wo), { missing: true })}</div>
    <div class="gp-kv">
      <div><div class="lbl">Km in</div><div>${wo.km_in ? parseInt(wo.km_in).toLocaleString() + ' km' : '—'}</div></div>
      <div><label class="lbl" for="wo-km-out">Km uit</label>
        <input id="wo-km-out" class="inp" type="number" min="0" value="${esc(wo.km_out || '')}" placeholder="Km-stand bij aflevering"></div>
    </div>
    ${error ? `<div class="gp-err" role="alert">Car-Pass-fout: ${esc(error)}</div>` : ''}
    ${wo.carpass ? `<div class="gp-kv"><div><div class="lbl">Werkbeschrijving</div><div>${wo.carpass.description_sent ? 'Doorgestuurd naar Car-Pass' : (wo.carpass_description_pending ? 'Nog niet doorgestuurd — opnieuw proberen verstuurt alleen de beschrijving' : 'Nog niet doorgestuurd')}</div></div></div>` : ''}
    <div class="gp-actions">
      <div class="gp-intake-field">
        <label class="lbl" for="wo-carpass-term">Werkenbeschrijving — standaardterm</label>
        <select id="wo-carpass-term" class="inp" data-action-change="wlStandaardTerm" data-args-change='[{"$value":1}]'>
          <option value="">— Kies een standaardterm om toe te voegen —</option>
          ${termList.map(t => `<option value="${esc(t)}">${esc(t)}</option>`).join('')}
        </select>
      </div>
    </div>
    <div>
      <label class="lbl" for="wo-carpass-desc">Werkenbeschrijving (Car-Pass)</label>
      <textarea id="wo-carpass-desc" class="inp u18" rows="2" placeholder="Beschrijf de uitgevoerde werken…">${esc(beschrijving)}</textarea>
    </div>
    <div id="wo-wetgeving-msg" aria-live="polite"></div>
    <div class="gp-actions">
      <button class="btn-p gp-touch" data-action-click="carpassSave" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>Car-Pass doorsturen</button>
      ${['failed', 'error', 'issue', 'rejected'].includes(status) || wo.carpass_description_pending
        ? `<button class="btn-g gp-touch" data-action-click="carpassRetry" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>Car-Pass opnieuw proberen</button>` : ''}
      ${klaar ? `<button class="btn-g gp-touch" data-action-click="woAutoKlaar" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>Bericht: auto klaar</button>` : ''}
      <button class="btn-g gp-touch" data-action-click="woBetaallinkKopieer" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>Betaallink kopiëren</button>
    </div>
  </div>`;
}

export function wlStandaardTerm(term) {
  if (!term) return;
  const ta = document.getElementById('wo-carpass-desc');
  if (!ta) return;
  ta.value = ta.value.trim() ? `${ta.value.trim()}; ${term}` : term;
  ta.focus();
}

function woMsg(html, cls) {
  const el = document.getElementById('wo-wetgeving-msg');
  if (el) el.innerHTML = `<div class="${cls || 'gp-ok'}" role="status">${esc(html)}</div>`;
}

export async function carpassSave(id, btn) {
  const key = `carpass-${id}`;
  if (!guardStart(key)) return;
  const desc = document.getElementById('wo-carpass-desc')?.value.trim() || '';
  const kmOutRaw = document.getElementById('wo-km-out')?.value;
  if (!desc) {
    woMsg('Vul eerst de werkenbeschrijving in (kies eventueel een standaardterm).', 'gp-warn');
    guardEnd(key); return;
  }
  if (btn) btn.disabled = true;
  try {
    const body = {
      work_description: desc,
      ...(kmOutRaw ? { mileage: parseInt(kmOutRaw, 10) } : {}),
    };
    let r = await apiFetchRaw(`${API}/carpass/queue/${id}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    if (r.status === 404) {
      // Oudere server zonder queue-endpoint: legacy submit/description.
      const wo0 = allWO.find(w => w.id == id);
      const guid = pick(wo0 || {}, ['carpass_guid', 'guid']) || wo0?.carpass?.request_guid;
      const legacyBody = guid
        ? { jobDescriptions: [desc], werkorderBeschrijving: desc }
        : { ...(kmOutRaw ? { mileage: parseInt(kmOutRaw, 10) } : {}) };
      const endpoint = guid ? `carpass/description/${encodeURIComponent(guid)}` : `carpass/submit/${id}`;
      r = await apiFetchRaw(`${API}/${endpoint}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(legacyBody),
      });
    }
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const wo = allWO.find(w => w.id == id);
      const status = pick(j.data || {}, ['carpass_status', 'status']) || 'queued';
      if (wo) {
        wo.carpass_status = status;
        wo.work_description = desc;
        if (kmOutRaw) wo.km_out = parseInt(kmOutRaw, 10);
      }
      woMsg(j.data?.duplicate
        ? `Car-Pass stond al klaar — status: ${status}.`
        : `Car-Pass klaargezet — status: ${status}. De worker verstuurt de observatie.`);
      setTimeout(() => openWO(id), 600);
    } else {
      woMsg(vinServerError(r.status, j) || beErrorMessage(r.status, j, 'Car-Pass doorsturen mislukt.'), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    woMsg(networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  } finally { guardEnd(key); }
}

export async function carpassRetry(id, btn) {
  const key = `carpass-retry-${id}`;
  if (!guardStart(key)) return;
  const desc = document.getElementById('wo-carpass-desc')?.value.trim() || '';
  const kmOutRaw = document.getElementById('wo-km-out')?.value;
  if (btn) btn.disabled = true;
  try {
    const body = {
      ...(desc ? { work_description: desc } : {}),
      ...(kmOutRaw ? { mileage: parseInt(kmOutRaw, 10) } : {}),
    };
    let r = await apiFetchRaw(`${API}/carpass/retry/${id}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    if (r.status === 404) {
      r = await apiFetchRaw(`${API}/carpass/submit/${id}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(kmOutRaw ? { mileage: parseInt(kmOutRaw, 10) } : {}),
      });
    }
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const status = pick(j.data || {}, ['carpass_status', 'status']) || 'queued';
      woMsg(`Car-Pass opnieuw klaargezet — status: ${status}.`);
      setTimeout(() => openWO(id), 600);
    } else {
      woMsg(vinServerError(r.status, j) || beErrorMessage(r.status, j, 'Car-Pass opnieuw proberen mislukt.'), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    woMsg(networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  } finally { guardEnd(key); }
}

export async function woAutoKlaar(id, btn) {
  const key = `auto-klaar-${id}`;
  if (!guardStart(key)) return;
  if (!confirm(t('msg.carReadyConfirm'))) { guardEnd(key); return; }
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/workorders/${id}/notify-ready`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({}),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j) && j.data?.queued === false) {
      // Server kon niet versturen (geen e-mail/kanaal): geen vals succes.
      woMsg(j.data?.message || 'Bericht kon niet verstuurd worden.', 'gp-warn');
    } else if (isApiSuccess(r, j)) {
      woMsg(j.data?.message || 'Bericht "auto klaar" verstuurd naar de klant.');
    } else {
      woMsg(beErrorMessage(r.status, j, 'Bericht versturen mislukt.'), 'gp-err');
    }
  } catch (e) {
    woMsg(networkErrorMessage(e), 'gp-err');
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

export async function woBetaallinkKopieer(id, btn) {
  const key = `betaallink-${id}`;
  if (!guardStart(key)) return;
  if (btn) btn.disabled = true;
  try {
    const wo = allWO.find(w => w.id == id);
    let link = pick(wo || {}, ['payment_link', 'payment_url', 'portal_url', 'portal_link']);
    if (!link) {
      const r = await apiFetchRaw(`${API}/workorders/${id}/payment-link`,
        {});
      const j = await readJson(r);
      if (isApiSuccess(r, j)) {
        link = pick(j.data || {}, ['payment_link', 'payment_url', 'url', 'portal_url', 'link']);
        if (link && j.data?.requires_login) {
          woMsg('Betaallink is een portaal-link: de klant logt in en ziet factuur '
            + (j.data.invoice_number || '') + '.', 'gp-warn');
        }
      } else {
        woMsg(beErrorMessage(r.status, j, 'Betaallink ophalen mislukt.'), 'gp-err');
        return;
      }
    }
    if (!link) {
      woMsg('Er is nog geen betaallink voor deze werkbon (maak eerst de factuur aan).', 'gp-warn');
      return;
    }
    await copyText(link, 'Betaallink');
  } catch (e) {
    woMsg(networkErrorMessage(e), 'gp-err');
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

// ── Digitale inspectie + klantgoedkeuring extra werk ──
// Bestaande foto's: tolerant contract. Zodra de backend foto's op de
// werkorder/inspectie meestuurt (inspection_photos/photos: namen,
// id's of {url|id|name}) worden ze geauthenticeerd opgehaald als blob
// (geen token in een <img src>). Zonder data/endpoint: niets tonen.
function inspectionPhotoRefs(wo) {
  const raw = wo?.inspection_photos ?? wo?.photo_urls ?? wo?.inspection?.photo_urls ?? wo?.inspection?.photos ?? wo?.photos ?? [];
  const list = Array.isArray(raw) ? raw : [];
  return list.map(x => {
    if (typeof x === 'string') return x;
    return x?.url || x?.path || x?.name || x?.filename || x?.id || '';
  }).filter(Boolean).slice(0, 12);
}
async function loadInspectionPhotos(wo) {
  const refs = inspectionPhotoRefs(wo);
  const el = document.getElementById('insp-existing-photos');
  if (!el || !refs.length) return;
  el.innerHTML = `<div class="lbl">${esc(t('inspection.existingPhotos'))}</div>`;
  for (const [i, ref] of refs.entries()) {
    // Externe foto-URL's weigeren: een URL uit de API-response mag
    // geen request (met of zonder auth) naar een vreemde origin
    // triggeren. Alleen eigen API-paden / kale bestandsnamen.
    if (/^(https?:)?\/\//i.test(String(ref))) {
      const d = document.createElement('div');
      d.className = 'gp-plate-hint';
      d.textContent = t('inspection.photoLoadFailed');
      el.appendChild(d);
      continue;
    }
    const url = ref.startsWith('/api/')
      ? ref
      : `${API}/workorders/${Number(wo.id)||0}/inspection/photos/${encodeURIComponent(ref)}`;
    try {
      const r = await apiFetchRaw(url, {});
      if (!r.ok) throw new Error('photo');
      const blob = await r.blob();
      if (!blob.type.startsWith('image/')) throw new Error('photo');
      const img = document.createElement('img');
      img.className = 'gp-insp-photo';
      img.alt = t('inspection.photoAlt', { n: i + 1 });
      img.src = URL.createObjectURL(blob);
      img.addEventListener('load', () => setTimeout(() => URL.revokeObjectURL(img.src), 60_000));
      el.appendChild(img);
    } catch (_) {
      const d = document.createElement('div');
      d.className = 'gp-plate-hint';
      d.textContent = t('inspection.photoLoadFailed');
      el.appendChild(d);
    }
  }
}
const INSPECTIE_ITEMS = ['Remmen', 'Banden', 'Verlichting', 'Vloeistoffen',
  'Ophanging', 'Uitlaat', 'Accu', 'Ruitenwissers'];

function woInspectieHTML(wo) {
  const approval = pick(wo, ['approval_status', 'goedkeuring_status']);
  return `
  <details class="gp-section" aria-label="${esc(t('inspection.title'))}">
    <summary>${esc(t('inspection.title'))}
      ${approval ? `<span class="badge u68">${esc(approval)}</span>` : ''}
      ${wo.status === 'WAITING_APPROVAL' ? '<span class="badge u492">Wacht goedkeuring</span>' : ''}
    </summary>
    <div class="gp-checklist">
      ${INSPECTIE_ITEMS.map((item, i) => `
      <div class="gp-check-row">
        <label for="insp-${i}">${esc(item)}</label>
        <select id="insp-${i}" class="inp" data-insp-item="${esc(item)}">
          <option value="ok">OK</option>
          <option value="aandacht">Aandacht</option>
          <option value="actie">Actie nodig</option>
        </select>
      </div>`).join('')}
    </div>
    <div>
      <label class="lbl" for="insp-note">${esc(t('inspection.noteLabel'))}</label>
      <textarea id="insp-note" class="inp u18" rows="2" placeholder="Bv. remblokken achter versleten, vervanging aangeraden…"></textarea>
    </div>
    <div>
      <label class="lbl" for="insp-photos">${esc(t('inspection.photos'))}</label>
      <input id="insp-photos" class="inp" type="file" accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif" multiple>
    </div>
    <div id="insp-existing-photos" class="gp-insp-photos" aria-live="polite"></div>
    <div id="insp-msg" aria-live="polite"></div>
    <div class="gp-actions">
      <button class="btn-p gp-touch" data-action-click="inspectieGoedkeuring" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>${esc(t('inspection.askApproval'))}</button>
    </div>
  </details>`;
}

export async function inspectieGoedkeuring(id, btn) {
  const key = `inspectie-${id}`;
  if (!guardStart(key)) return;
  const items = INSPECTIE_ITEMS.map((item, i) => ({
    item, result: document.getElementById(`insp-${i}`)?.value || 'ok',
  }));
  const note = document.getElementById('insp-note')?.value.trim() || '';
  const aandacht = items.filter(x => x.result !== 'ok');
  const msg = document.getElementById('insp-msg');
  const showMsg = (html, cls) => {
    if (msg) msg.innerHTML = `<div class="${cls || 'gp-ok'}" role="status">${esc(html)}</div>`;
  };
  if (!aandacht.length && !note) {
    showMsg('Markeer minstens één punt als aandacht/actie of vul extra werk in.', 'gp-warn');
    guardEnd(key); return;
  }
  if (!confirm(t('inspection.confirm'))) {
    guardEnd(key); return;
  }
  if (btn) btn.disabled = true;
  const summary = 'Inspectie: ' + items.map(x => `${x.item}=${x.result}`).join(', ')
    + (note ? ` — Extra werk: ${note}` : '');
  try {
    // 1) Voorkeur: echt inspectie-endpoint (met foto-upload).
    const photos = document.getElementById('insp-photos')?.files;
    // Client-limieten spiegelen de server: max 10 foto's, max
    // 10 MB per foto, alleen jpg/jpeg/png/webp/gif.
    if (photos && photos.length > 10) {
      showMsg(t('inspection.tooManyPhotos'), 'gp-warn');
      return;
    }
    const PHOTO_TYPES = {
      jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png',
      webp: 'image/webp', gif: 'image/gif',
    };
    for (const f of photos ? [...photos] : []) {
      const ext = f.name.split('.').pop().toLowerCase();
      if (!PHOTO_TYPES[ext] || (f.type && f.type !== PHOTO_TYPES[ext])
          || f.size <= 0 || f.size > 10 * 1024 * 1024) {
        showMsg(t('inspection.photoInvalid'), 'gp-warn');
        return;
      }
    }
    const form = new FormData();
    form.append('items', JSON.stringify(items));
    form.append('notes', note);
    if (photos) [...photos].forEach(f => form.append('photos[]', f));
    const r = await apiFetchRaw(`${API}/workorders/${id}/inspection`, {
      method: 'POST',
      
      body: form,
    });
    if (r.ok) {
      const j = await readJson(r);
      if (isApiSuccess(r, j)) {
        const wo = allWO.find(w => w.id == id);
        if (wo && j.data?.workorder_status) wo.status = j.data.workorder_status;
        if (wo && Array.isArray(j.data?.photo_urls)) wo.inspection_photos = j.data.photo_urls;
        showMsg(j.data?.message || 'Inspectie opgeslagen en goedkeuring gevraagd aan de klant.',
          j.data?.status_changed === false && j.data?.workorder_status !== 'WAITING_APPROVAL'
            ? 'gp-warn' : 'gp-ok');
        setTimeout(() => openWO(id), 600);
        return;
      }
    }
    if (r.status !== 404) {
      const j = await readJson(r);
      showMsg(beErrorMessage(r.status, j, 'Inspectie opslaan mislukt.'), 'gp-err');
      return;
    }
    // 2) Fallback op bestaande mechanismen: werkregel (prijs 0) +
    //    status WAITING_APPROVAL. Foto's kunnen dan niet mee.
    const lr = await apiFetchRaw(`${API}/workorder-lines`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        workorder_id: id, type: 'extern', description: summary,
        quantity: 1, unit_price: 0, vat_percentage: 21,
      }),
    });
    const lj = await readJson(lr);
    if (!isApiSuccess(lr, lj)) {
      showMsg(beErrorMessage(lr.status, lj, 'Inspectie opslaan mislukt.'), 'gp-err');
      return;
    }
    const ok = await updateWOStatus(id, 'WAITING_APPROVAL');
    showMsg(ok
      ? 'Inspectie als werkregel opgeslagen en werkbon op "Wacht goedkeuring" gezet.'
        + (photos?.length ? ' Foto-upload is nog niet beschikbaar op de server.' : '')
      : 'Inspectie opgeslagen, maar status wijzigen naar "Wacht goedkeuring" mislukte.',
      ok ? 'gp-ok' : 'gp-warn');
    setTimeout(() => openWO(id), 800);
  } catch (e) {
    showMsg(networkErrorMessage(e), 'gp-err');
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

// ── Voorraadartikel kiezen bij een onderdeel-regel ──────────────────
// Zonder stock_item_id slaat orders/from-workorder de regel over
// (geen artikel = geen leverancier), dus de picker is de enige
// route naar een echte bestelling. Bron: GET /stock (DATA.voorraad,
// vers opgehaald zodra het type op onderdeel gezet wordt).
let _wlStockId = null;

function stockItems() {
  return (DATA.voorraad || []).filter(x => x && x.id != null && Number(x.is_active ?? 1) !== 0);
}
function stockLabel(x) {
  return `${x.part_code || '#' + x.id} — ${x.part_name || ''}`;
}
function stockCodeOf(id) {
  const x = stockItems().find(v => v.id == id);
  return x ? stockLabel(x) : '#' + id;
}
function currentWoVin() {
  const wo = allWO.find(w => w.id == _currentWoId);
  return wo ? { wo, vin: vinOfWo(wo), plate: plateOfWo(wo) } : { wo: null, vin: '', plate: '—' };
}
/** Artikel past bij de VIN als er geen koppeling is of de VIN matcht. */
function stockMatchesVin(x, vin) {
  const compat = compatibleVinsOf(x);
  return !compat.length || !vin || compat.includes(vin);
}
function fillWlStockList() {
  const dl = document.getElementById('wl-stock-list');
  if (!dl) return;
  const { vin, plate } = currentWoVin();
  const ctx = document.getElementById('wl-stock-vin');
  if (ctx) {
    ctx.innerHTML = vin
      ? `${esc(t('vin.context', { plate, vin }))} ${vinHTML(vin)}`
      : esc(t('vin.contextMissing', { plate }));
  }
  dl.innerHTML = stockItems().filter(x => stockMatchesVin(x, vin)).map(x => {
    const compat = compatibleVinsOf(x);
    const tag = (x.used_for_vin || (compat.length && vin && compat.includes(vin)))
      ? ` · ${t('vin.compatible', { vin })}` : '';
    return `<option value="${esc(stockLabel(x))}" label="${esc(fmtEur(x.sell_price))} · ${esc(t('wo.stockInStock', { count: parseInt(x.quantity_in_stock ?? x.quantity ?? 0, 10) || 0 }))}${esc(tag)}"></option>`;
  }).join('');
}
async function loadWlStock() {
  fillWlStockList();
  try {
    // Sync met backend VIN-context: /stock?vin= markeert eerder op dit
    // voertuig gebruikte onderdelen (used_for_vin, werkorder-historiek).
    const { vin } = currentWoVin();
    const r = vin && vin.length === 17
      ? await apiFetchMeta('stock', `?vin=${encodeURIComponent(vin)}&per_page=100&page=1`)
      : await fetchAll('stock');
    const items = r?.data?.items || r?.data?.data || (Array.isArray(r?.data) ? r.data : null);
    if (Array.isArray(items) && items.length) {
      DATA.voorraad = items;
      fillWlStockList();
    }
  } catch (_) { /* bestaande DATA.voorraad blijft bruikbaar */ }
}
function resetWlStock() {
  _wlStockId = null;
  const input = document.getElementById('wl-stock');
  if (input) input.value = '';
  const wrap = document.getElementById('wl-stock-wrap');
  if (wrap) wrap.classList.add('hidden');
  const hint = document.getElementById('wl-stock-hint');
  if (hint) hint.textContent = t('wo.stockHint');
}
export function wlStockInput(input) {
  const val = (input.value || '').trim().toLowerCase();
  const item = stockItems().find(x => stockLabel(x).toLowerCase() === val)
    || stockItems().find(x => String(x.part_code || '').toLowerCase() === val);
  const hint = document.getElementById('wl-stock-hint');
  if (!item) {
    _wlStockId = null;
    if (hint) hint.textContent = t('wo.stockHint');
    return;
  }
  _wlStockId = parseInt(item.id, 10);
  document.getElementById('wl-desc').value = item.part_name || stockLabel(item);
  const sell = parseFloat(item.sell_price);
  if (!Number.isNaN(sell)) document.getElementById('wl-price').value = sell.toFixed(2);
  const vatSel = document.getElementById('wl-vat');
  const vat = parseFloat(item.vat_percentage);
  if (vatSel && !Number.isNaN(vat)) {
    const v = String(Math.round(vat * 100) / 100);
    if (![...vatSel.options].some(o => o.value === v)) {
      const opt = document.createElement('option');
      opt.value = v; opt.textContent = v + '%';
      vatSel.appendChild(opt);
    }
    vatSel.value = v;
  }
  if (hint) {
    const { vin } = currentWoVin();
    const compat = compatibleVinsOf(item);
    const vinTag = item.used_for_vin
      ? ` · ${t('vin.compatible', { vin })}`
      : compat.length
        ? (vin && compat.includes(vin) ? ` · ${t('vin.compatible', { vin })}` : ` · ${t('vin.compatibility')}: ${compat.join(', ')}`)
        : ` · ${t('vin.universal')}`;
    hint.textContent = (item.supplier_id
      ? `${stockLabel(item)} · ${fmtEur(item.sell_price)} · ${t('wo.stockInStock', { count: parseInt(item.quantity_in_stock ?? item.quantity ?? 0, 10) || 0 })}`
      : t('wo.stockNoSupplier')) + vinTag;
  }
}

// Registerboek-ontvangst voorinvullen vanuit werkorder + voertuig,
// zodat kenteken/chassis niet opnieuw overgetypt moeten worden.
export function registerFromWO(woId) {
  const wo = allWO.find(w => w.id == woId);
  if (!wo) return;
  const vehicle = (DATA.voertuigen || []).find(v => v.id == wo.vehicle_id) || {};
  const plate = vehicle.license_plate || wo.license_plate || '';
  // WO-modal (z-9999) dekt het register-modal (z-200) af: eerst sluiten.
  window.closeModal('mo-wo');
  window.nieuweOntvangst({
    plate,
    chassis: vinOfWo(wo) || vinOf(vehicle),
    desc: [wo.workorder_number, wo.description].filter(Boolean).join(' — '),
  });
}

export { LABOR_VAT };


// ── GP-080: werkorderkop + werkregel corrigeren ────────────────────
// Contract (bestaand): PUT workorders/{id} {customer_id, vehicle_id,
// customer_name, vehicle_info, assigned_to, monteur_name, km_in,
// km_out, description, priority}; klantwissel alleen OPEN zonder
// facturen (server 422). PUT/DELETE workorder-lines/{id}; server
// weigert INVOICED/CANCELLED en boekt voorraad terug bij delete.
function woEditHeadHTML(wo) {
  if (woLocked(wo)) {
    return `<div class="gp-warn" role="note">${esc(t('wo.editLocked'))}</div>`;
  }
  const klantOpts = allKlanten.slice(0, 500).map(k =>
    `<option value="${Number(k.id)||0}"${k.id == wo.customer_id ? ' selected' : ''}>${esc(k.name)}</option>`).join('');
  const vtOpts = (DATA.voertuigen || []).filter(v => v.customer_id == wo.customer_id)
    .map(v => `<option value="${Number(v.id)||0}"${v.id == wo.vehicle_id ? ' selected' : ''}>${esc(v.license_plate || '')} – ${esc(v.make || '')} ${esc(v.model || '')}</option>`).join('');
  const monteurOpts = (DATA.personeel || []).map(p =>
    `<option value="${Number(p.id)||0}"${p.id == wo.assigned_to ? ' selected' : ''}>${esc(p.name || p.first_name || '#' + p.id)}</option>`).join('');
  return `
  <div class="gp-actions">
    <button class="btn-g gp-touch" id="wo-edit-head-btn" data-action-click="toggleWoEditHead" aria-expanded="false" aria-controls="wo-edit-head-form">✏️ ${esc(t('wo.editHead'))}</button>
    ${wo.vehicle_id ? `<button class="btn-g gp-touch" data-action-click="vtOpenDetail" data-args-click='[${Number(wo.vehicle_id)||0}]'>🚗 ${esc(t('vehicles.edit'))}</button>` : ''}
  </div>
  <div id="wo-edit-head-form" class="gp-edit-form hidden">
    <div class="gp-edit-grid">
      <div><label class="lbl" for="weh-klant">${esc(t('common.customer'))} *</label>
        <select id="weh-klant" class="inp" data-action-change="woEditKlantChange">${klantOpts}</select></div>
      <div><label class="lbl" for="weh-voertuig">${esc(t('common.vehicle'))} *</label>
        <select id="weh-voertuig" class="inp">${vtOpts}</select></div>
      <div><label class="lbl" for="weh-monteur">Monteur</label>
        <select id="weh-monteur" class="inp"><option value="">—</option>${monteurOpts}</select></div>
      <div><label class="lbl" for="weh-prioriteit">Prioriteit</label>
        <select id="weh-prioriteit" class="inp">${['LOW','MEDIUM','HIGH','URGENT'].map(pr =>
          `<option value="${esc(pr)}"${wo.priority === pr ? ' selected' : ''}>${esc(pr)}</option>`).join('')}</select></div>
      <div><label class="lbl" for="weh-km-in">Km in</label>
        <input id="weh-km-in" class="inp" type="number" min="0" value="${esc(wo.km_in ?? '')}"></div>
      <div><label class="lbl" for="weh-km-out">Km uit</label>
        <input id="weh-km-out" class="inp" type="number" min="0" value="${esc(wo.km_out ?? '')}"></div>
      <div class="gp-edit-wide"><label class="lbl" for="weh-desc">${esc(t('common.description'))} *</label>
        <textarea id="weh-desc" class="inp u18" rows="2">${esc(wo.description || '')}</textarea></div>
    </div>
    <div id="weh-msg" aria-live="polite"></div>
    <div class="gp-actions">
      <button class="btn-p gp-touch" id="weh-save-btn" data-action-click="saveWoEditHead" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>${esc(t('common.save'))}</button>
      <button class="btn-g gp-touch" data-action-click="toggleWoEditHead">${esc(t('common.cancel'))}</button>
    </div>
  </div>`;
}

export function toggleWoEditHead() {
  const f = document.getElementById('wo-edit-head-form');
  const btn = document.getElementById('wo-edit-head-btn');
  if (!f) return;
  const show = f.classList.contains('hidden');
  f.classList.toggle('hidden', !show);
  if (btn) btn.setAttribute('aria-expanded', String(show));
  if (show) document.getElementById('weh-klant')?.focus();
}

export function woEditKlantChange() {
  const klantId = document.getElementById('weh-klant')?.value;
  const sel = document.getElementById('weh-voertuig');
  if (!sel) return;
  sel.innerHTML = (DATA.voertuigen || []).filter(v => v.customer_id == klantId)
    .map(v => `<option value="${Number(v.id)||0}">${esc(v.license_plate || '')} – ${esc(v.make || '')} ${esc(v.model || '')}</option>`).join('');
}

export async function saveWoEditHead(woId, btn) {
  const wo = allWO.find(w => w.id == woId);
  if (!wo || woLocked(wo)) { woMsgBox('weh-msg', t('wo.editLocked'), 'gp-warn'); return; }
  const klantId = parseInt(document.getElementById('weh-klant')?.value, 10);
  const voertuigId = parseInt(document.getElementById('weh-voertuig')?.value, 10);
  const desc = document.getElementById('weh-desc')?.value.trim() || '';
  if (!klantId || !voertuigId || !desc) {
    woMsgBox('weh-msg', t('wo.editFailed'), 'gp-warn'); return;
  }
  const kmInRaw = document.getElementById('weh-km-in')?.value;
  const kmOutRaw = document.getElementById('weh-km-out')?.value;
  if ((kmInRaw && parseInt(kmInRaw, 10) < 0) || (kmOutRaw && parseInt(kmOutRaw, 10) < 0)
      || (kmInRaw && kmOutRaw && parseInt(kmOutRaw, 10) < parseInt(kmInRaw, 10))) {
    woMsgBox('weh-msg', 'Km uit mag niet lager zijn dan km in.', 'gp-warn'); return;
  }
  if ((klantId != wo.customer_id || voertuigId != wo.vehicle_id)
      && !confirm(t('wo.editCustomerChangeConfirm', { number: wo.workorder_number || ('#' + woId) }))) return;
  const klant = allKlanten.find(k => k.id == klantId);
  const voertuig = (DATA.voertuigen || []).find(v => v.id == voertuigId);
  const monteurId = document.getElementById('weh-monteur')?.value;
  const monteur = (DATA.personeel || []).find(p => p.id == monteurId);
  const body = {
    customer_id: klantId, vehicle_id: voertuigId,
    customer_name: klant?.name || wo.customer_name || null,
    vehicle_info: voertuig
      ? [voertuig.make, voertuig.model, voertuig.license_plate].filter(Boolean).join(' ')
      : wo.vehicle_info || null,
    assigned_to: monteurId ? parseInt(monteurId, 10) : null,
    monteur_name: monteur ? (monteur.name || monteur.first_name || null) : null,
    priority: document.getElementById('weh-prioriteit')?.value || wo.priority,
    km_in: kmInRaw ? parseInt(kmInRaw, 10) : null,
    km_out: kmOutRaw ? parseInt(kmOutRaw, 10) : null,
    description: desc,
  };
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/workorders/${woId}`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      Object.assign(wo, body);
      renderWerkorders();
      await openWO(woId);
      woMsgBox('wo-line-msg', t('wo.editSaved'));
    } else {
      woMsgBox('weh-msg', apiErrorMessage(j, t('wo.editFailed')), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    woMsgBox('weh-msg', networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  }
}

function woEditLineFormHTML(wo) {
  if (woLocked(wo)) return '';
  return `
  <div id="wo-edit-line-form" class="gp-edit-form hidden">
    <div class="gp-section-title">${esc(t('wo.lineEdit'))}</div>
    <input type="hidden" id="wel-id">
    <div class="gp-edit-grid">
      <div><label class="lbl" for="wel-type">Type</label>
        <select id="wel-type" class="inp"><option value="arbeid">Arbeid</option><option value="onderdeel">Onderdeel</option><option value="extern">Extern</option></select></div>
      <div class="gp-edit-wide"><label class="lbl" for="wel-desc">Omschrijving *</label>
        <input id="wel-desc" class="inp"></div>
      <div><label class="lbl" for="wel-qty">Aantal</label>
        <input id="wel-qty" class="inp" type="number" step="0.5" min="0"></div>
      <div><label class="lbl" for="wel-price">Prijs (€)</label>
        <input id="wel-price" class="inp" type="number" step="0.01" min="0"></div>
      <div><label class="lbl" for="wel-vat">BTW%</label>
        <select id="wel-vat" class="inp"><option value="21">21%</option><option value="12">12%</option><option value="6">6%</option><option value="0">0%</option></select></div>
    </div>
    <div id="wel-msg" aria-live="polite"></div>
    <div class="gp-actions">
      <button class="btn-p gp-touch" id="wel-save-btn" data-action-click="saveWoLineEdit" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>${esc(t('common.save'))}</button>
      <button class="btn-g gp-touch" data-action-click="cancelWoLineEdit">${esc(t('common.cancel'))}</button>
    </div>
  </div>`;
}

export function editWoLine(lineId) {
  const l = _currentLines.find(x => x.id == lineId);
  const f = document.getElementById('wo-edit-line-form');
  if (!l || !f) return;
  document.getElementById('wel-id').value = l.id;
  document.getElementById('wel-type').value = l.type || 'arbeid';
  document.getElementById('wel-desc').value = l.description || '';
  document.getElementById('wel-qty').value = l.quantity ?? 1;
  document.getElementById('wel-price').value = l.unit_price ?? 0;
  const vatSel = document.getElementById('wel-vat');
  const vat = String(parseFloat(l.vat_percentage ?? 21));
  if (![...vatSel.options].some(o => o.value === vat)) {
    const opt = document.createElement('option');
    opt.value = vat; opt.textContent = vat + '%'; vatSel.appendChild(opt);
  }
  vatSel.value = vat;
  f.classList.remove('hidden');
  document.getElementById('wel-desc')?.focus();
  f.scrollIntoView({ block: 'nearest' });
}

export function cancelWoLineEdit() {
  document.getElementById('wo-edit-line-form')?.classList.add('hidden');
}

export async function saveWoLineEdit(woId, btn) {
  const lineId = parseInt(document.getElementById('wel-id')?.value, 10);
  const desc = document.getElementById('wel-desc')?.value.trim() || '';
  const qty = parseFloat(document.getElementById('wel-qty')?.value);
  const price = parseFloat(document.getElementById('wel-price')?.value);
  const vat = parseFloat(document.getElementById('wel-vat')?.value);
  if (!lineId || !desc || !(qty > 0) || !(price >= 0) || Number.isNaN(vat)) {
    woMsgBox('wel-msg', t('wo.lineFailed'), 'gp-warn'); return;
  }
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/workorder-lines/${lineId}`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        type: document.getElementById('wel-type')?.value,
        description: desc, quantity: qty, unit_price: price, vat_percentage: vat,
      }),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      await openWO(woId);
      woMsgBox('wo-line-msg', t('wo.lineSaved'));
    } else {
      woMsgBox('wel-msg', apiErrorMessage(j, t('wo.lineFailed')), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    woMsgBox('wel-msg', networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  }
}

export async function deleteWoLine(lineId, woId, btn) {
  const l = _currentLines.find(x => x.id == lineId) || {};
  if (!confirm(t('wo.lineDeleteConfirm', {
    description: l.description || ('#' + lineId),
    amount: fmtEur(l.total),
    stock: l.from_stock ? t('wo.lineDeleteStock') : '',
  }))) return;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/workorder-lines/${lineId}`, { method: 'DELETE' });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      await openWO(woId);
      woMsgBox('wo-line-msg', t('wo.lineDeleted'));
    } else {
      woMsgBox('wo-line-msg', apiErrorMessage(j, t('wo.lineFailed')), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    woMsgBox('wo-line-msg', networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  }
}

// ── GP-082: dossier-afsluiting / afleverchecklist ──────────────────
// Checklist is afgeleid van bestaande data (factuur in allFacturen,
// Car-Pass-status, km_out, register_status op de WO-response).
// Ontbreekt register_status (oude response): eerlijk "onbekend"
// i.p.v. vals groen.
// Afleveren = PUT workorders/{id} {status:'DELIVERED', km_out?}.
// Benodigd backend-contract: DELIVERED in status-enum +
// status_definitions (COMPLETED/INVOICED -> DELIVERED). Tot dan geeft
// de server een nette 422 en blijft de status ongewijzigd.
function woDeliveryChecks(wo) {
  const inv = invoiceForWo(wo.id);
  const cp = carpassStatusOf(wo);
  const register = wo.register_status ?? wo.register_done;
  return [
    { key: 'ready', label: t('wo.checkReady'),
      state: WO_DELIVERABLE_STATUSES.includes(wo.status)
        || ['DELIVERED', 'AFGELEVERD'].includes(wo.status) ? 'done' : 'open' },
    { key: 'invoice', label: t('wo.checkInvoice'),
      state: inv || ['INVOICED', 'GEFACTUREERD', 'BETAALD'].includes(wo.status) ? 'done' : 'open' },
    { key: 'paid', label: t('wo.checkPaid'),
      state: inv?.payment_status === 'betaald' || wo.status === 'BETAALD' ? 'done' : 'open' },
    { key: 'carpass', label: t('wo.checkCarpass'),
      state: ['queued', 'sent', 'submitted', 'done', 'completed', 'ok', 'success'].includes(cp)
        ? 'done' : (cp ? 'open' : 'unknown') },
    { key: 'register', label: t('wo.checkRegister'),
      state: register === undefined || register === null ? 'unknown'
        : (register ? 'done' : 'open') },
    { key: 'kmout', label: t('wo.checkKmOut'),
      state: wo.km_out ? 'done' : 'open' },
  ];
}

function woDeliveryHTML(wo) {
  const checks = woDeliveryChecks(wo);
  const delivered = ['DELIVERED', 'AFGELEVERD'].includes(wo.status);
  const canDeliver = WO_DELIVERABLE_STATUSES.includes(wo.status);
  const badge = st => st === 'done'
    ? `<span class="badge u471">✓ ${esc(t('wo.checkDone'))}</span>`
    : st === 'unknown'
      ? `<span class="badge u492">? ${esc(t('wo.checkUnknown'))}</span>`
      : `<span class="badge u179">! ${esc(t('wo.checkOpen'))}</span>`;
  return `
  <div class="gp-section" id="wo-delivery" aria-label="${esc(t('wo.deliveryTitle'))}">
    <div class="gp-section-title">${esc(t('wo.deliveryTitle'))}</div>
    <div class="gp-plate-hint">${esc(t('wo.deliveryIntro'))}</div>
    <div>${checks.map(c => `<div class="gp-check-item" data-check="${esc(c.key)}" data-state="${esc(c.state)}"><span>${esc(c.label)}</span>${badge(c.state)}</div>`).join('')}</div>
    <div id="wo-delivery-msg" aria-live="polite"></div>
    ${delivered
      ? `<div class="gp-ok" role="status">✓ ${esc(t('wo.deliveredDone'))}</div>`
      : canDeliver
        ? `<div class="gp-actions"><button class="btn-p gp-touch" id="wo-deliver-btn" data-action-click="deliverWO" data-args-click='[${Number(wo.id)||0},{"$this":1}]'>${esc(t('wo.deliverBtn'))}</button></div>`
        : `<div class="gp-warn" role="note">${esc(t('wo.deliverOnlyReady', { status: woStatusLabel(wo.status) }))}</div>`}
  </div>`;
}

export async function deliverWO(woId, btn) {
  const wo = allWO.find(w => w.id == woId);
  if (!wo || !WO_DELIVERABLE_STATUSES.includes(wo.status)) {
    woMsgBox('wo-delivery-msg',
      t('wo.deliverOnlyReady', { status: woStatusLabel(wo?.status) }), 'gp-warn');
    return;
  }
  const open = woDeliveryChecks(wo).filter(c => c.state !== 'done')
    .map(c => c.label);
  if (!confirm(t('wo.deliverConfirm', {
    number: wo.workorder_number || ('#' + woId),
    open: open.length ? open.join(', ') : t('wo.deliverNoneOpen'),
  }))) return;
  const kmOutRaw = document.getElementById('wo-km-out')?.value
    || document.getElementById('weh-km-out')?.value || '';
  const body = { status: 'DELIVERED' };
  if (kmOutRaw && parseInt(kmOutRaw, 10) >= 0) body.km_out = parseInt(kmOutRaw, 10);
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/workorders/${woId}`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      wo.status = 'DELIVERED';
      if (body.km_out) wo.km_out = body.km_out;
      renderWerkorders();
      await openWO(woId);
    } else {
      woMsgBox('wo-delivery-msg', t('wo.deliverFailed', {
        error: apiErrorMessage(j, t('msg.unknownError')),
      }), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    woMsgBox('wo-delivery-msg', networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  }
}

// Register globals
window.renderWerkorders = renderWerkorders;
window.filterWO = filterWO;
window.toggleWOView = toggleWOView;
window.filterWOStatus = filterWOStatus;
window.openWO = openWO;
window.openNewWO = openNewWO;
window.openNewWOForKlant = openNewWOForKlant;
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
  const wrap = document.getElementById('wl-stock-wrap');
  if (select.value === 'onderdeel') {
    if (wrap) wrap.classList.remove('hidden');
    price.value = '';
    desc.placeholder = 'Bijv. Olie verversen 5W30';
    loadWlStock();
  } else {
    resetWlStock();
    if (select.value === 'arbeid') {
      price.value = getLaborRate();
      desc.placeholder = 'Arbeidsuren';
    } else {
      price.value = '';
      desc.placeholder = 'Bijv. Olie verversen 5W30';
    }
  }
};
window.wlStockInput = wlStockInput;
window.registerFromWO = registerFromWO;
window.nwoVehicleChange = nwoVehicleChange;
window.bestelOnderdelenFromWO = bestelOnderdelenFromWO;
window.carpassSave = carpassSave;
window.carpassRetry = carpassRetry;
window.wlStandaardTerm = wlStandaardTerm;
window.woAutoKlaar = woAutoKlaar;
window.woBetaallinkKopieer = woBetaallinkKopieer;
window.inspectieGoedkeuring = inspectieGoedkeuring;
window.toggleWoEditHead = toggleWoEditHead;
window.woEditKlantChange = woEditKlantChange;
window.saveWoEditHead = saveWoEditHead;
window.editWoLine = editWoLine;
window.cancelWoLineEdit = cancelWoLineEdit;
window.saveWoLineEdit = saveWoLineEdit;
window.deleteWoLine = deleteWoLine;
window.deliverWO = deliverWO;
