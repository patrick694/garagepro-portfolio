/**
 * GaragePro — Werkbrug Module
 * Tablet-friendly workshop bridge/lift view with timer, status grid, WO selector.
 *
 * @module modules/werkbrug
 */

import { API, allWO, DATA, getLaborRate } from '../state.js';
import { apiErrorMessage, apiFetchRaw, readJson, isApiSuccess } from '../api.js';
import { esc, WO_STATUSES, truncatedNote, fmtDuration, saveTimerState, loadTimerState, clearTimerState, timerKey } from '../utils.js';
import { t } from '../i18n.js';

const LABOR_VAT = 21;

function getNrBruggen() { return Math.max(1, parseInt(localStorage.getItem('gp_nr_bruggen')||'2',10)||2); }

// Voeg automatisch een arbeidsregel toe aan een werkorder na tijdregistratie
export async function addLaborLine(workorderId, durationH, employeeName) {
  if (!workorderId || !durationH || durationH <= 0) return false;
  const desc = `Arbeidsuren${employeeName ? ' \u2014 ' + employeeName : ''} (${parseFloat(durationH).toFixed(2).replace('.',',')} u)`;
  try {
    const r = await apiFetchRaw(`${API}/workorder-lines`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        workorder_id:   parseInt(workorderId),
        type:           'arbeid',
        description:    desc,
        quantity:       parseFloat(durationH.toFixed(4)),
        unit_price:     getLaborRate(),
        vat_percentage: LABOR_VAT,
      }),
    });
    if (!r.ok) {
      console.warn('addLaborLine failed: HTTP', r.status);
      return false;
    }
    return true;
  } catch(e) { console.warn('addLaborLine failed:', e); return false; }
}

const BRUG_STATUSES = [
  {code:'IN_PROGRESS',      label:'Aan het werk', labelKey:'lift.working',     clsOn:'u446', clsOff:'u445'},
  {code:'WAITING_PARTS',    label:'Wacht onderdelen', labelKey:'wo.select.WAITING_PARTS', clsOn:'u467', clsOff:'u466'},
  {code:'WAITING_APPROVAL', label:'Wacht goedkeuring', labelKey:'wo.select.WAITING_APPROVAL',clsOn:'u461', clsOff:'u460'},
  {code:'COMPLETED',        label:'Klaar', labelKey:'wo.status.COMPLETED',            clsOn:'u442', clsOff:'u441'},
];

let brugNr = 0;
let brugEmpId = null, brugEmpName = '';
let brugWO = null;
let brugRunning = false, brugPaused = false;
let brugStartTime = null, brugElapsed = 0;
let brugPauseStart = null, brugPauseSecs = 0;
let brugPauseLog = [], brugDayStart = null;
let brugInterval = null;

function fmtTime(totalSecs) { return fmtDuration(totalSecs); }

const BRUG_TIMER_KEY = 'gp_timer_brug';
const brugKey = () => timerKey(BRUG_TIMER_KEY);
function brugPersist() {
  if (!brugRunning || !brugWO) { clearTimerState(brugKey()); return; }
  saveTimerState(brugKey(), {
    nr: brugNr, empId: brugEmpId, empName: brugEmpName, woId: brugWO.id,
    paused: brugPaused, startTime: brugStartTime, elapsed: brugElapsed,
    pauseStart: brugPauseStart ? brugPauseStart.getTime() : null,
    pauseSecs: brugPauseSecs, pauseLog: brugPauseLog, dayStart: brugDayStart,
  });
}
window.addEventListener('beforeunload', (e) => {
  if (brugRunning) { brugPersist(); e.preventDefault(); e.returnValue = ''; }
});
window.addEventListener('gp:logout', () => {
  clearInterval(brugInterval);
  brugRunning = false; brugPaused = false; brugPauseLog = [];
  brugElapsed = 0; brugPauseSecs = 0; brugDayStart = null;
  brugWO = null; brugEmpId = null; brugEmpName = '';
  clearTimerState(brugKey());
});

export function brugInit() {
  if (brugRunning && brugWO) {
    // Al lopend in deze sessie: terug naar het werkscherm, niet resetten.
    document.getElementById('brug-s0').style.display = 'none';
    document.getElementById('brug-s1').style.display = 'none';
    document.getElementById('brug-s2').style.display = 'none';
    document.getElementById('brug-s3').style.display = 'block';
    brugRenderS3();
    brugTick();
    return;
  }
  // Lopende timer herstellen na herladen i.p.v. stil te resetten.
  if (!brugRunning) {
    const st = loadTimerState(brugKey());
    const wo = st?.woId ? allWO.find(w => w.id == st.woId) : null;
    if (st && wo && st.dayStart) {
      brugNr = st.nr || 1; brugEmpId = st.empId; brugEmpName = st.empName || '';
      brugWO = wo; brugRunning = true; brugPaused = !!st.paused;
      brugStartTime = st.startTime; brugElapsed = st.elapsed || 0;
      brugPauseStart = st.pauseStart ? new Date(st.pauseStart) : null;
      brugPauseSecs = st.pauseSecs || 0; brugPauseLog = st.pauseLog || [];
      brugDayStart = st.dayStart;
      document.getElementById('brug-s0').style.display = 'none';
      document.getElementById('brug-s1').style.display = 'none';
      document.getElementById('brug-s2').style.display = 'none';
      document.getElementById('brug-s3').style.display = 'block';
      brugRenderS3();
      document.getElementById('brug-btn-start').style.display = brugPaused ? 'inline-block' : 'none';
      document.getElementById('brug-btn-pause').style.display = brugPaused ? 'none' : 'inline-block';
      document.getElementById('brug-btn-stop').style.display = 'inline-block';
      brugUpdatePauseInfo();
      brugTick();
      if (!brugPaused) brugInterval = setInterval(brugTick, 500);
      return;
    }
    if (st) clearTimerState(brugKey());
  }
  brugNr = 0;
  if (getNrBruggen() > 1) brugGoS0();
  else { brugNr = 1; brugGoS1(); }
}

export function brugGoS0() {
  brugReset();
  brugEmpId = null; brugEmpName = ''; brugWO = null;
  const n = getNrBruggen();
  const grid = document.getElementById('brug-nr-grid');
  grid.innerHTML = Array.from({length: n}, (_,i) => i+1).map(nr => `
    <button data-action-click="brugSelectBrug" data-args-click='[${Number(nr)||0}]' class="u156" data-action-mouseover="__hoverStyle" data-args-mouseover='["#25251a","#D4AF37"]' data-action-mouseout="__hoverStyle" data-args-mouseout='["#1a1a1e","#c18e1f44"]'>
      &#128296; ${nr}
    </button>`).join('');
  document.getElementById('brug-s0').style.display = 'flex';
  document.getElementById('brug-s1').style.display = 'none';
  document.getElementById('brug-s2').style.display = 'none';
  document.getElementById('brug-s3').style.display = 'none';
}

export function brugSelectBrug(nr) { brugNr = nr; brugGoS1(); }

export function brugGoS1() {
  brugReset();
  brugEmpId = null; brugEmpName = ''; brugWO = null;
  const badge = document.getElementById('brug-nr-badge');
  const backBtn = document.getElementById('brug-back-to-s0');
  if (brugNr > 0 && getNrBruggen() > 1) {
    badge.textContent = 'Brug ' + brugNr; badge.style.display = 'block';
    backBtn.style.display = 'inline-block';
  } else { badge.style.display = 'none'; backBtn.style.display = 'none'; }
  const grid = document.getElementById('brug-emp-grid');
  const emps = DATA.personeel || [];
  grid.innerHTML = emps.length ? emps.map(p => {
    const nm = p.name || [p.first_name, p.last_name].filter(Boolean).join(' ') || '#'+p.id;
    return `<button data-action-click="brugSelectEmp" data-args-click='[${Number(p.id)||0}]' class="u155" data-action-mouseover="__hoverStyle" data-args-mouseover='["#25251a","#D4AF37"]' data-action-mouseout="__hoverStyle" data-args-mouseout='["#1a1a1e","#3a3a3e"]'>${esc(nm)}</button>`;
  }).join('') : `<div class="u191">${esc(t('lift.noEmployees'))}</div>`;
  document.getElementById('brug-s0').style.display = 'none';
  document.getElementById('brug-s1').style.display = 'flex';
  document.getElementById('brug-s2').style.display = 'none';
  document.getElementById('brug-s3').style.display = 'none';
}

export function brugSelectEmp(id, name) {
  const emp = (DATA.personeel || []).find(p => p.id == id);
  brugEmpId = id;
  brugEmpName = String(name || (emp ? [emp.first_name, emp.name].filter(Boolean).join(' ') : '') || ('#' + id)).trim();
  document.getElementById('brug-emp-label').textContent = brugEmpName;
  brugGoS2();
}

export function brugGoS2() {
  // Expliciet 'block'/'inline-block' i.p.v. display='': de initiële
  // display:none zit in een utility class en '' wist alleen inline style.
  document.getElementById('brug-s1').style.display = 'none';
  document.getElementById('brug-s2').style.display = 'block';
  document.getElementById('brug-s3').style.display = 'none';
  document.getElementById('brug-wo-search').value = '';
  brugRenderWOList('');
}

export function brugFilterWO() {
  brugRenderWOList(document.getElementById('brug-wo-search').value);
}

export function brugRenderWOList(q) {
  q = (q||'').toLowerCase().trim();
  const DONE = ['GEFACTUREERD','GEANNULEERD','INVOICED','CANCELLED','COMPLETED','BETAALD'];
  const list = allWO.filter(w => !DONE.includes(w.status));
  // Monteur-tablet: eigen taken eerst (assigned_to/monteur_id of naam),
  // daarna de rest — alles blijft bereikbaar.
  const isMine = (w) => brugEmpId && (
    w.assigned_to == brugEmpId || w.monteur_id == brugEmpId || w.employee_id == brugEmpId ||
    (brugEmpName && w.monteur_name === brugEmpName));
  list.sort((a, b) => (isMine(b) ? 1 : 0) - (isMine(a) ? 1 : 0));
  const filtered = q ? list.filter(w =>
    (w.license_plate||'').toLowerCase().includes(q) ||
    (w.customer_name||'').toLowerCase().includes(q) ||
    (w.workorder_number||'').toLowerCase().includes(q) ||
    (w.description||'').toLowerCase().includes(q)
  ) : list;
  const el = document.getElementById('brug-wo-list');
  el.innerHTML = filtered.length ? filtered.slice(0,40).map(w => {
    const ws = WO_STATUSES.find(s=>s.code===w.status)||{label:w.status||'\u2014',cls:'u508'};
    return `<button data-action-click="brugSelectWO" data-args-click='[${Number(w.id)||0}]' class="u154" data-action-mouseover="__hoverStyle" data-args-mouseover='[null,"#D4AF37"]' data-action-mouseout="__hoverStyle" data-args-mouseout='[null,"#2a2a2e"]'>
      <div class="u213">
        <div class="u173">${esc(w.license_plate||'\u2014')}</div>
        <div class="u74">
          <div class="u324">${esc(w.customer_name||'\u2014')}</div>
          <div class="u315">${esc(w.workorder_number||'#'+w.id)} &middot; ${esc((w.description||'').slice(0,60))}</div>
        </div>
        <div class="u504 ${ws.cls || 'u508'}">${ws.label}${isMine(w) ? ' · Mijn taak' : ''}</div>
      </div>
    </button>`;
  }).join('') + truncatedNote(40, filtered.length) : `<div class=\"u194\">${esc(t('lift.noneWo'))}</div>`;
}

export function brugSelectWO(id) {
  brugWO = allWO.find(w => w.id == id);
  if (!brugWO) return;
  document.getElementById('brug-s1').style.display = 'none';
  document.getElementById('brug-s2').style.display = 'none';
  document.getElementById('brug-s3').style.display = 'block';
  brugRenderS3();
}

export function brugRenderS3() {
  if (!brugWO) return;
  const w = brugWO;
  const ws = WO_STATUSES.find(s=>s.code===w.status)||{label:w.status||'\u2014',cls:'u509'};
  document.getElementById('brug-wo-banner').innerHTML = `
    <div class="u214">
      <div class="u174">${esc(w.license_plate||'\u2014')}</div>
      <div class="u74">
        <div class="u327">${esc(w.customer_name||'\u2014')}</div>
        <div class="u314">${esc(w.workorder_number||'#'+w.id)} &middot; ${esc((w.description||'').slice(0,80))}</div>
      </div>
      <div id="brug-status-badge" class="u505 ${ws.cls || 'u509'}">${ws.label}</div>
    </div>`;
  document.getElementById('brug-emp-info').textContent = brugEmpName;
  const s3badge = document.getElementById('brug-s3-brugnr');
  if (brugNr > 0 && getNrBruggen() > 1) { s3badge.textContent = 'Brug ' + brugNr; s3badge.style.display = 'block'; }
  else { s3badge.style.display = 'none'; }
  brugRefreshStatusGrid();
  document.getElementById('brug-err').style.display = 'none';
}

export function brugRefreshStatusGrid() {
  if (!brugWO) return;
  const grid = document.getElementById('brug-status-grid');
  grid.innerHTML = BRUG_STATUSES.map(s => {
    const isActive = brugWO.status === s.code;
    return `<button data-code="${esc(s.code)}" data-action-click="brugChangeStatus" data-args-click='[${esc(JSON.stringify(s.code))}]' class="brug-status-btn ${isActive ? s.clsOn : s.clsOff}">${esc(s.labelKey ? t(s.labelKey) : s.label)}</button>`;
  }).join('');
}

export async function brugChangeStatus(code) {
  if (!brugWO) return;
  document.querySelectorAll('.brug-status-btn').forEach(b => { b.disabled = true; });
  const { updateWOStatus } = await import('./werkorders.js');
  const ok = await updateWOStatus(brugWO.id, code);
  if (!ok) { brugRefreshStatusGrid(); return; }
  brugWO.status = code;
  const ws = WO_STATUSES.find(s=>s.code===code)||{label:code,cls:'u509'};
  const badge = document.getElementById('brug-status-badge');
  if (badge) { badge.textContent = ws.label; badge.className = 'u505 ' + (ws.cls || 'u509'); }
  brugRefreshStatusGrid();
}

export function brugTick() {
  if (!brugRunning || brugPaused) return;
  const liveSecs = Math.floor((Date.now() - brugStartTime) / 1000);
  document.getElementById('brug-clock').textContent = fmtTime(brugElapsed + liveSecs);
}

export function brugStart() {
  if (brugPaused) {
    const now = new Date();
    if (brugPauseStart) {
      brugPauseSecs += Math.round((now - brugPauseStart) / 1000);
      brugPauseLog.push({
        from: brugPauseStart.toLocaleTimeString('nl-BE',{hour:'2-digit',minute:'2-digit'}),
        to:   now.toLocaleTimeString('nl-BE',{hour:'2-digit',minute:'2-digit'}),
        mins: Math.round((now - brugPauseStart) / 60000),
      });
    }
    brugPaused = false;
    brugStartTime = Date.now();
    document.getElementById('brug-clock').style.color = '#e8e0cc';
    document.getElementById('brug-clock-status').textContent = t('common.activeDot');
    document.getElementById('brug-clock-status').style.color = '#16a34a';
    document.getElementById('brug-btn-start').style.display = 'none';
    document.getElementById('brug-btn-pause').style.display = 'inline-block';
    brugUpdatePauseInfo();
    brugPersist();
    return;
  }
  if (brugRunning) return;
  brugRunning = true; brugPaused = false;
  brugStartTime = Date.now(); brugDayStart = new Date().toISOString();
  brugElapsed = 0; brugPauseSecs = 0; brugPauseLog = [];
  brugInterval = setInterval(brugTick, 500);
  document.getElementById('brug-clock').style.color = '#e8e0cc';
  document.getElementById('brug-clock-status').textContent = t('common.activeDot');
  document.getElementById('brug-clock-status').style.color = '#16a34a';
  document.getElementById('brug-btn-start').style.display = 'none';
  document.getElementById('brug-btn-pause').style.display = 'inline-block';
  document.getElementById('brug-btn-stop').style.display = 'inline-block';
  document.getElementById('brug-pause-info').textContent = '';
  brugPersist();
}

export function brugPause() {
  if (!brugRunning || brugPaused) return;
  brugElapsed += Math.floor((Date.now() - brugStartTime) / 1000);
  brugPaused = true;
  brugPauseStart = new Date();
  document.getElementById('brug-clock').style.color = '#f59e0b';
  document.getElementById('brug-clock-status').textContent = '\u23f8 ' + t('common.pause');
  document.getElementById('brug-clock-status').style.color = '#f59e0b';
  const startBtn = document.getElementById('brug-btn-start');
  startBtn.textContent = '\u25b6 Hervatten';
  startBtn.style.background = '#1d4ed8';
  startBtn.style.display = 'inline-block';
  document.getElementById('brug-btn-pause').style.display = 'none';
  brugPersist();
}

export function brugUpdatePauseInfo() {
  if (!brugPauseLog.length) return;
  document.getElementById('brug-pause-info').textContent =
    '\u23f8 ' + brugPauseLog.map(p=>`${p.from}\u2013${p.to} (${p.mins} min)`).join(', ');
}

export async function brugStop() {
  if (!brugRunning) return;
  const errEl = document.getElementById('brug-err');
  errEl.style.display = 'none';
  // Niet muteren vóór het opslaan (zelfde fix als swStop): bij een fout
  // moet retry dezelfde duur sturen, geen dubbele telling. brugRunning
  // blijft true tot het opslaan lukt, anders is retry onmogelijk.
  const totalActiveSecs = brugElapsed + (brugPaused ? 0 : Math.floor((Date.now() - brugStartTime) / 1000));
  clearInterval(brugInterval);
  if (totalActiveSecs < 60) {
    errEl.textContent = 'Te kort \u2014 minimaal 1 minuut actief werken vereist.';
    errEl.style.display = 'block';
    brugRunning = false; brugPaused = false; brugElapsed = 0; brugPauseSecs = 0; brugPauseLog = [];
    return;
  }
  const startDt = new Date(brugDayStart);
  const endDt   = new Date(startDt.getTime() + (totalActiveSecs + brugPauseSecs) * 1000);
  const payload = {
    employee_id: parseInt(brugEmpId),
    date:        startDt.getFullYear() + '-' + String(startDt.getMonth()+1).padStart(2,'0') + '-' + String(startDt.getDate()).padStart(2,'0'),
    start_time:  startDt.toTimeString().slice(0,5),
    end_time:    endDt.toTimeString().slice(0,5),
    duration:    parseFloat((totalActiveSecs / 3600).toFixed(2)),
    description: (brugWO ? (brugWO.workorder_number||'WO '+brugWO.id) : '') + (brugNr > 0 && getNrBruggen() > 1 ? ' \u2014 Brug ' + brugNr : '') + ' \u2014 werkzaamheden',
  };
  if (brugWO) payload.workorder_id = brugWO.id;
  const btn = document.getElementById('brug-btn-stop');
  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/time-entries`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      brugRunning = false; brugPaused = false;
      if (!DATA.tijd) DATA.tijd = [];
      DATA.tijd.unshift({...(j.data||{}), ...payload, employee_name: brugEmpName});
      if (brugWO && !(await addLaborLine(brugWO.id, payload.duration, brugEmpName))) {
        errEl.textContent = 'Tijd opgeslagen, maar de arbeidsregel op de werkorder aanmaken mislukte — voeg ze handmatig toe.';
        errEl.style.display = 'block';
      }
      document.getElementById('brug-clock').textContent = '\u2713 Opgeslagen!';
      document.getElementById('brug-clock').style.color = '#16a34a';
      document.getElementById('brug-clock-status').textContent = t('lift.registeredHours', { hours: payload.duration.toFixed(2) });
      document.getElementById('brug-clock-status').style.color = '#16a34a';
      document.getElementById('brug-btn-stop').style.display = 'none';
      document.getElementById('brug-btn-pause').style.display = 'none';
      document.getElementById('brug-btn-start').style.display = 'none';
      setTimeout(() => brugGoS1(), 2500);
    } else {
      errEl.textContent = r.status === 403
        ? t('time.ownershipForbidden')
        : apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = '\u23f9 Opslaan';
      if (!brugPaused) { brugStartTime = Date.now() - (totalActiveSecs - brugElapsed) * 1000; brugInterval = setInterval(brugTick, 500); }
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout — probeer opnieuw';
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = '\u23f9 Opslaan';
    if (!brugPaused) { brugStartTime = Date.now() - (totalActiveSecs - brugElapsed) * 1000; brugInterval = setInterval(brugTick, 500); }
  }
}

export function brugReset() {
  clearTimerState(brugKey());
  clearInterval(brugInterval);
  brugRunning = brugPaused = false;
  brugStartTime = brugPauseStart = brugDayStart = null;
  brugElapsed = brugPauseSecs = 0; brugPauseLog = [];
  brugInterval = null;
  const clk = document.getElementById('brug-clock');
  if (!clk) return;
  document.getElementById('brug-s0').style.display = 'none';
  clk.textContent = '00:00:00'; clk.style.color = '#e8e0cc';
  document.getElementById('brug-clock-status').textContent = t('common.stopped');
  document.getElementById('brug-clock-status').style.color = '#555';
  document.getElementById('brug-pause-info').textContent = '';
  const startBtn = document.getElementById('brug-btn-start');
  startBtn.textContent = '\u25b6 Start';
  startBtn.style.background = '#16a34a';
  startBtn.style.display = 'inline-block';
  document.getElementById('brug-btn-pause').style.display = 'none';
  const sBtn = document.getElementById('brug-btn-stop');
  sBtn.style.display = 'none'; sBtn.disabled = false; sBtn.textContent = '\u23f9 Opslaan';
  document.getElementById('brug-err').style.display = 'none';
}

export { LABOR_VAT, BRUG_STATUSES, getNrBruggen };

// Register globals
window.brugInit = brugInit;
window.brugGoS0 = brugGoS0;
window.brugGoS1 = brugGoS1;
window.brugSelectBrug = brugSelectBrug;
window.brugSelectEmp = brugSelectEmp;
window.brugGoS2 = brugGoS2;
window.brugFilterWO = brugFilterWO;
window.brugRenderWOList = brugRenderWOList;
window.brugSelectWO = brugSelectWO;
window.brugChangeStatus = brugChangeStatus;
window.brugStart = brugStart;
window.brugPause = brugPause;
window.brugStop = brugStop;
window.brugReset = brugReset;
