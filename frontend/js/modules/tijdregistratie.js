/**
 * GaragePro — Tijdregistratie Module
 * Time entries list, stopwatch/timer, manual entry, CSV export.
 *
 * @module modules/tijdregistratie
 */

import { API, allWO, DATA } from '../state.js';
import { apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, csvCell, todayISO, truncatedRow, truncatedOption, fmtDuration, saveTimerState, loadTimerState, clearTimerState, timerKey } from '../utils.js';
import { addLaborLine } from './werkbrug.js';
import { t } from '../i18n.js';

// ──── Stopwatch state ────
let swRunning   = false;
let swPaused    = false;
let swStartTime = null;
let swElapsed   = 0;
let swPauseStart= null;
let swPauseSecs = 0;
let swInterval  = null;
let swDayStart  = null;
let swPauseLog  = [];

export function renderTijdregistratie() {
  const tijd = DATA.tijd || [];
  const totalHours = tijd.reduce((s,t) => s + (parseFloat(t.total_hours||t.duration||t.hours) || 0), 0);
  document.getElementById('tijd-subtitle').textContent = t('time.subtitle', { count: tijd.length, hours: totalHours.toFixed(1) });

  document.getElementById('tijd-tbody').innerHTML = tijd.length ? tijd.slice(0,50).map(t => `
    <tr>
      <td class="u8">${fmtDate(t.date||t.start_time||t.created_at)}</td>
      <td class="u12">${esc(t.employee_name||t.employee_id||'\u2014')}</td>
      <td class="u201">${esc(t.workorder_number||t.workorder_id||'\u2014')}</td>
      <td>${esc(t.description||t.activity||'\u2014')}</td>
      <td class="u4">${t.start_time ? esc(String(t.start_time).slice(0,5)) : '\u2014'}</td>
      <td class="u4">${t.end_time ? esc(String(t.end_time).slice(0,5)) : '\u2014'}</td>
      <td class="u129">${(parseFloat(t.total_hours||t.duration||t.hours) || 0).toFixed(1)}u</td>
    </tr>`).join('') + truncatedRow(50, tijd.length, 7) : `<tr><td colspan="7" class="u7">${esc(t('time.none'))}</td></tr>`;

  if (!swRunning) swInitDropdowns();
}

export function swInitDropdowns() {
  const empSel = document.getElementById('sw-emp');
  if (!empSel) return;
  const curEmp = empSel.value;
  empSel.innerHTML = '<option value="">\u2014 Selecteer \u2014</option>' +
    (DATA.personeel||[]).map(p => {
      const nm = p.name || [p.first_name,p.last_name].filter(Boolean).join(' ') || '#'+p.id;
      return `<option value="${Number(p.id)||0}" ${p.id==curEmp?'selected':''}>${esc(nm)}</option>`;
    }).join('');

  const woSel = document.getElementById('sw-wo');
  const curWO = woSel.value;
  const openWO = allWO.filter(w => !['GEFACTUREERD','GEANNULEERD','INVOICED','CANCELLED','COMPLETED','BETAALD'].includes(w.status));
  woSel.innerHTML = '<option value="">\u2014 Geen \u2014</option>' +
    openWO.slice(0,100).map(w => {
        const lbl = (w.workorder_number||'#'+w.id) + (w.customer_name?' \u2014 '+w.customer_name:'');
        return `<option value="${Number(w.id)||0}" ${w.id==curWO?'selected':''}>${esc(lbl)}</option>`;
      }).join('') + truncatedOption(100, openWO.length);
  swRestore();
}

export function swFmtTime(totalSecs) { return fmtDuration(totalSecs); }

const SW_TIMER_KEY = 'gp_timer_sw';
const swKey = () => timerKey(SW_TIMER_KEY);
let _swRestored = false;
function swPersist() {
  if (!swRunning) { clearTimerState(swKey()); return; }
  saveTimerState(swKey(), {
    paused: swPaused, startTime: swStartTime, elapsed: swElapsed,
    pauseStart: swPauseStart ? swPauseStart.getTime() : null,
    pauseSecs: swPauseSecs, pauseLog: swPauseLog, dayStart: swDayStart,
    empId: document.getElementById('sw-emp')?.value || '',
    woId: document.getElementById('sw-wo')?.value || '',
    desc: document.getElementById('sw-desc')?.value || '',
  });
}
function swRestore() {
  if (_swRestored || swRunning) return;
  _swRestored = true;
  const st = loadTimerState(swKey());
  if (!st || !st.dayStart) return;
  swRunning = true; swPaused = !!st.paused;
  swStartTime = st.startTime; swElapsed = st.elapsed || 0;
  swPauseStart = st.pauseStart ? new Date(st.pauseStart) : null;
  swPauseSecs = st.pauseSecs || 0; swPauseLog = st.pauseLog || [];
  swDayStart = st.dayStart;
  const emp = document.getElementById('sw-emp');
  if (emp && st.empId) { emp.value = st.empId; emp.disabled = true; }
  const wo = document.getElementById('sw-wo');
  if (wo && st.woId) wo.value = st.woId;
  const desc = document.getElementById('sw-desc');
  if (desc && st.desc) desc.value = st.desc;
  document.getElementById('sw-btn-start').style.display = swPaused ? 'flex' : 'none';
  document.getElementById('sw-btn-pause').style.display = swPaused ? 'none' : 'flex';
  document.getElementById('sw-btn-stop').style.display = 'flex';
  document.getElementById('sw-status').textContent =
    swPaused ? t('time.pauseLunch') : t('common.activeDot');
  swUpdatePauseLog();
  swTick();
  if (!swPaused) swInterval = setInterval(swTick, 500);
}
window.addEventListener('beforeunload', (e) => {
  if (swRunning) { swPersist(); e.preventDefault(); e.returnValue = ''; }
});
window.addEventListener('gp:logout', () => {
  clearInterval(swInterval);
  swRunning = false; swPaused = false; swPauseLog = [];
  swElapsed = 0; swPauseSecs = 0; swDayStart = null;
  _swRestored = false;
  clearTimerState(swKey());
});

function swTick() {
  if (!swRunning || swPaused) return;
  const now = Date.now();
  const liveSecs = Math.floor((now - swStartTime) / 1000);
  const total = swElapsed + liveSecs;
  document.getElementById('sw-display').textContent = swFmtTime(total);
}

export function swStart() {
  const errEl = document.getElementById('sw-err');
  errEl.style.display = 'none';
  const empId = document.getElementById('sw-emp').value;
  if (!empId) {
    errEl.textContent = t('time.selectEmployee');
    errEl.style.display = 'block'; return;
  }

  if (swPaused) {
    const pauseEnd = new Date();
    if (swPauseStart) {
      const pauseDur = Math.round((pauseEnd - swPauseStart) / 1000);
      swPauseSecs += pauseDur;
      swPauseLog.push({
        from: swPauseStart.toLocaleTimeString('nl-BE',{hour:'2-digit',minute:'2-digit'}),
        to:   pauseEnd.toLocaleTimeString('nl-BE',{hour:'2-digit',minute:'2-digit'}),
        mins: Math.round(pauseDur/60),
      });
    }
    swPaused = false;
    swStartTime = Date.now();
    document.getElementById('sw-status').textContent = t('common.activeDot');
    document.getElementById('sw-status').style.color = '#16a34a';
    document.getElementById('sw-btn-start').style.display = 'none';
    document.getElementById('sw-btn-pause').style.display = 'flex';
    document.getElementById('sw-btn-stop').style.display = 'flex';
    swUpdatePauseLog();
    swPersist();
    return;
  }

  if (swRunning) return;
  swRunning   = true;
  swPaused    = false;
  swStartTime = Date.now();
  swElapsed   = 0;
  swPauseSecs = 0;
  swPauseLog  = [];
  swDayStart  = new Date().toISOString();
  swInterval = setInterval(swTick, 500);

  document.getElementById('sw-display').style.color = '#e8e0cc';
  document.getElementById('sw-status').textContent  = t('common.activeDot');
  document.getElementById('sw-status').style.color  = '#16a34a';
  document.getElementById('sw-btn-start').style.display = 'none';
  document.getElementById('sw-btn-pause').style.display = 'flex';
  document.getElementById('sw-btn-stop').style.display  = 'flex';
  document.getElementById('sw-pause-log').style.display = 'none';
  document.getElementById('sw-emp').disabled = true;
  swPersist();
}

export function swPause() {
  if (!swRunning || swPaused) return;
  swElapsed   += Math.floor((Date.now() - swStartTime) / 1000);
  swPaused     = true;
  swPauseStart = new Date();
  document.getElementById('sw-status').textContent = t('time.pauseLunch');
  document.getElementById('sw-status').style.color = '#f59e0b';
  document.getElementById('sw-display').style.color = '#f59e0b';
  document.getElementById('sw-btn-start').textContent = '\u25b6 ' + t('common.resume');
  document.getElementById('sw-btn-start').style.background = '#1d4ed8';
  document.getElementById('sw-btn-start').style.display = 'flex';
  document.getElementById('sw-btn-pause').style.display = 'none';
  swPersist();
}

export function swUpdatePauseLog() {
  const logEl = document.getElementById('sw-pause-log');
  if (!swPauseLog.length) { logEl.style.display = 'none'; return; }
  logEl.style.display = 'block';
  logEl.innerHTML = '\u23f8 Pauzes: ' +
    swPauseLog.map(p => `${esc(p.from)}\u2013${esc(p.to)} (${esc(p.mins)} min)`).join(', ');
}

export async function swStop() {
  if (!swRunning) return;
  const errEl = document.getElementById('sw-err');
  errEl.style.display = 'none';

  // Niet muteren vóór het opslaan: bij een fout moet retry dezelfde
  // duur opnieuw kunnen sturen in plaats van dubbel te tellen.
  const totalActiveSecs = swElapsed + (swPaused ? 0 : Math.floor((Date.now() - swStartTime) / 1000));
  clearInterval(swInterval);
  if (totalActiveSecs < 60) {
    errEl.textContent = 'Te kort \u2014 minimaal 1 minuut actief werken vereist.';
    errEl.style.display = 'block';
    swRunning = false; swPaused = false; swElapsed = 0; swPauseSecs = 0; swPauseLog = [];
    return;
  }

  const startDt  = new Date(swDayStart);
  const endDt    = new Date(startDt.getTime() + (totalActiveSecs + swPauseSecs) * 1000);
  const dateStr  = startDt.getFullYear() + '-' + String(startDt.getMonth()+1).padStart(2,'0') + '-' + String(startDt.getDate()).padStart(2,'0');
  const startStr = startDt.toTimeString().slice(0,5);
  const endStr   = endDt.toTimeString().slice(0,5);
  const durationH = parseFloat((totalActiveSecs / 3600).toFixed(2));

  const empId = document.getElementById('sw-emp').value;
  const woId  = document.getElementById('sw-wo')?.value ?? '';
  const desc  = document.getElementById('sw-desc').value.trim() || 'Werkzaamheden';
  const emp   = (DATA.personeel||[]).find(e => e.id == empId);
  const empName = emp ? (emp.name || [emp.first_name, emp.last_name].filter(Boolean).join(' ')) : '';

  const payload = {
    employee_id:  parseInt(empId),
    date:         dateStr,
    start_time:   startStr,
    end_time:     endStr,
    duration:     durationH,
    break_minutes: Math.round(swPauseSecs / 60),
    description:  desc,
  };
  if (woId) payload.workorder_id = parseInt(woId);

  const stopBtn = document.getElementById('sw-btn-stop');
  const origTxt = stopBtn.textContent;
  stopBtn.disabled = true; stopBtn.textContent = t('common.saving');

  try {
    const r = await apiFetchRaw(`${API}/time-entries`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || {};
      if (!DATA.tijd) DATA.tijd = [];
      DATA.tijd.unshift({ id: saved.id || Date.now(), employee_name: empName, ...payload, ...saved });
      renderTijdregistratie();
      if (woId && !(await addLaborLine(parseInt(woId), durationH, empName))) {
        errEl.textContent = 'Tijd opgeslagen, maar de arbeidsregel op de werkorder aanmaken mislukte — voeg ze handmatig toe.';
        errEl.style.display = 'block';
      }
      swReset();
    } else {
      errEl.textContent = r.status === 403
        ? t('time.ownershipForbidden')
        : apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block';
      stopBtn.disabled = false; stopBtn.textContent = origTxt;
      if (!swPaused) { swStartTime = Date.now() - (totalActiveSecs - swElapsed) * 1000; swInterval = setInterval(swTick, 500); }
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    stopBtn.disabled = false; stopBtn.textContent = origTxt;
    if (!swPaused) { swStartTime = Date.now() - (totalActiveSecs - swElapsed) * 1000; swInterval = setInterval(swTick, 500); }
  }
}

export function swReset() {
  clearTimerState(swKey());
  clearInterval(swInterval);
  swRunning    = false;
  swPaused     = false;
  swStartTime  = null;
  swElapsed    = 0;
  swPauseSecs  = 0;
  swPauseLog   = [];
  swDayStart   = null;

  document.getElementById('sw-display').textContent = '00:00:00';
  document.getElementById('sw-display').style.color  = '#e8e0cc';
  document.getElementById('sw-status').textContent   = t('common.stopped');
  document.getElementById('sw-status').style.color   = '#555';
  document.getElementById('sw-pause-log').style.display = 'none';
  document.getElementById('sw-btn-start').textContent   = '\u25b6 Start';
  document.getElementById('sw-btn-start').style.background = '#16a34a';
  document.getElementById('sw-btn-start').style.display    = 'flex';
  document.getElementById('sw-btn-pause').style.display    = 'none';
  document.getElementById('sw-btn-stop').style.display     = 'none';
  document.getElementById('sw-btn-stop').disabled          = false;
  document.getElementById('sw-emp').disabled               = false;
  document.getElementById('sw-desc').value                 = '';
  document.getElementById('sw-err').style.display          = 'none';
  swInitDropdowns();
}

export async function openNewTijdregistratie() {
  document.getElementById('ntijd-datum').value = todayISO();
  document.getElementById('ntijd-start').value = '09:00';
  document.getElementById('ntijd-eind').value = '10:00';
  document.getElementById('ntijd-desc').value = '';
  document.getElementById('ntijd-err').style.display = 'none';
  document.getElementById('ntijd-save-btn').disabled = false;
  document.getElementById('ntijd-save-btn').textContent = 'Registratie toevoegen';

  const empSel = document.getElementById('ntijd-emp');
  empSel.innerHTML = '<option value="">\u2014 Selecteer \u2014</option>' +
    (DATA.personeel||[]).map(p => {
      const nm = p.name || [p.first_name,p.last_name].filter(Boolean).join(' ') || '#'+p.id;
      return `<option value="${Number(p.id)||0}">${esc(nm)}</option>`;
    }).join('');

  const woSel = document.getElementById('ntijd-wo');
  woSel.innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allWO.slice(0,100).map(w => `<option value="${Number(w.id)||0}">#${w.id} ${esc((w.description||'').substring(0,30))}</option>`).join('') + truncatedOption(100, allWO.length);

  window.openModal('mo-new-tijd');
}

export async function saveNewTijdregistratie() {
  const errEl = document.getElementById('ntijd-err');
  const btn = document.getElementById('ntijd-save-btn');
  errEl.style.display = 'none';

  const empId = document.getElementById('ntijd-emp').value;
  const datum = document.getElementById('ntijd-datum').value;
  const start = document.getElementById('ntijd-start').value;
  const eind  = document.getElementById('ntijd-eind').value;
  if (!empId) { errEl.textContent = 'Medewerker is verplicht'; errEl.style.display = 'block'; return; }
  if (!datum) { errEl.textContent = 'Datum is verplicht'; errEl.style.display = 'block'; return; }
  if (start && eind && eind <= start) { errEl.textContent = 'Eindtijd moet na starttijd liggen'; errEl.style.display = 'block'; return; }

  const startMin = start ? parseInt(start.split(':')[0])*60+parseInt(start.split(':')[1]) : 0;
  const endMin   = eind  ? parseInt(eind.split(':')[0])*60+parseInt(eind.split(':')[1])   : 0;
  const duration = (endMin - startMin) / 60;
  if (duration <= 0) { errEl.textContent = 'Duur moet positief zijn'; errEl.style.display = 'block'; return; }

  const woId = document.getElementById('ntijd-wo').value;
  const emp = (DATA.personeel||[]).find(e => e.id == empId);
  const empName = emp ? (emp.name || [emp.first_name, emp.last_name].filter(Boolean).join(' ')) : '';

  const payload = {
    employee_id: parseInt(empId),
    date: datum,
    start_time: start,
    end_time: eind,
    duration: parseFloat(duration.toFixed(2)),
    description: document.getElementById('ntijd-desc').value.trim() || 'Werkzaamheden',
  };
  if (woId) payload.workorder_id = parseInt(woId);

  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/time-entries`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || {};
      if (!DATA.tijd) DATA.tijd = [];
      DATA.tijd.unshift({ id: saved.id || Date.now(), employee_name: empName, ...payload, ...saved });
      renderTijdregistratie();
      window.closeModal('mo-new-tijd');
      if (woId && !(await addLaborLine(parseInt(woId), payload.duration, empName))) {
        alert('Tijd opgeslagen, maar de arbeidsregel op de werkorder aanmaken mislukte — voeg ze handmatig toe.');
      }
    } else {
      errEl.textContent = r.status === 403
        ? t('time.ownershipForbidden')
        : apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Registratie toevoegen';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Registratie toevoegen';
  }
}

export function exportTijdCSV() {
  const tijd = DATA.tijd || [];
  if (!tijd.length) { alert(t('msg.noTimeEntries')); return; }
  const headers = ['Datum','Medewerker','WO#','Omschrijving','Start','Eind','Uren'];
  const rows = tijd.map(t => [
    t.date||'',
    t.employee_name||t.employee_id||'',
    t.workorder_number||t.workorder_id||'',
    t.description||'',
    t.start_time||'',
    t.end_time||'',
    (parseFloat(t.total_hours||t.duration||t.hours) || 0).toFixed(2),
  ]);
  const csv = [headers.map(csvCell).join(';'), ...rows.map(r => r.map(csvCell).join(';'))].join('\n');
  const blob = new Blob(['\ufeff'+csv], {type:'text/csv;charset=utf-8'});
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url; a.download = `tijdregistratie-${todayISO()}.csv`;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 3000);
}

// Register globals
window.renderTijdregistratie = renderTijdregistratie;
window.swInitDropdowns = swInitDropdowns;
window.swFmtTime = swFmtTime;
window.swStart = swStart;
window.swPause = swPause;
window.swStop = swStop;
window.swReset = swReset;
window.openNewTijdregistratie = openNewTijdregistratie;
window.saveNewTijdregistratie = saveNewTijdregistratie;
window.exportTijdCSV = exportTijdCSV;
