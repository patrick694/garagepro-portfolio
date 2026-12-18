/**
 * GaragePro — Statistieken Module
 * KPI cards + breakdowns from loaded state and reports/dashboard.
 *
 * @module modules/statistieken
 */

import { allWO, allKlanten, allFacturen, allLeveranciers } from '../state.js';
import { apiFetch } from '../api.js';
import { esc, fmtEur } from '../utils.js';

const LABELS = { OPEN: 'Ontvangen', WAITING_APPROVAL: 'Wacht goedkeuring', IN_PROGRESS: 'In behandeling', WAITING_PARTS: 'Wacht onderdelen', COMPLETED: 'Klaar', INVOICED: 'Gefactureerd', CANCELLED: 'Geannuleerd', concept: 'Concept', open: 'Open', verstuurd: 'Verstuurd', deels_betaald: 'Deels betaald', betaald: 'Betaald', vervallen: 'Vervallen', geannuleerd: 'Geannuleerd' };

function countBy(rows, key) {
  const out = {};
  rows.forEach(r => { const k = r[key] || 'onbekend'; out[k] = (out[k] || 0) + 1; });
  return Object.entries(out).sort((a, b) => b[1] - a[1]);
}

function table(title, rows) {
  const body = rows.length
    ? rows.map(([k, v]) => `<tr><td>${esc(LABELS[k] || String(k))}</td><td style="text-align:right;font-weight:700">${esc(String(v))}</td></tr>`).join('')
    : '<tr><td colspan="2" style="color:#555">Geen data</td></tr>';
  return `<div class="card" style="padding:14px"><div style="font-size:10px;font-weight:700;color:#777;text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px">${esc(title)}</div><table class="tbl"><tbody>${body}</tbody></table></div>`;
}

export async function updateStats() {
  const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
  set('stat-wo', allWO.length);
  set('stat-klanten', allKlanten.length);
  set('stat-fact', allFacturen.length);
  set('stat-lev', allLeveranciers.length);

  const open = allFacturen.filter(f => ['concept', 'open', 'verstuurd', 'deels_betaald', 'vervallen'].includes(f.payment_status));
  const openTotal = open.reduce((s, f) => s + parseFloat(f.total || f.total_amount || 0), 0);
  const paid = allFacturen.filter(f => f.payment_status === 'betaald');
  const paidTotal = paid.reduce((s, f) => s + parseFloat(f.total || f.total_amount || 0), 0);

  let extra = [];
  try {
    const d = await apiFetch('reports/dashboard');
    if (d) {
      if (d.huidige_maand) extra.push(['Maandomzet', fmtEur(d.huidige_maand.omzet_incl_btw)]);
      if (d.marge_gemiddeld !== null && d.marge_gemiddeld !== undefined) extra.push(['Gem. marge', d.marge_gemiddeld + '%']);
      if (d.bezetting) extra.push(['Bezetting werken / wacht', `${d.bezetting.werken} / ${d.bezetting.wacht}`]);
      (d.omzet_6m || []).forEach(m => extra.push([`Omzet ${m.maand_label}`, fmtEur(m.omzet_incl_btw)]));
    }
  } catch (e) { /* KPI cards still work without reporting */ }

  // Vaste container die elke keer opnieuw gevuld wordt; de oude code
  // verving .ph door outerHTML, waarna statistieken bevroren.
  let box = document.getElementById('stat-tables');
  if (!box) {
    const ph = document.querySelector('#statistieken .ph');
    if (!ph) return;
    box = document.createElement('div');
    box.id = 'stat-tables';
    ph.replaceWith(box);
  }
  box.innerHTML = `<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px">
      ${table('Werkorders per status', countBy(allWO, 'status'))}
      ${table('Facturen per status', countBy(allFacturen, 'payment_status'))}
      ${table('Financieel', [['Betaald', fmtEur(paidTotal)], ['Openstaand', fmtEur(openTotal)], ...extra])}
    </div>`;
}

window.updateStats = updateStats;
