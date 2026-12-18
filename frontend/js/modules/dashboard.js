/**
 * GaragePro — Dashboard Module
 * Dashboard rendering + KPI reporting charts (Chart.js).
 *
 * @module modules/dashboard
 */

import { allWO, allKlanten, allFacturen, allBestellingen } from '../state.js';
import { apiFetch, apiFetchMeta } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, woStatusBadge } from '../utils.js';

let _omzetChart = null;

export function renderDashboard() {
  const DONE_STATUSES = ['INVOICED','CANCELLED','COMPLETED','GEFACTUREERD','BETAALD','GEANNULEERD','VERVALLEN','AFGELEVERD','KLAAR'];
  const activeWO = allWO.filter(w => !DONE_STATUSES.includes(w.status));
  document.getElementById('kpi-wo').textContent = activeWO.length;
  document.getElementById('kpi-wo-sub').textContent = `${allWO.length} werkorders totaal`;

  document.getElementById('kpi-klanten').textContent = allKlanten.length;

  const openFact = allFacturen.filter(f => ['concept','open','verstuurd','vervallen'].includes(f.payment_status));
  const openTotal = openFact.reduce((s,f) => s + parseFloat(f.total_amount||f.total||0), 0);
  document.getElementById('kpi-facturen').textContent = openFact.length;
  document.getElementById('kpi-facturen-sub').textContent = `${fmtEur(openTotal)} openstaand`;

  const openBest = allBestellingen.filter(b => !['DELIVERED','CANCELLED'].includes(b.status));
  document.getElementById('kpi-orders').textContent = openBest.length;
  document.getElementById('kpi-orders-sub').textContent = `${allBestellingen.length} bestellingen totaal`;

  // Nav badge for active WOs
  const badge = document.getElementById('nav-wo-badge');
  if (activeWO.length > 0) { badge.textContent = activeWO.length; badge.style.display = 'inline'; }

  // WO table in dashboard (last 8)
  const recent = [...allWO].sort((a,b) => new Date(b.created_at||0)-new Date(a.created_at||0)).slice(0,8);
  document.getElementById('dash-wo-tbody').innerHTML = recent.length ? recent.map(w => `
    <tr data-action-click="show" data-args-click='["werkorders",null]' style="cursor:pointer">
      <td style="font-weight:700;color:#c18e1f;font-size:12px">${esc(w.workorder_number)}</td>
      <td style="font-weight:600">${esc(w.customer_name || w.customer_id || '—')}</td>
      <td>${plateHTML(w.vehicle_info || w.license_plate)}</td>
      <td>${woStatusBadge(w.status)}</td>
      <td style="color:#9a9a9a">${esc(w.monteur_name || '—')}</td>
      <td style="color:#777;font-size:12px">${fmtDate(w.created_at)}</td>
    </tr>`).join('') : '<tr><td colspan="6" style="text-align:center;color:#555;padding:20px">Geen werkorders gevonden</td></tr>';

  // Open invoices in dashboard (max 5)
  const dashFact = allFacturen.filter(f => ['concept','open','verstuurd','vervallen'].includes(f.payment_status)).slice(0,5);
  document.getElementById('dash-facturen-list').innerHTML = dashFact.length ? dashFact.map(f => {
    const daysOpen = f.due_date ? Math.round((new Date()-new Date(f.due_date))/86400000) : 0;
    const isOverdue = daysOpen > 0;
    return `<div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid #2e2e2e">
      <div>
        <div style="font-weight:600;font-size:12px;color:#e8e0cc">${esc(f.customer_name || '—')}</div>
        <div style="font-size:10px;color:#777">${esc(f.invoice_number)}</div>
      </div>
      <div style="text-align:right">
        <div style="font-weight:700;font-size:13px;color:${isOverdue?'#991b1b':'#78350f'}">${fmtEur(f.total_amount||f.total)}</div>
        <div style="font-size:10px;color:#555">${isOverdue ? daysOpen+' dg te laat' : 'open'}</div>
      </div>
    </div>`;
  }).join('') : '<div style="color:#555;font-size:12px;text-align:center;padding:14px">Geen openstaande facturen</div>';
}

export async function loadReportingKPIs() {
  try {
    const d = await apiFetch('reports/dashboard');
    if (!d) return;

    // 1. Omzet bar chart (Chart.js)
    const MN = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec']; const labels = (d.omzet_6m || []).map(m => { const p = String(m.maand_label||'').split('-'); return p.length === 2 ? MN[parseInt(p[1],10)-1] + ' ' + p[0].slice(2) : m.maand_label; });
    const vals   = (d.omzet_6m || []).map(m => parseFloat(m.omzet_incl_btw || 0));
    const ctx    = document.getElementById('dash-omzet-chart');
    if (ctx && typeof Chart !== 'undefined') {
      if (_omzetChart) { _omzetChart.destroy(); _omzetChart = null; }
      _omzetChart = new Chart(ctx.getContext('2d'), {
        type: 'bar',
        data: {
          labels,
          datasets: [{
            label: 'Omzet incl. BTW (€)',
            data: vals,
            backgroundColor: 'rgba(193,142,31,0.70)',
            borderColor: '#c18e1f',
            borderWidth: 1.5,
            borderRadius: 4,
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { ticks: { color: '#888', font: { size: 10 } }, grid: { color: '#2e2e2e' } },
            y: {
              ticks: {
                color: '#888',
                font: { size: 10 },
                callback: v => '€' + v.toLocaleString('nl-BE'),
              },
              grid: { color: '#2e2e2e' },
            },
          },
        },
      });
    }

    // 2. Bezetting werkplaats
    const bez = d.bezetting || {};
    const elW = document.getElementById('kpi-bezetting-werken');
    const elWt = document.getElementById('kpi-bezetting-wacht');
    if (elW)  elW.textContent  = bez.werken ?? '–';
    if (elWt) elWt.textContent = bez.wacht  ?? '–';

    // 3. Gemiddelde bruto-marge
    const m   = d.marge_gemiddeld;
    const elM = document.getElementById('kpi-marge-pct');
    if (elM) elM.textContent = (m !== null && m !== undefined) ? String(m).replace('.', ',') + '%' : '–';
    const margeBadge = document.getElementById('kpi-marge-badge');
    if (margeBadge && m !== null && m !== undefined) {
      margeBadge.textContent = 'Gem. marge: ' + String(m).replace('.', ',') + '%';
      margeBadge.style.color = m >= 30 ? '#a3e635' : m >= 15 ? '#f59e0b' : '#ef4444';
    }

    // 4. Maandomzet (huidige maand)
    const hm    = d.huidige_maand;
    const elHM  = document.getElementById('kpi-maandomzet');
    const elHMS = document.getElementById('kpi-maandomzet-sub');
    if (elHM)  elHM.textContent  = hm ? fmtEur(hm.omzet_incl_btw) : '–';
    if (elHMS) elHMS.textContent = hm
      ? `${hm.aantal_facturen} facturen • ${hm.totaal_gewerkte_uren}u gewerkt`
      : 'huidige maand';

  } catch (e) {
    console.warn('Dashboard KPIs: ophalen mislukt:', e.message || e);
  }
}

window.renderDashboard = renderDashboard;
window.loadReportingKPIs = loadReportingKPIs;
