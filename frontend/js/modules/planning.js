/**
 * GaragePro — Planning Module
 * Google Calendar-style weekview, appointment CRUD.
 *
 * @module modules/planning
 */

import { API, token, allWO, DATA } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, todayISO, truncatedNote, truncatedOption } from '../utils.js';
import { doLogout } from '../auth.js';
import { t, currentLang } from '../i18n.js';

let planWeekDelta = 0;
let planEmpFilter = '', planBrugFilter = '', planGroupByEmp = false;

export function planFilterEmp(v) { planEmpFilter = v || ''; renderPlanning(); }
export function planFilterBrug(v) { planBrugFilter = v || ''; renderPlanning(); }
export function planGroupEmp(checked) { planGroupByEmp = !!checked; renderPlanning(); }

// Brug-veld is tolerant: backend kan brug_nr / bridge_number / lift_id
// leveren; zonder veld is er geen brug-info (filter toont dan niets).
export function planBrugOf(p) {
  const v = p?.brug_nr ?? p?.bridge_number ?? p?.brug ?? p?.lift_id ?? p?.lift_number;
  return (v === undefined || v === null || v === '') ? '' : String(v);
}
function planEmpName(p) {
  if (p.employee_name) return p.employee_name;
  const e = (DATA.personeel || []).find(x => x.id == p.employee_id);
  return e ? [e.first_name, e.name || e.full_name].filter(Boolean).join(' ').trim() : '';
}
function syncPlanFilterOptions(plan) {
  const empSel = document.getElementById('plan-filter-emp');
  if (empSel) {
    const names = [...new Set([
      ...(DATA.personeel || []).map(e => [e.first_name, e.name || e.full_name].filter(Boolean).join(' ').trim()),
      ...plan.map(planEmpName),
    ].filter(Boolean))].sort();
    const cur = planEmpFilter;
    empSel.innerHTML = '<option value="">Alle monteurs</option>' +
      names.map(n => `<option value="${esc(n)}" ${n === cur ? 'selected' : ''}>${esc(n)}</option>`).join('');
  }
  const brugSel = document.getElementById('plan-filter-brug');
  if (brugSel) {
    const bruggen = [...new Set(plan.map(planBrugOf).filter(Boolean))]
      .sort((a, b) => (parseInt(a, 10) || 0) - (parseInt(b, 10) || 0));
    brugSel.innerHTML = '<option value="">Alle bruggen</option>' +
      bruggen.map(b => `<option value="${esc(b)}" ${b === planBrugFilter ? 'selected' : ''}>Brug ${esc(b)}</option>`).join('') +
      (bruggen.length ? `<option value="__none" ${planBrugFilter === '__none' ? 'selected' : ''}>Zonder brug</option>` : '');
    brugSel.disabled = bruggen.length === 0;
    brugSel.title = bruggen.length ? '' : 'Geen brug-gegevens in de planning';
  }
}

export function planWeekOffset(delta) {
  if (delta === 0) planWeekDelta = 0;
  else planWeekDelta += delta;
  renderPlanning();
}

function parsePlanDate(p) {
  const s = p.start_date || p.date || p.planned_date || p.created_at || '';
  return (s.length === 10) ? new Date(s + 'T00:00:00') : new Date(s);
}

export function renderPlanning() {
  const plan = DATA.planning || [];
  const today = new Date();
  const dayOfWeek = today.getDay() === 0 ? 7 : today.getDay();
  const monday = new Date(today);
  monday.setDate(today.getDate() - dayOfWeek + 1 + planWeekDelta * 7);
  monday.setHours(0,0,0,0);

  const days = Array.from({length:5}, (_,i) => {
    const d = new Date(monday);
    d.setDate(monday.getDate() + i);
    return d;
  });
  const friday = days[4];

  const startOfYear = new Date(monday.getFullYear(), 0, 1);
  const weekNr = Math.ceil(((monday - startOfYear) / 86400000 + startOfYear.getDay() + 1) / 7);

  // Dag-/maandnamen in de gekozen taal (NL-default blijft gelijk:
  // Intl nl geeft zo/ma/di… en jan/feb/mrt…).
  const _loc = currentLang() === 'nl' ? 'nl-BE' : currentLang() === 'fr' ? 'fr-BE' : 'en-GB';
  const _dayFmt = new Intl.DateTimeFormat(_loc, { weekday: 'short' });
  const _monFmt = new Intl.DateTimeFormat(_loc, { month: 'short' });
  const nlDayCaps = [0,1,2,3,4,5,6].map(i => {
    const d = new Date(2024, 0, 7 + i); // 7 jan 2024 = zondag
    const v = _dayFmt.format(d).replace('.', '');
    return v.charAt(0).toUpperCase() + v.slice(1);
  });
  const nlMonths = [0,1,2,3,4,5,6,7,8,9,10,11].map(i =>
    _monFmt.format(new Date(2024, i, 1)).replace('.', ''));

  syncPlanFilterOptions(plan);
  const weekItems = plan.filter(p => {
    const d = parsePlanDate(p);
    if (!(d >= monday && d <= new Date(friday.getTime() + 86400000))) return false;
    if (planEmpFilter && planEmpName(p) !== planEmpFilter) return false;
    if (planBrugFilter === '__none' && planBrugOf(p)) return false;
    if (planBrugFilter && planBrugFilter !== '__none' && planBrugOf(p) !== planBrugFilter) return false;
    return true;
  });

  document.getElementById('planning-subtitle').textContent =
    t('plan.subtitle', { week: weekNr, from: days[0].getDate(), to: friday.getDate(), month: nlMonths[friday.getMonth()], year: friday.getFullYear(), count: weekItems.length });

  // Utility classes per kleurpalet (chip in kalender, kaart + badge in
  // lijst); bl blijft voor de hover-rand via __hoverStyle.
  const palettes = [
    {bl:'#16a34a', chip:'u468', card:'u498', badge:'u470'},
    {bl:'#7c3aed', chip:'u472', card:'u500', badge:'u474'},
    {bl:'#ca8a04', chip:'u487', card:'u501', badge:'u488'},
    {bl:'#db2777', chip:'u481', card:'u502', badge:'u483'},
    {bl:'#2563eb', chip:'u462', card:'u499', badge:'u465'},
    {bl:'#f97316', chip:'u493', card:'u503', badge:'u495'},
  ];

  const hours = [8,9,10,11,12,13,14,15,16,17];
  let html = `<div class="u258">`;

  // Header
  html += `<div class="u164"></div>`;
  days.forEach(d => {
    const isToday = d.toDateString() === today.toDateString();
    html += `<div class="${isToday ? 'u531' : 'u530'}">
      <div class="${isToday ? 'u524' : 'u525'}">${nlDayCaps[d.getDay()]}</div>
      <div class="${isToday ? 'u512' : 'u271'}">${d.getDate()} ${nlMonths[d.getMonth()]}</div>
    </div>`;
  });

  // Hour rows
  hours.forEach(h => {
    const isLunch = h === 12;
    html += `<div class="u399">${h}:00</div>`;
    days.forEach(d => {
      const isToday = d.toDateString() === today.toDateString();
      const cellCls = isToday ? 'u533' : (isLunch ? 'u532' : 'u534');
      const cellItems = weekItems.filter(p => {
        const pd = parsePlanDate(p);
        const pdH = p.start_time ? parseInt(p.start_time.split(':')[0]) : (pd.getHours() || 9);
        return pd.getDate() === d.getDate() && pd.getMonth() === d.getMonth() && pdH === h;
      });
      const cellDateStr = d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
      let cellContent = '';
      cellItems.forEach(p => {
        const pal = palettes[(weekItems.indexOf(p)) % palettes.length];
        const label = (p.title || p.type || t('plan.appointment')).substring(0,22);
        const sub   = (p.employee_name || p.customer_name || p.description || '').substring(0,20);
        const brug = planBrugOf(p);
        cellContent += `<div draggable="true" data-plan-id="${Number(p.id)}" data-action-click="__seq" data-args-click='[[["__stop"],["openPlanDetail",${p.id}]]]' class="${pal.chip}" title="${esc(p.title||'')} \u2014 ${esc(p.start_time||'')} (${esc(t('plan.dragTitle'))})">
          ${esc(label)}${brug ? ' · ' + esc(t('plan.lift')) + ' ' + esc(brug) : ''}${sub ? '<br><span class="u338">'+esc(sub)+'</span>' : ''}
        </div>`;
      });
      html += `<div class="${cellCls}" data-plan-date="${cellDateStr}" data-plan-hour="${h}" data-action-click="openNewAfspraak" data-args-click='["${cellDateStr}"]'>${cellContent}</div>`;
    });
  });
  html += `</div>`;
  document.getElementById('planning-cal').innerHTML = html;

  // List below calendar
  const listEl = document.getElementById('planning-list');
  if (weekItems.length === 0) {
    listEl.innerHTML = `<div class="u187">${esc(t('plan.noneWeek'))}</div>`;
  } else {
    const sorted = [...weekItems].sort((a,b) => {
      const da = parsePlanDate(a), db = parsePlanDate(b);
      if (da - db !== 0) return da - db;
      return (a.start_time||'').localeCompare(b.start_time||'');
    });
    const renderCard = (p, i) => {
      const pal = palettes[i % palettes.length];
      const d = parsePlanDate(p);
      const timeStr = p.start_time ? p.start_time.substring(0,5) + (p.end_time ? '\u2013'+p.end_time.substring(0,5) : '') : '';
      return `<div data-action-click="openPlanDetail" data-args-click='[${p.id}]' class="u448 ${pal.card}" data-action-mouseover="__hoverStyle" data-args-mouseover='[null,"${pal.bl}"]' data-action-mouseout="__hoverStyle" data-args-mouseout='[null,"#333"]'>
         <div class="u36">${nlDayCaps[d.getDay()]} ${d.getDate()} ${nlMonths[d.getMonth()]}${timeStr ? ' \xb7 '+timeStr : ''}</div>
         <div class="u348">${esc(p.title||p.type||t('plan.appointment'))}</div>
         ${p.employee_name ? `<div class="u293">\ud83d\udc64 ${esc(p.employee_name)}</div>` : ''}
         ${p.status ? `<span class="badge ${pal.badge}">${esc(p.status)}</span>` : ''}
         ${planBrugOf(p) ? `<span class="badge u34">${esc(t('plan.lift'))} ${esc(planBrugOf(p))}</span>` : ''}
        </div>`;
    };
    if (planGroupByEmp) {
      const groups = new Map();
      sorted.slice(0, 60).forEach(p => {
        const name = planEmpName(p) || t('plan.unassigned');
        if (!groups.has(name)) groups.set(name, []);
        groups.get(name).push(p);
      });
      listEl.innerHTML = [...groups.entries()].map(([name, items]) =>
        `<div class="gp-plan-group">${esc(name)} (${items.length})</div>` +
        items.map((p, i) => renderCard(p, i)).join('')
      ).join('') + truncatedNote(60, sorted.length);
    } else {
      listEl.innerHTML = sorted.slice(0, 30).map(renderCard).join('') + truncatedNote(30, sorted.length);
    }
  }
  // Online aanvragen meeladen (gethrottled, 403 = sectie verborgen).
  loadOnlineBookings();
}

// ── Drag & drop verplaatsen (HTML5, geen lib, CSP-safe) ──
// Gedelegeerde listeners: chips hebben draggable + data-plan-id,
// cellen data-plan-date/-hour. Klikken blijft werken (detail openen);
// slepen verplaatst datum/starttijd via PUT /planning/{id}.
let _dragPlanId = null;
let _movingPlan = false;
document.addEventListener('dragstart', (e) => {
  const chip = e.target.closest?.('[data-plan-id]');
  if (!chip) return;
  _dragPlanId = chip.dataset.planId;
  e.dataTransfer?.setData('text/plain', String(_dragPlanId));
  if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
});
document.addEventListener('dragover', (e) => {
  const cell = e.target.closest?.('[data-plan-date]');
  if (!cell || !_dragPlanId) return;
  e.preventDefault();
  cell.classList.add('gp-drag-over');
});
document.addEventListener('dragleave', (e) => {
  e.target.closest?.('[data-plan-date]')?.classList.remove('gp-drag-over');
});
document.addEventListener('drop', async (e) => {
  const cell = e.target.closest?.('[data-plan-date]');
  document.querySelectorAll('.gp-drag-over').forEach(el => el.classList.remove('gp-drag-over'));
  if (!cell || !_dragPlanId || _movingPlan) return;
  e.preventDefault();
  const id = _dragPlanId;
  _dragPlanId = null;
  const item = (DATA.planning || []).find(x => x.id == id);
  if (!item) return;
  const date = cell.dataset.planDate;
  const hour = parseInt(cell.dataset.planHour, 10);
  const start = String(hour).padStart(2, '0') + ':00';
  // Duur behouden als start/eind bekend zijn.
  let end;
  if (item.start_time && item.end_time) {
    const dur = (new Date('2000-01-01T' + item.end_time) - new Date('2000-01-01T' + item.start_time)) / 60000;
    if (dur > 0) {
      const endMin = hour * 60 + dur;
      end = String(Math.floor(endMin / 60)).padStart(2, '0') + ':' + String(endMin % 60).padStart(2, '0');
    }
  }
  const payload = { date, start_time: start, ...(end ? { end_time: end } : {}) };
  _movingPlan = true;
  try {
    const r = await apiFetchRaw(`${API}/planning/${id}`, {
      method: 'PUT',
      headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = (DATA.planning || []).findIndex(x => x.id == id);
      if (idx >= 0) DATA.planning[idx] = { ...DATA.planning[idx], ...payload, ...(j.data || {}) };
      renderPlanning();
    } else {
      alert('Verplaatsen mislukt: ' + apiErrorMessage(j, 'HTTP ' + r.status));
      renderPlanning();
    }
  } catch (err) {
    alert(networkErrorMessage(err));
    renderPlanning();
  } finally { _movingPlan = false; }
});
document.addEventListener('dragend', () => {
  _dragPlanId = null;
  document.querySelectorAll('.gp-drag-over').forEach(el => el.classList.remove('gp-drag-over'));
});

export async function openNewAfspraak(preDate, prefill) {
  const empSel = document.getElementById('nplan-emp');
  empSel.innerHTML = '<option value="">Laden\u2026</option>';
  document.getElementById('nplan-title').value = prefill?.title || '';
  document.getElementById('nplan-datum').value = preDate || todayISO();
  document.getElementById('nplan-start').value = '08:00';
  document.getElementById('nplan-eind').value  = '09:00';
  document.getElementById('nplan-color').value = '#3b82f6';
  document.getElementById('nplan-desc').value  = prefill?.description || '';
  document.getElementById('nplan-err').style.display = 'none';
  document.getElementById('nplan-save-btn').disabled = false;
  document.getElementById('nplan-save-btn').textContent = 'Afspraak aanmaken';
  window.openModal('mo-new-plan');

  let personeel = DATA.personeel || [];
  if (personeel.length === 0) {
    try {
      const r = await apiFetchRaw(`${API}/employees?per_page=100`, {
        headers: {'Authorization': `Bearer ${token}`}
      });
      if (r.status === 401) {
        document.getElementById('mo-new-plan').classList.add('hidden');
        doLogout();
        return;
      }
      if (r.ok) {
        const j = await readJson(r);
        personeel = (j.data && Array.isArray(j.data.items)) ? j.data.items : [];
        DATA.personeel = personeel;
      }
    } catch(e) { /* use empty */ }
  }

  const woSel = document.getElementById('nplan-wo');
  woSel.innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allWO.slice(0,100).map(w => `<option value="${w.id}">#${w.id} ${esc((w.description||'').substring(0,30))}</option>`).join('') + truncatedOption(100, allWO.length);

  empSel.innerHTML = '<option value="">\u2014 Selecteer medewerker \u2014</option>' +
    personeel.map(e => `<option value="${e.id}">${esc(e.first_name||'')} ${esc(e.name||e.full_name||'')}</option>`).join('');
  if (personeel.length === 0) empSel.innerHTML = '<option value="">Geen medewerkers gevonden</option>';
}

export async function saveNewAfspraak() {
  const errEl = document.getElementById('nplan-err');
  const btn   = document.getElementById('nplan-save-btn');
  errEl.style.display = 'none';

  const title = document.getElementById('nplan-title').value.trim();
  const datum = document.getElementById('nplan-datum').value;
  const start = document.getElementById('nplan-start').value;
  const eind  = document.getElementById('nplan-eind').value;
  if (!title) { errEl.textContent = 'Titel is verplicht'; errEl.style.display = 'block'; return; }
  if (!datum) { errEl.textContent = 'Datum is verplicht'; errEl.style.display = 'block'; return; }
  if (!document.getElementById('nplan-emp').value) { errEl.textContent = 'Medewerker is verplicht'; errEl.style.display = 'block'; return; }
  if (start && eind && eind <= start) { errEl.textContent = 'Eindtijd moet na starttijd liggen'; errEl.style.display = 'block'; return; }

  const empId = document.getElementById('nplan-emp').value;
  const woId  = document.getElementById('nplan-wo').value;

  const payload = {
    title,
    date: datum,
    start_time: start || undefined,
    end_time:   eind  || undefined,
    color:      document.getElementById('nplan-color').value || '#3b82f6',
    description: document.getElementById('nplan-desc').value.trim() || undefined,
  };
  if (empId) payload.employee_id = parseInt(empId);
  if (woId)  payload.workorder_id = parseInt(woId);
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/planning`, {
      method: 'POST',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || {};
      const emp = (DATA.personeel||[]).find(e => e.id == empId);
      if (!DATA.planning) DATA.planning = [];
      DATA.planning.unshift({
        id: saved.id || Date.now(),
        ...payload,
        employee_name: emp ? ((emp.first_name||'')+' '+(emp.name||emp.full_name||'')).trim() : '',
        ...saved,
      });
      renderPlanning();
      window.closeModal('mo-new-plan');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Afspraak aanmaken';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Afspraak aanmaken';
  }
}

export async function openPlanDetail(id) {
  const p = (DATA.planning||[]).find(x => x.id == id);
  if (!p) return;
  const nlMonths = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec'];
  const d = parsePlanDate(p);
  const dateStr = `${d.getDate()} ${nlMonths[d.getMonth()]} ${d.getFullYear()}`;
  const timeStr = p.start_time ? p.start_time.substring(0,5) + (p.end_time ? ' \u2013 '+p.end_time.substring(0,5) : '') : '';

  document.getElementById('mo-wo-content').innerHTML = `
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' class="u10">\u2715</button>
    <div class="u330">${esc(p.title||'Afspraak')}</div>
    <div class="u313">\ud83d\udcc5 ${dateStr}${timeStr ? ' \xb7 \ud83d\udd50 '+timeStr : ''}</div>
    <div class="u54">
      <div><div class="lbl">Medewerker</div><div class="u3">${esc(planEmpName(p)||'\u2014')}</div></div>
      <div><div class="lbl">Status</div><div class="u3">${esc(p.status||'\u2014')}</div></div>
      ${planBrugOf(p) ? `<div><div class="lbl">Brug</div><div class="u3">Brug ${esc(planBrugOf(p))}</div></div>` : ''}
      ${p.description ? `<div class="u1"><div class="lbl">Omschrijving</div><div class="u123">${esc(p.description)}</div></div>` : ''}
    </div>
    <div id="plan-edit-form" class="u264">
      <div class="sec u47">Bewerken</div>
      <div class="u16">
        <div><label class="lbl">Titel</label><input class="inp" id="pe-title" value="${esc(p.title||'')}"></div>
        <div><label class="lbl">Datum</label><input class="inp" type="date" id="pe-datum" value="${esc(p.start_date||p.date||'')}"></div>
        <div><label class="lbl">Start</label><input class="inp" type="time" id="pe-start" value="${esc(String(p.start_time||'').slice(0,5))}"></div>
        <div><label class="lbl">Eind</label><input class="inp" type="time" id="pe-eind" value="${esc(String(p.end_time||'').slice(0,5))}"></div>
        <div><label class="lbl" for="pe-emp">Monteur</label><select class="inp" id="pe-emp">
          <option value="">— Niet toegewezen —</option>
          ${(DATA.personeel||[]).map(e => `<option value="${e.id}" ${e.id == p.employee_id ? 'selected' : ''}>${esc([e.first_name, e.name || e.full_name].filter(Boolean).join(' '))}</option>`).join('')}
        </select></div>
        ${planBrugOf(p) ? `<div><label class="lbl" for="pe-brug">Brug</label><input class="inp" id="pe-brug" type="number" min="1" max="20" value="${esc(planBrugOf(p))}"></div>` : ''}
        <div class="u1"><label class="lbl">Omschrijving</label><textarea class="inp" id="pe-desc" rows="2">${esc(p.description||'')}</textarea></div>
      </div>
      <div id="pe-err" class="u97"></div>
      <div class="u231">
        <button class="btn-g" data-action-click="__hide" data-args-click='["plan-edit-form"]'>${esc(t('common.cancel'))}</button>
        <button class="btn-p" id="pe-save-btn" data-action-click="savePlanEdit" data-args-click='[${p.id}]'>Opslaan</button>
      </div>
    </div>
    <div class="u23">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      <button class="btn-g u183" data-action-click="deletePlanItem" data-args-click='[${p.id}]'>Verwijderen</button>
      <button class="btn-p" data-action-click="__showEl" data-args-click='["plan-edit-form"]'>Bewerken</button>
    </div>`;
  window.openModal('mo-wo');
}

export async function savePlanEdit(id) {
  const errEl = document.getElementById('pe-err');
  const btn = document.getElementById('pe-save-btn');
  errEl.style.display = 'none';
  const title = document.getElementById('pe-title').value.trim();
  if (!title) { errEl.textContent = 'Titel is verplicht'; errEl.style.display = 'block'; document.getElementById('pe-title').focus(); return; }
  const peDatum = document.getElementById('pe-datum').value;
  const peStart = document.getElementById('pe-start').value;
  const peEind  = document.getElementById('pe-eind').value;
  if (!peDatum) { errEl.textContent = 'Datum is verplicht'; errEl.style.display = 'block'; document.getElementById('pe-datum').focus(); return; }
  if (peStart && peEind && peEind <= peStart) { errEl.textContent = 'Eindtijd moet na starttijd liggen'; errEl.style.display = 'block'; document.getElementById('pe-eind').focus(); return; }
  const payload = {
    title,
    date: document.getElementById('pe-datum').value || undefined,
    start_time: document.getElementById('pe-start').value || undefined,
    end_time:   document.getElementById('pe-eind').value  || undefined,
    description: document.getElementById('pe-desc').value.trim() || undefined,
  };
  const peEmp = document.getElementById('pe-emp')?.value;
  if (peEmp) payload.employee_id = parseInt(peEmp, 10);
  const peBrug = document.getElementById('pe-brug')?.value;
  const cur = (DATA.planning || []).find(x => x.id == id);
  if (peBrug && cur) {
    // Alleen terugsturen onder de veldnaam die de backend zelf leverde.
    const brugField = ['brug_nr', 'bridge_number', 'brug', 'lift_id', 'lift_number']
      .find(f => cur[f] !== undefined && cur[f] !== null && cur[f] !== '');
    if (brugField) payload[brugField] = parseInt(peBrug, 10);
  }
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/planning/${id}`, {
      method: 'PUT',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = (DATA.planning||[]).findIndex(x => x.id == id);
      if (idx >= 0) DATA.planning[idx] = { ...DATA.planning[idx], ...payload, ...(j.data||{}) };
      renderPlanning();
      window.closeModal('mo-wo');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Opslaan';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Opslaan';
  }
}

let _deletingPlan = false;
export async function deletePlanItem(id) {
  if (_deletingPlan) return;
  if (!confirm('Afspraak verwijderen? Dit kan niet ongedaan worden gemaakt.')) return;
  _deletingPlan = true;
  try {
    const r = await apiFetchRaw(`${API}/planning/${id}`, {
      method: 'DELETE',
      headers: {'Authorization': `Bearer ${token}`},
    });
    if (r.ok) {
      DATA.planning = (DATA.planning||[]).filter(x => x.id != id);
      renderPlanning();
      window.closeModal('mo-wo');
    } else { const j = await readJson(r); alert('Fout bij verwijderen: ' + apiErrorMessage(j, 'HTTP ' + r.status)); }
  } catch(e) { alert(networkErrorMessage(e)); }
  finally { _deletingPlan = false; }
}


// ── Online boekingen (staff-beheer) ──────────────────────────────
// Backend: GET bookings -> {items:[{booking_id,date,start,end,name,
// email,phone,license_plate,service,notes,status}]} (permissie
// booking.index, receptie/admin), PUT bookings/{id} {status:
// confirmed|rejected|cancelled}. Alle velden komen van het publieke
// formulier (anoniem!) — dus alles escapen, nooit ruw in HTML.
const BOOKING_SERVICE_LABEL_KEYS = {
  onderhoud: 'booking.serviceMaintenance', herstelling: 'booking.serviceRepair',
  keuring: 'booking.serviceInspection', banden: 'booking.serviceTyres',
  andere: 'booking.serviceOther',
};
const BOOKING_STATUS_LABEL_KEYS = {
  pending: 'plan.pending', confirmed: 'plan.confirmed',
  rejected: 'plan.declined', cancelled: 'plan.cancelled',
};
let _bookingsAt = 0;
let _bookingsBusy = false;
let _bookingsForbidden = false;
const _bookingActionBusy = new Set();

export async function loadOnlineBookings(force = false) {
  const el = document.getElementById('online-bookings');
  if (!el || _bookingsBusy || _bookingsForbidden) return;
  if (!force && Date.now() - _bookingsAt < 30_000) return;
  _bookingsBusy = true;
  try {
    const r = await apiFetchRaw(`${API}/bookings`, {
      headers: { Authorization: `Bearer ${token}` },
    });
    if (r.status === 403) {
      // Rol zonder booking-permissie (bv. monteur): sectie stil
      // verbergen en deze sessie niet opnieuw proberen.
      _bookingsForbidden = true;
      el.classList.add('hidden');
      el.innerHTML = '';
      return;
    }
    const j = await readJson(r);
    _bookingsAt = Date.now();
    if (!isApiSuccess(r, j)) {
      el.classList.remove('hidden');
      el.innerHTML = `<div class="gp-section">
        <div class="gp-section-title">${esc(t('plan.onlineBookings'))}</div>
        <div class="gp-err" role="alert">${esc(t('plan.loadFailed'))} — ${esc(apiErrorMessage(j, 'HTTP ' + r.status))}</div>
        <div class="gp-actions"><button class="btn-g gp-touch" data-action-click="loadOnlineBookings" data-args-click='[true]'>${esc(t('common.retry'))}</button></div>
      </div>`;
      return;
    }
    const items = Array.isArray(j.data?.items) ? j.data.items : [];
    const today = todayISO();
    const pending = items.filter(b => b.status === 'pending');
    const confirmed = items.filter(b => b.status === 'confirmed' && String(b.date || '') >= today);
    const shown = [...pending, ...confirmed].slice(0, 20);
    el.classList.remove('hidden');
    el.innerHTML = `<div class="gp-section">
      <div class="gp-section-title">${esc(t('plan.onlineBookings'))}
        ${pending.length ? `<span class="badge u68">${esc(t('plan.pendingCount', { count: pending.length }))}</span>` : ''}</div>
      ${shown.length ? shown.map(b => {
        const id = Number(b.booking_id) || 0;
        const isPending = b.status === 'pending';
        return `<div class="gp-section">
          <div class="gp-kv">
            <div><div class="lbl">${esc(t('common.when'))}</div><div>${fmtDate(b.date)} · ${esc(String(b.start || '').slice(0, 5))}${b.end ? '–' + esc(String(b.end).slice(0, 5)) : ''}</div></div>
            <div><div class="lbl">${esc(t('common.status'))}</div><div>${esc(BOOKING_STATUS_LABEL_KEYS[b.status] ? t(BOOKING_STATUS_LABEL_KEYS[b.status]) : (b.status || '—'))}</div></div>
            <div><div class="lbl">${esc(t('common.name'))}</div><div>${esc(b.name || '—')}</div></div>
            <div><div class="lbl">${esc(t('plan.contact'))}</div><div>${esc(b.email || '—')}<br>${esc(b.phone || '—')}</div></div>
            <div><div class="lbl">${esc(t('plan.plate'))}</div><div>${esc(b.license_plate || '—')}</div></div>
            <div><div class="lbl">${esc(t('plan.forWhat'))}</div><div>${esc(BOOKING_SERVICE_LABEL_KEYS[b.service] ? t(BOOKING_SERVICE_LABEL_KEYS[b.service]) : (b.service || '—'))}</div></div>
          </div>
          ${b.notes ? `<div class="gp-plate-hint">${esc(t('plan.extraInfo'))} ${esc(b.notes)}</div>` : ''}
          <div class="gp-actions">
            ${isPending ? `<button class="btn-p gp-touch" data-action-click="updateOnlineBooking" data-args-click='[${id},"confirmed",{"$this":1}]'>${esc(t('plan.confirm'))}</button>
            <button class="btn-g gp-touch" data-action-click="updateOnlineBooking" data-args-click='[${id},"rejected",{"$this":1}]'>${esc(t('plan.decline'))}</button>`
            : `<button class="btn-g gp-touch" data-action-click="updateOnlineBooking" data-args-click='[${id},"cancelled",{"$this":1}]'>${esc(t('common.cancel'))}</button>`}
          </div>
        </div>`;
      }).join('') : `<div class="gp-plate-hint">${esc(t('plan.noPendingBookings'))}</div>`}
      ${pending.length + confirmed.length > shown.length
        ? `<div class="gp-plate-hint">${esc(t('plan.firstShown', { shown: shown.length, total: pending.length + confirmed.length }))}</div>` : ''}
    </div>`;
  } catch (e) {
    el.classList.remove('hidden');
    el.innerHTML = `<div class="gp-section">
      <div class="gp-section-title">${esc(t('plan.onlineBookings'))}</div>
      <div class="gp-err" role="alert">${esc(networkErrorMessage(e))}</div>
      <div class="gp-actions"><button class="btn-g gp-touch" data-action-click="loadOnlineBookings" data-args-click='[true]'>${esc(t('common.retry'))}</button></div>
    </div>`;
  } finally { _bookingsBusy = false; }
}

export async function updateOnlineBooking(id, status, btn) {
  const key = `${id}:${status}`;
  if (_bookingActionBusy.has(key)) return;
  const labels = { confirmed: 'bevestigen', rejected: 'weigeren', cancelled: 'annuleren' };
  if (status !== 'confirmed'
      && !confirm(`Deze online boeking ${labels[status] || status}? De klant wordt hierover niet automatisch verwittigd.`)) return;
  _bookingActionBusy.add(key);
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/bookings/${Number(id) || 0}`, {
      method: 'PUT',
      headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ status }),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      await loadOnlineBookings(true);
    } else if (r.status === 403) {
      _bookingsForbidden = true;
      const el = document.getElementById('online-bookings');
      if (el) { el.classList.add('hidden'); el.innerHTML = ''; }
      alert('Je hebt geen toegang om online boekingen te beheren.');
    } else {
      alert('Boeking bijwerken mislukt: ' + apiErrorMessage(j, 'HTTP ' + r.status));
      // 409 BOOKING_FINAL / stale lijst: ververs zodat de echte
      // status zichtbaar wordt in plaats van de oude knoppen.
      if (r.status === 409 || r.status === 404) await loadOnlineBookings(true);
      else if (btn) btn.disabled = false;
    }
  } catch (e) {
    alert(networkErrorMessage(e));
    if (btn) btn.disabled = false;
  } finally { _bookingActionBusy.delete(key); }
}

// Register globals
window.renderPlanning = renderPlanning;
window.loadOnlineBookings = loadOnlineBookings;
window.updateOnlineBooking = updateOnlineBooking;
window.planWeekOffset = planWeekOffset;
window.openNewAfspraak = openNewAfspraak;
window.saveNewAfspraak = saveNewAfspraak;
window.openPlanDetail = openPlanDetail;
window.savePlanEdit = savePlanEdit;
window.deletePlanItem = deletePlanItem;
window.planFilterEmp = planFilterEmp;
window.planFilterBrug = planFilterBrug;
window.planGroupEmp = planGroupEmp;
