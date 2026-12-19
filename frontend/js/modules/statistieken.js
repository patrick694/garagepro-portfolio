/**
 * GaragePro — Statistieken Module
 * KPI cards + breakdowns from loaded state and reports/dashboard.
 *
 * @module modules/statistieken
 */

import { allWO, allKlanten, allFacturen, allLeveranciers } from '../state.js';
import { apiFetch } from '../api.js';
import { esc, fmtEur, woStatusLabel } from '../utils.js';
import { t } from '../i18n.js';

// Statuslabels in de gekozen taal: WO via woStatusLabel,
// factuurstatussen via de payment.status*-sleutels.
const INV_LABEL_KEYS = { concept: 'payment.statusConcept', open: 'payment.statusOpen', verstuurd: 'payment.statusSent', deels_betaald: 'payment.statusPartlyPaid', betaald: 'payment.statusPaid', vervallen: 'payment.statusOverdue', geannuleerd: 'payment.statusCancelled' };
function statusLabel(k) {
  if (INV_LABEL_KEYS[k]) return t(INV_LABEL_KEYS[k]);
  return woStatusLabel(k);
}

function countBy(rows, key) {
  const out = Object.create(null);
  rows.forEach(r => { const k = r[key] || 'onbekend'; out[k] = (out[k] || 0) + 1; });
  return Object.entries(out).sort((a, b) => b[1] - a[1]);
}

function table(title, rows) {
  const body = rows.length
    ? rows.map(([k, v]) => `<tr><td>${esc(statusLabel(k))}</td><td class="u417">${esc(String(v))}</td></tr>`).join('')
    : `<tr><td colspan="2" class="u94">${esc(t('stats.noData'))}</td></tr>`;
  return `<div class="card u22"><div class="u280">${esc(title)}</div><table class="tbl"><tbody>${body}</tbody></table></div>`;
}

export async function updateStats() {
  const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
  set('stat-wo', allWO.length);
  set('stat-klanten', allKlanten.length);
  set('stat-fact', allFacturen.length);
  set('stat-lev', allLeveranciers.length);

  const open = allFacturen.filter(f => ['concept', 'open', 'verstuurd', 'deels_betaald', 'vervallen'].includes(f.payment_status));
  const openTotal = open.reduce((s, f) => s + (parseFloat(f.total || f.total_amount) || 0), 0);
  const paid = allFacturen.filter(f => f.payment_status === 'betaald');
  const paidTotal = paid.reduce((s, f) => s + (parseFloat(f.total || f.total_amount) || 0), 0);

  let extra = [];
  try {
    const d = await apiFetch('reports/dashboard');
    if (d && d.success !== false) {
      if (d.huidige_maand) extra.push([t('stats.monthRevenue'), fmtEur(d.huidige_maand.omzet_incl_btw)]);
      if (d.marge_gemiddeld !== null && d.marge_gemiddeld !== undefined) extra.push([t('stats.avgMargin'), d.marge_gemiddeld + '%']);
      if (d.bezetting) extra.push([t('stats.occupancy'), `${d.bezetting.werken} / ${d.bezetting.wacht}`]);
      (d.omzet_6m || []).forEach(m => extra.push([t('stats.revenueMonth', { month: m.maand_label }), fmtEur(m.omzet_incl_btw)]));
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
  box.innerHTML = `<div class="u111">
      ${table(t('stats.woPerStatus'), countBy(allWO, 'status'))}
      ${table(t('stats.invPerStatus'), countBy(allFacturen, 'payment_status'))}
      ${table(t('stats.financial'), [[t('common.paid'), fmtEur(paidTotal)], [t('common.outstanding'), fmtEur(openTotal)], ...extra])}
    </div>`;
}

window.updateStats = updateStats;
