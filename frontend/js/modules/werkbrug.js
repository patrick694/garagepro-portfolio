/**
 * GaragePro — Werkbrug Module
 * Tablet-friendly workshop bridge/lift view with timer, status grid, WO selector.
 *
 * @module modules/werkbrug
 */

import { API, token, allWO, DATA } from '../state.js';
import { apiErrorMessage } from '../api.js';
import { esc, WO_STATUSES } from '../utils.js';

let LABOR_RATE = parseInt(localStorage.getItem('gp_labor_rate')||'60',10) || 60;
const LABOR_VAT = 21;

function getNrBruggen() { return Math.max(1, parseInt(localStorage.getItem('gp_nr_bruggen')||'2',10)||2); }

// Voeg automatisch een arbeidsregel toe aan een werkorder na tijdregistratie
export async function addLaborLine(workorderId, durationH, employeeName) {
  if (!workorderId || !durationH || durationH <= 0) return;
  const desc = `Arbeidsuren${employeeName ? ' \u2014 ' + employeeName : ''} (${parseFloat(durationH).toFixed(2).replace('.',',')} u)`;
  try {
    await fetch(`${API}/workorder-lines`, {
      method: 'POST',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify({
        workorder_id:   parseInt(workorderId),
        type:           'arbeid',
        description:    desc,
        quantity:       parseFloat(durationH.toFixed(4)),
        unit_price:     LABOR_RATE,
        vat_percentage: LABOR_VAT,
      }),
    });
  } catch(e) { console.warn('addLaborLine failed:', e); }
}

const BRUG_STATUSES = [
  {code:'WERKEN_GESTART',      label:'Aan het werk',        color:'#16a34a'},
  {code:'WERKEN_IN_PAUZE',     label:'In pauze',            color:'#f59e0b'},
  {code:'VERDER_WERKEN',       label:'Verdergaan',          color:'#1d4ed8'},
  {code:'BIJKOMENDE_DIAGNOSE', label:'Extra diagnose',      color:'#7c3aed'},
  {code:'KWALITEITSCONTROLE',  label:'Kwaliteitscontrole',  color:'#0891b2'},
  {code:'AFGEWERKT',           label:'Afgewerkt',           color:'#047857'},
  {code:'WACHT_ONDERDELEN',    label:'Wacht onderdelen',    color:'#dc2626'},
  {code:'WACHT_GOEDKEURING',   label:'Wacht goedkeuring',   color:'#d97706'},
  {code:'KLAAR',               label:'Klaar voor klant',    color:'#0f766e'},
];

let brugNr = 0;
let brugEmpId = null, brugEmpName = '';
let brugWO = null;
let brugRunning = false, brugPaused = false;
let brugStartTime = null, brugElapsed = 0;
let brugPauseStart = null, brugPauseSecs = 0;
let brugPauseLog = [], brugDayStart = null;
let brugInterval = null;

// Use swFmtTime from tijdregistratie
function fmtTime(totalSecs) {
  const h = Math.floor(totalSecs / 3600);
  const m = Math.floor((totalSecs % 3600) / 60);
  const s = totalSecs % 60;
  return [h,m,s].map(v => String(v).padStart(2,'0')).join(':');
}

export function brugInit() {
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
    <button onclick="brugSelectBrug(${nr})" style="background:#1a1a1e;border:2px solid #c18e1f44;border-radius:20px;padding:50px 60px;font-size:52px;font-weight:900;color:#D4AF37;cursor:pointer;transition:all .15s;min-width:180px" onmouseover="this.style.background='#25251a';this.style.borderColor='#D4AF37'" onmouseout="this.style.background='#1a1a1e';this.style.borderColor='#c18e1f44'">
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
    badge.textContent = 'Brug ' + brugNr; badge.style.display = '';
    backBtn.style.display = '';
  } else { badge.style.display = 'none'; backBtn.style.display = 'none'; }
  const grid = document.getElementById('brug-emp-grid');
  const emps = DATA.personeel || [];
  grid.innerHTML = emps.length ? emps.map(p => {
    const nm = p.name || [p.first_name, p.last_name].filter(Boolean).join(' ') || '#'+p.id;
    return `<button onclick="brugSelectEmp(${p.id},'${nm.replace(/'/g,"&#39;")}')" style="background:#1a1a1e;border:2px solid #3a3a3e;border-radius:14px;padding:30px 20px;font-size:22px;font-weight:800;color:#e8e0cc;cursor:pointer;transition:all .15s;width:100%" onmouseover="this.style.borderColor='#D4AF37';this.style.background='#25251a'" onmouseout="this.style.borderColor='#3a3a3e';this.style.background='#1a1a1e'">${esc(nm)}</button>`;
  }).join('') : '<div style="color:#555;font-size:16px;padding:40px;text-align:center">Geen medewerkers gevonden &mdash; herlaad de pagina</div>';
  document.getElementById('brug-s0').style.display = 'none';
  document.getElementById('brug-s1').style.display = 'flex';
  document.getElementById('brug-s2').style.display = 'none';
  document.getElementById('brug-s3').style.display = 'none';
}

export function brugSelectEmp(id, name) {
  brugEmpId = id; brugEmpName = String(name).trim();
  document.getElementById('brug-emp-label').textContent = brugEmpName;
  brugGoS2();
}

export function brugGoS2() {
  document.getElementById('brug-s1').style.display = 'none';
  document.getElementById('brug-s2').style.display = '';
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
  const filtered = q ? list.filter(w =>
    (w.license_plate||'').toLowerCase().includes(q) ||
    (w.customer_name||'').toLowerCase().includes(q) ||
    (w.workorder_number||'').toLowerCase().includes(q) ||
    (w.description||'').toLowerCase().includes(q)
  ) : list;
  const el = document.getElementById('brug-wo-list');
  el.innerHTML = filtered.length ? filtered.slice(0,40).map(w => {
    const ws = WO_STATUSES.find(s=>s.code===w.status)||{label:w.status||'\u2014',color:'#555'};
    return `<button onclick="brugSelectWO(${w.id})" style="background:#1a1a1e;border:2px solid #2a2a2e;border-radius:12px;padding:18px 20px;text-align:left;cursor:pointer;width:100%;transition:border-color .15s" onmouseover="this.style.borderColor='#D4AF37'" onmouseout="this.style.borderColor='#2a2a2e'">
      <div style="display:flex;align-items:center;gap:16px">
        <div style="background:#c18e1f;color:#111;font-weight:900;font-size:16px;padding:8px 14px;border-radius:8px;letter-spacing:1.5px;flex-shrink:0">${esc(w.license_plate||'\u2014')}</div>
        <div style="flex:1;min-width:0">
          <div style="font-size:18px;font-weight:700;color:#e8e0cc;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(w.customer_name||'\u2014')}</div>
          <div style="font-size:13px;color:#888;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(w.workorder_number||'#'+w.id)} &middot; ${esc((w.description||'').slice(0,60))}</div>
        </div>
        <div style="background:${ws.color}22;color:${ws.color};border:1px solid ${ws.color}55;border-radius:8px;padding:5px 12px;font-size:13px;font-weight:700;flex-shrink:0">${ws.label}</div>
      </div>
    </button>`;
  }).join('') : '<div style="color:#555;padding:40px;text-align:center;font-size:16px">Geen werkorders gevonden</div>';
}

export function brugSelectWO(id) {
  brugWO = allWO.find(w => w.id == id);
  if (!brugWO) return;
  document.getElementById('brug-s1').style.display = 'none';
  document.getElementById('brug-s2').style.display = 'none';
  document.getElementById('brug-s3').style.display = '';
  brugRenderS3();
}

export function brugRenderS3() {
  if (!brugWO) return;
  const w = brugWO;
  const ws = WO_STATUSES.find(s=>s.code===w.status)||{label:w.status||'\u2014',color:'#888'};
  document.getElementById('brug-wo-banner').innerHTML = `
    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
      <div style="background:#c18e1f;color:#111;font-weight:900;font-size:20px;padding:8px 16px;border-radius:10px;letter-spacing:2px">${esc(w.license_plate||'\u2014')}</div>
      <div style="flex:1;min-width:0">
        <div style="font-size:20px;font-weight:700;color:#e8e0cc">${esc(w.customer_name||'\u2014')}</div>
        <div style="font-size:13px;color:#888">${esc(w.workorder_number||'#'+w.id)} &middot; ${esc((w.description||'').slice(0,80))}</div>
      </div>
      <div id="brug-status-badge" style="background:${ws.color}22;color:${ws.color};border:1px solid ${ws.color}55;border-radius:8px;padding:6px 14px;font-size:14px;font-weight:700">${ws.label}</div>
    </div>`;
  document.getElementById('brug-emp-info').textContent = brugEmpName;
  const s3badge = document.getElementById('brug-s3-brugnr');
  if (brugNr > 0 && getNrBruggen() > 1) { s3badge.textContent = 'Brug ' + brugNr; s3badge.style.display = ''; }
  else { s3badge.style.display = 'none'; }
  brugRefreshStatusGrid();
  document.getElementById('brug-err').style.display = 'none';
}

export function brugRefreshStatusGrid() {
  if (!brugWO) return;
  const grid = document.getElementById('brug-status-grid');
  grid.innerHTML = BRUG_STATUSES.map(s => {
    const isActive = brugWO.status === s.code;
    return `<button class="brug-status-btn" data-code="${s.code}" onclick="brugChangeStatus('${s.code}')" style="background:${s.color}${isActive?'33':'1a'};border:2px solid ${s.color}${isActive?'':55};color:${s.color};border-radius:12px;padding:18px 12px;font-size:16px;font-weight:700;cursor:pointer;transition:all .15s;opacity:${isActive?'1':'0.75'}">${s.label}</button>`;
  }).join('');
}

export async function brugChangeStatus(code) {
  if (!brugWO) return;
  document.querySelectorAll('.brug-status-btn').forEach(b => { b.disabled = true; });
  const { updateWOStatus } = await import('./werkorders.js');
  await updateWOStatus(brugWO.id, code);
  brugWO.status = code;
  const ws = WO_STATUSES.find(s=>s.code===code)||{label:code,color:'#888'};
  const badge = document.getElementById('brug-status-badge');
  if (badge) { badge.textContent = ws.label; badge.style.color = ws.color; badge.style.borderColor = ws.color+'55'; badge.style.background = ws.color+'22'; }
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
    document.getElementById('brug-clock-status').textContent = 'Actief \u25cf';
    document.getElementById('brug-clock-status').style.color = '#16a34a';
    document.getElementById('brug-btn-start').style.display = 'none';
    document.getElementById('brug-btn-pause').style.display = '';
    brugUpdatePauseInfo();
    return;
  }
  if (brugRunning) return;
  brugRunning = true; brugPaused = false;
  brugStartTime = Date.now(); brugDayStart = new Date().toISOString();
  brugElapsed = 0; brugPauseSecs = 0; brugPauseLog = [];
  brugInterval = setInterval(brugTick, 500);
  document.getElementById('brug-clock').style.color = '#e8e0cc';
  document.getElementById('brug-clock-status').textContent = 'Actief \u25cf';
  document.getElementById('brug-clock-status').style.color = '#16a34a';
  document.getElementById('brug-btn-start').style.display = 'none';
  document.getElementById('brug-btn-pause').style.display = '';
  document.getElementById('brug-btn-stop').style.display = '';
  document.getElementById('brug-pause-info').textContent = '';
}

export function brugPause() {
  if (!brugRunning || brugPaused) return;
  brugElapsed += Math.floor((Date.now() - brugStartTime) / 1000);
  brugPaused = true;
  brugPauseStart = new Date();
  document.getElementById('brug-clock').style.color = '#f59e0b';
  document.getElementById('brug-clock-status').textContent = '\u23f8 Pauze';
  document.getElementById('brug-clock-status').style.color = '#f59e0b';
  const startBtn = document.getElementById('brug-btn-start');
  startBtn.textContent = '\u25b6 Hervatten';
  startBtn.style.background = '#1d4ed8';
  startBtn.style.display = '';
  document.getElementById('brug-btn-pause').style.display = 'none';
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
  if (!brugPaused) brugElapsed += Math.floor((Date.now() - brugStartTime) / 1000);
  clearInterval(brugInterval);
  brugRunning = false;
  if (brugElapsed < 60) {
    errEl.textContent = 'Te kort \u2014 minimaal 1 minuut actief werken vereist.';
    errEl.style.display = 'block'; return;
  }
  const startDt = new Date(brugDayStart);
  const endDt   = new Date(startDt.getTime() + (brugElapsed + brugPauseSecs) * 1000);
  const payload = {
    employee_id: parseInt(brugEmpId),
    date:        startDt.toISOString().slice(0,10),
    start_time:  startDt.toTimeString().slice(0,5),
    end_time:    endDt.toTimeString().slice(0,5),
    duration:    parseFloat((brugElapsed / 3600).toFixed(2)),
    description: (brugWO ? (brugWO.workorder_number||'WO '+brugWO.id) : '') + (brugNr > 0 && getNrBruggen() > 1 ? ' \u2014 Brug ' + brugNr : '') + ' \u2014 werkzaamheden',
  };
  if (brugWO) payload.workorder_id = brugWO.id;
  const btn = document.getElementById('brug-btn-stop');
  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await fetch(`${API}/time-entries`, {
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success || r.ok) {
      if (!DATA.tijd) DATA.tijd = [];
      DATA.tijd.unshift({...(j.data||{}), ...payload, employee_name: brugEmpName});
      if (brugWO) addLaborLine(brugWO.id, payload.duration, brugEmpName);
      document.getElementById('brug-clock').textContent = '\u2713 Opgeslagen!';
      document.getElementById('brug-clock').style.color = '#16a34a';
      document.getElementById('brug-clock-status').textContent = `${payload.duration.toFixed(2)}u geregistreerd`;
      document.getElementById('brug-clock-status').style.color = '#16a34a';
      document.getElementById('brug-btn-stop').style.display = 'none';
      document.getElementById('brug-btn-pause').style.display = 'none';
      document.getElementById('brug-btn-start').style.display = 'none';
      setTimeout(() => brugGoS1(), 2500);
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = '\u23f9 Opslaan';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = '\u23f9 Opslaan';
  }
}

export function brugReset() {
  clearInterval(brugInterval);
  brugRunning = brugPaused = false;
  brugStartTime = brugPauseStart = brugDayStart = null;
  brugElapsed = brugPauseSecs = 0; brugPauseLog = [];
  brugInterval = null;
  const clk = document.getElementById('brug-clock');
  if (!clk) return;
  document.getElementById('brug-s0').style.display = 'none';
  clk.textContent = '00:00:00'; clk.style.color = '#e8e0cc';
  document.getElementById('brug-clock-status').textContent = 'Gestopt';
  document.getElementById('brug-clock-status').style.color = '#555';
  document.getElementById('brug-pause-info').textContent = '';
  const startBtn = document.getElementById('brug-btn-start');
  startBtn.textContent = '\u25b6 Start';
  startBtn.style.background = '#16a34a';
  startBtn.style.display = '';
  document.getElementById('brug-btn-pause').style.display = 'none';
  const sBtn = document.getElementById('brug-btn-stop');
  sBtn.style.display = 'none'; sBtn.disabled = false; sBtn.textContent = '\u23f9 Opslaan';
  document.getElementById('brug-err').style.display = 'none';
}

export { LABOR_RATE, LABOR_VAT, BRUG_STATUSES, getNrBruggen };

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
