/**
 * GaragePro — Dashboard Module
 * Dashboard rendering + KPI reporting charts (Chart.js).
 *
 * @module modules/dashboard
 */

import { allWO, allKlanten, allFacturen, allBestellingen } from '../state.js';
import { apiFetch } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, woStatusBadge } from '../utils.js';
import { t } from '../i18n.js';

let _omzetChart = null;
let _chartPromise = null;
window.addEventListener('gp:logout', () => {
  if (_omzetChart) { _omzetChart.destroy(); _omzetChart = null; }
});

// Chart.js (205 KB) alleen laden als het dashboard de omzetgrafiek
// echt rendert; het loginscherm en de eerste paint wachten er niet op.
// De bestandsnaam bevat de versie, dus de immutable cache-header op
// js/vendor/ is veilig; SRI bewaakt de inhoud zoals voorheen.
function loadChartJs() {
  if (typeof Chart !== 'undefined') return Promise.resolve(true);
  if (!_chartPromise) {
    _chartPromise = new Promise(resolve => {
      const s = document.createElement('script');
      s.src = 'js/vendor/chart-4.4.4.umd.min.js';
      s.integrity = 'sha384-G436+Z2nlA8+PNoeRvWdxKbvOf8E/y+lYxqht2iBwNHTQDV5CJr3+AGVj8fGZi5t';
      s.onload = () => resolve(true);
      s.onerror = () => { _chartPromise = null; resolve(false); };
      document.head.appendChild(s);
    });
  }
  return _chartPromise;
}

export function renderDashboard() {
  const DONE_STATUSES = ['INVOICED','CANCELLED','COMPLETED','GEFACTUREERD','BETAALD','GEANNULEERD','VERVALLEN','AFGELEVERD','KLAAR'];
  const activeWO = allWO.filter(w => !DONE_STATUSES.includes(w.status));
  document.getElementById('kpi-wo').textContent = activeWO.length;
  document.getElementById('kpi-wo-sub').textContent = t('dash.woTotal', { count: allWO.length });

  document.getElementById('kpi-klanten').textContent = allKlanten.length;

  const openFact = allFacturen.filter(f => ['concept','open','verstuurd','vervallen','deels_betaald'].includes(f.payment_status));
  const openTotal = openFact.reduce((s,f) => s + (parseFloat(f.total_amount||f.total) || 0), 0);
  document.getElementById('kpi-facturen').textContent = openFact.length;
  document.getElementById('kpi-facturen-sub').textContent = t('dash.openAmount', { amount: fmtEur(openTotal) });

  const openBest = allBestellingen.filter(b => !['DELIVERED','CANCELLED'].includes(b.status));
  document.getElementById('kpi-orders').textContent = openBest.length;
  document.getElementById('kpi-orders-sub').textContent = t('dash.ordersTotal', { count: allBestellingen.length });

  // Nav badge for active WOs
  const badge = document.getElementById('nav-wo-badge');
  badge.textContent = activeWO.length;
  badge.style.display = activeWO.length > 0 ? 'inline' : 'none';

  // WO table in dashboard (last 8)
  const recent = [...allWO].sort((a,b) => new Date(b.created_at||0)-new Date(a.created_at||0)).slice(0,8);
  document.getElementById('dash-wo-tbody').innerHTML = recent.length ? recent.map(w => `
    <tr data-action-click="show" data-args-click='["werkorders",null]' class="u27">
      <td class="u343">${esc(w.workorder_number)}</td>
      <td class="u12">${esc(w.customer_name || w.customer_id || '—')}</td>
      <td>${plateHTML(w.vehicle_info || w.license_plate)}</td>
      <td>${woStatusBadge(w.status)}</td>
      <td class="u197">${esc(w.monteur_name || '—')}</td>
      <td class="u196">${fmtDate(w.created_at)}</td>
    </tr>`).join('') : `<tr><td colspan="6" class="u7">${esc(t('dash.noWorkorders'))}</td></tr>`;

  // Open invoices in dashboard (max 5)
  const dashFact = allFacturen.filter(f => ['concept','open','verstuurd','vervallen','deels_betaald'].includes(f.payment_status)).slice(0,5);
  document.getElementById('dash-facturen-list').innerHTML = dashFact.length ? dashFact.map(f => {
    const daysOpen = f.due_date ? Math.round((new Date()-new Date(f.due_date))/86400000) : 0;
    const isOverdue = daysOpen > 0;
    return `<div class="u239">
      <div>
        <div class="u339">${esc(f.customer_name || '—')}</div>
        <div class="u55">${esc(f.invoice_number)}</div>
      </div>
      <div class="u31">
        <div class="${isOverdue ? 'u528' : 'u527'}">${fmtEur(f.total_amount||f.total)}</div>
        <div class="u271">${esc(isOverdue ? t('dash.daysLate', { days: daysOpen }) : t('dash.open'))}</div>
      </div>
    </div>`;
  }).join('') : `<div class="u188">${esc(t('dash.noOpenInvoices'))}</div>`;
}

export async function loadReportingKPIs() {
  try {
    const d = await apiFetch('reports/dashboard');
    if (!d || d.success === false) return;

    // 1. Omzet bar chart (Chart.js)
    const MN = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec']; const labels = (d.omzet_6m || []).map(m => { const p = String(m.maand_label||'').split('-'); return p.length === 2 ? MN[parseInt(p[1],10)-1] + ' ' + p[0].slice(2) : m.maand_label; });
    const vals   = (d.omzet_6m || []).map(m => parseFloat(m.omzet_incl_btw) || 0);
    const ctx    = document.getElementById('dash-omzet-chart');
    if (ctx && await loadChartJs()) {
      if (_omzetChart) { _omzetChart.destroy(); _omzetChart = null; }
      _omzetChart = new Chart(ctx.getContext('2d'), {
        type: 'bar',
        data: {
          labels,
          datasets: [{
            label: t('dash.revenueLabel'),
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
      margeBadge.textContent = t('dash.avgMargin', { pct: String(m).replace('.', ',') });
      margeBadge.style.color = m >= 30 ? '#a3e635' : m >= 15 ? '#f59e0b' : '#ef4444';
    }

    // 4. Maandomzet (huidige maand)
    const hm    = d.huidige_maand;
    const elHM  = document.getElementById('kpi-maandomzet');
    const elHMS = document.getElementById('kpi-maandomzet-sub');
    if (elHM)  elHM.textContent  = hm ? fmtEur(hm.omzet_incl_btw) : '–';
    if (elHMS) elHMS.textContent = hm
      ? t('dash.invoicesWorked', { invoices: hm.aantal_facturen, hours: hm.totaal_gewerkte_uren })
      : t('dash.currentMonth');

  } catch (e) {
    console.warn('Dashboard KPIs: ophalen mislukt:', e.message || e);
  }
}

window.renderDashboard = renderDashboard;
window.loadReportingKPIs = loadReportingKPIs;
