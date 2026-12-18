/**
 * GaragePro — Planning Module
 * Google Calendar-style weekview, appointment CRUD.
 *
 * @module modules/planning
 */

import { API, token, allWO, DATA } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw } from '../api.js';
import { esc, fmtDate } from '../utils.js';
import { doLogout } from '../auth.js';

let planWeekDelta = 0;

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

  const nlDayCaps = ['Zo','Ma','Di','Wo','Do','Vr','Za'];
  const nlMonths = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec'];

  const weekItems = plan.filter(p => {
    const d = parsePlanDate(p);
    return d >= monday && d <= new Date(friday.getTime() + 86400000);
  });

  document.getElementById('planning-subtitle').textContent =
    `Week ${weekNr} \xb7 ${days[0].getDate()}\u2013${friday.getDate()} ${nlMonths[friday.getMonth()]} ${friday.getFullYear()} \xb7 ${weekItems.length} afspraken`;

  const palettes = [
    {bg:'#dcfce7',bl:'#16a34a',fg:'#14532d'},
    {bg:'#ede9fe',bl:'#7c3aed',fg:'#4c1d95'},
    {bg:'#fef9c3',bl:'#ca8a04',fg:'#713f12'},
    {bg:'#fce7f3',bl:'#db2777',fg:'#9d174d'},
    {bg:'#dbeafe',bl:'#2563eb',fg:'#1e3a8a'},
    {bg:'#fff7ed',bl:'#f97316',fg:'#7c2d12'},
  ];

  const hours = [8,9,10,11,12,13,14,15,16,17];
  let html = `<div style="display:grid;grid-template-columns:58px repeat(5,1fr);min-width:600px">`;

  // Header
  html += `<div style="background:#1e1e1e;padding:10px;border-right:1px solid #2e2e2e;border-bottom:1px solid #333"></div>`;
  days.forEach(d => {
    const isToday = d.toDateString() === today.toDateString();
    html += `<div style="padding:10px;text-align:center;border-right:1px solid #2e2e2e;border-bottom:1px solid #333;background:${isToday?'#1e2d3d':'#1e1e1e'}">
      <div style="font-weight:700;font-size:12px;color:${isToday?'#60a5fa':'#c8b87a'}">${nlDayCaps[d.getDay()]}</div>
      <div style="font-size:10px;color:${isToday?'#3b82f6':'#555'}">${d.getDate()} ${nlMonths[d.getMonth()]}</div>
    </div>`;
  });

  // Hour rows
  hours.forEach(h => {
    const isLunch = h === 12;
    html += `<div style="padding:6px 8px;text-align:right;font-size:10px;color:#555;border-right:1px solid #2e2e2e;border-bottom:1px solid #2e2e2e;background:#1a1a1a;white-space:nowrap">${h}:00</div>`;
    days.forEach(d => {
      const isToday = d.toDateString() === today.toDateString();
      const cellBg = isToday ? '#1e2833' : (isLunch ? '#1c1c1c' : '#232323');
      const cellItems = weekItems.filter(p => {
        const pd = parsePlanDate(p);
        const pdH = p.start_time ? parseInt(p.start_time.split(':')[0]) : (pd.getHours() || 9);
        return pd.getDate() === d.getDate() && pd.getMonth() === d.getMonth() && pdH === h;
      });
      const cellDateStr = d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
      let cellContent = '';
      cellItems.forEach(p => {
        const pal = palettes[(weekItems.indexOf(p)) % palettes.length];
        const label = (p.title || p.type || 'Afspraak').substring(0,22);
        const sub   = (p.employee_name || p.customer_name || p.description || '').substring(0,20);
        cellContent += `<div data-action-click="__seq" data-args-click='[[["__stop"],["openPlanDetail",${p.id}]]]' style="background:${pal.bg};border-left:3px solid ${pal.bl};border-radius:4px;padding:3px 5px;font-size:10px;font-weight:600;color:${pal.fg};margin-bottom:2px;line-height:1.3;cursor:pointer" title="${esc(p.title||'')} \u2014 ${esc(p.start_time||'')}">
          ${esc(label)}${sub ? '<br><span style="font-weight:400;opacity:.8">'+esc(sub)+'</span>' : ''}
        </div>`;
      });
      html += `<div style="padding:4px;border-right:1px solid #2e2e2e;border-bottom:1px solid #2e2e2e;min-height:48px;background:${cellBg};cursor:pointer" data-action-click="openNewAfspraak" data-args-click='["${cellDateStr}"]'>${cellContent}</div>`;
    });
  });
  html += `</div>`;
  document.getElementById('planning-cal').innerHTML = html;

  // List below calendar
  const listEl = document.getElementById('planning-list');
  if (weekItems.length === 0) {
    listEl.innerHTML = '<div style="color:#555;font-size:12px;padding:8px">Geen afspraken deze week</div>';
  } else {
    const sorted = [...weekItems].sort((a,b) => {
      const da = parsePlanDate(a), db = parsePlanDate(b);
      if (da - db !== 0) return da - db;
      return (a.start_time||'').localeCompare(b.start_time||'');
    });
    listEl.innerHTML = sorted.slice(0,30).map((p,i) => {
      const pal = palettes[i % palettes.length];
      const d = parsePlanDate(p);
      const timeStr = p.start_time ? p.start_time.substring(0,5) + (p.end_time ? '\u2013'+p.end_time.substring(0,5) : '') : '';
      return `<div data-action-click="openPlanDetail" data-args-click='[${p.id}]' style="background:#232323;border:1px solid #333;border-left:3px solid ${pal.bl};border-radius:8px;padding:10px 12px;min-width:180px;flex:1;cursor:pointer" data-action-mouseover="__hoverStyle" data-args-mouseover='[null,"${pal.bl}"]' data-action-mouseout="__hoverStyle" data-args-mouseout='[null,"#333"]'>
         <div style="font-size:10px;color:#777;margin-bottom:3px">${nlDayCaps[d.getDay()]} ${d.getDate()} ${nlMonths[d.getMonth()]}${timeStr ? ' \xb7 '+timeStr : ''}</div>
         <div style="font-weight:700;font-size:12px;color:#e8e0cc">${esc(p.title||p.type||'Afspraak')}</div>
         ${p.employee_name ? `<div style="font-size:11px;color:#888;margin-top:2px">\ud83d\udc64 ${esc(p.employee_name)}</div>` : ''}
         ${p.status ? `<span class="badge" style="background:${pal.bg};color:${pal.fg};margin-top:5px;font-size:9px;display:inline-block">${esc(p.status)}</span>` : ''}
        </div>`;
    }).join('');
  }
}

export async function openNewAfspraak(preDate) {
  const empSel = document.getElementById('nplan-emp');
  empSel.innerHTML = '<option value="">Laden\u2026</option>';
  document.getElementById('nplan-title').value = '';
  document.getElementById('nplan-datum').value = preDate || new Date().toISOString().slice(0,10);
  document.getElementById('nplan-start').value = '08:00';
  document.getElementById('nplan-eind').value  = '09:00';
  document.getElementById('nplan-color').value = '#3b82f6';
  document.getElementById('nplan-desc').value  = '';
  document.getElementById('nplan-err').style.display = 'none';
  document.getElementById('nplan-save-btn').disabled = false;
  document.getElementById('nplan-save-btn').textContent = 'Afspraak aanmaken';
  document.getElementById('mo-new-plan').classList.remove('hidden');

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
        const j = await r.json();
        personeel = (j.data && Array.isArray(j.data.items)) ? j.data.items : [];
        DATA.personeel = personeel;
      }
    } catch(e) { /* use empty */ }
  }

  const woSel = document.getElementById('nplan-wo');
  woSel.innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allWO.slice(0,100).map(w => `<option value="${w.id}">#${w.id} ${esc((w.description||'').substring(0,30))}</option>`).join('');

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
    const j = await r.json();
    if (j.success || r.ok) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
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
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' style="position:absolute;top:14px;right:14px;background:none;border:none;color:#777;font-size:22px;cursor:pointer;line-height:1">\u2715</button>
    <div style="font-size:20px;font-weight:800;color:#e8e0cc;margin-bottom:4px">${esc(p.title||'Afspraak')}</div>
    <div style="font-size:13px;color:#777;margin-bottom:16px">\ud83d\udcc5 ${dateStr}${timeStr ? ' \xb7 \ud83d\udd50 '+timeStr : ''}</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px">
      <div><div class="lbl">Medewerker</div><div style="font-size:13px">${esc(p.employee_name||'\u2014')}</div></div>
      <div><div class="lbl">Status</div><div style="font-size:13px">${esc(p.status||'\u2014')}</div></div>
      ${p.description ? `<div style="grid-column:span 2"><div class="lbl">Omschrijving</div><div style="font-size:12px;color:#aaa">${esc(p.description)}</div></div>` : ''}
    </div>
    <div id="plan-edit-form" style="display:none;margin-bottom:16px;border:1px solid #333;border-radius:8px;padding:14px">
      <div class="sec" style="font-size:13px;margin-bottom:10px">Bewerken</div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div><label class="lbl">Titel</label><input class="inp" id="pe-title" value="${esc(p.title||'')}"></div>
        <div><label class="lbl">Datum</label><input class="inp" type="date" id="pe-datum" value="${p.start_date||p.date||''}"></div>
        <div><label class="lbl">Start</label><input class="inp" type="time" id="pe-start" value="${p.start_time||''}"></div>
        <div><label class="lbl">Eind</label><input class="inp" type="time" id="pe-eind" value="${p.end_time||''}"></div>
        <div style="grid-column:span 2"><label class="lbl">Omschrijving</label><textarea class="inp" id="pe-desc" rows="2">${esc(p.description||'')}</textarea></div>
      </div>
      <div id="pe-err" style="color:#f87171;font-size:12px;margin-top:6px;display:none"></div>
      <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px">
        <button class="btn-g" data-action-click="__hide" data-args-click='["plan-edit-form"]'>Annuleren</button>
        <button class="btn-p" id="pe-save-btn" data-action-click="savePlanEdit" data-args-click='[${p.id}]'>Opslaan</button>
      </div>
    </div>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      <button class="btn-g" style="border-color:#ef4444;color:#ef4444" data-action-click="deletePlanItem" data-args-click='[${p.id}]'>Verwijderen</button>
      <button class="btn-p" data-action-click="__showEl" data-args-click='["plan-edit-form"]'>Bewerken</button>
    </div>`;
  document.getElementById('mo-wo').classList.remove('hidden');
}

export async function savePlanEdit(id) {
  const errEl = document.getElementById('pe-err');
  const btn = document.getElementById('pe-save-btn');
  errEl.style.display = 'none';
  const title = document.getElementById('pe-title').value.trim();
  if (!title) { errEl.textContent = 'Titel is verplicht'; errEl.style.display = 'block'; return; }
  const payload = {
    title,
    date: document.getElementById('pe-datum').value || undefined,
    start_time: document.getElementById('pe-start').value || undefined,
    end_time:   document.getElementById('pe-eind').value  || undefined,
    description: document.getElementById('pe-desc').value.trim() || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/planning/${id}`, {
      method: 'PUT',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success || r.ok) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Opslaan';
  }
}

export async function deletePlanItem(id) {
  if (!confirm('Afspraak verwijderen?')) return;
  try {
    const r = await apiFetchRaw(`${API}/planning/${id}`, {
      method: 'DELETE',
      headers: {'Authorization': `Bearer ${token}`},
    });
    if (r.ok) {
      DATA.planning = (DATA.planning||[]).filter(x => x.id != id);
      renderPlanning();
      window.closeModal('mo-wo');
    } else { const j = await r.json().catch(() => ({})); alert('Fout bij verwijderen: ' + (j.error?.message || r.status)); }
  } catch(e) { alert('Verbindingsfout: ' + e.message); }
}

// Register globals
window.renderPlanning = renderPlanning;
window.planWeekOffset = planWeekOffset;
window.openNewAfspraak = openNewAfspraak;
window.saveNewAfspraak = saveNewAfspraak;
window.openPlanDetail = openPlanDetail;
window.savePlanEdit = savePlanEdit;
window.deletePlanItem = deletePlanItem;
