/**
 * GaragePro — Facturatie Module
 * Invoice list, detail, PDF, email, create, status updates.
 *
 * @module modules/facturatie
 */

import { API, token, allWO, allKlanten, allFacturen } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw } from '../api.js';
import { esc, fmtDate, fmtEur, invStatusBadge } from '../utils.js';

export function renderFacturen(list) {
  const fact = list || allFacturen;
  const open = fact.filter(f => ['concept','open','verstuurd','vervallen','deels_betaald'].includes(f.payment_status));
  const openTotal = open.reduce((s,f) => s + parseFloat(f.total_amount||f.total||0), 0);
  document.getElementById('fact-subtitle').textContent = `${fact.length} ${fact.length === 1 ? 'factuur' : 'facturen'} \xb7 Open: ${fmtEur(openTotal)}`;

  document.getElementById('fact-tbody').innerHTML = fact.length ? fact.map(f => `
    <tr style="cursor:pointer" data-action-click="openFactuurDetail" data-args-click='[${f.id}]'>
      <td style="font-weight:700;color:#c18e1f">${esc(f.invoice_number)}</td>
      <td style="font-weight:500">${esc(f.customer_name || f.customer_id || '\u2014')}</td>
      <td style="font-size:12px;color:#777">${fmtDate(f.issue_date)}</td>
      <td style="font-size:12px">${fmtDate(f.due_date)}</td>
      <td style="font-weight:600">${fmtEur(f.subtotal)}</td>
      <td style="font-weight:700">${fmtEur(f.total_amount||f.total)}</td>
      <td>${invStatusBadge(f.payment_status)}</td>
      <td style="display:flex;gap:4px">
        <button class="btn-g" style="font-size:11px;padding:4px 8px" data-action-click="downloadFactuurPdf" data-args-click='[${f.id},{"$event":1}]'>PDF</button>
        <button class="btn-g" style="font-size:11px;padding:4px 8px;background:#e0f2fe;color:#0369a1" data-action-click="sendFactuurEmail" data-args-click='[${f.id},{"$event":1}]' title="Stuur factuur per e-mail">E-mail</button>
      </td>
    </tr>`).join('') : '<tr><td colspan="8" style="text-align:center;color:#555;padding:20px">Geen facturen</td></tr>';
}

export function filterFacturen(s) {
  renderFacturen(s ? allFacturen.filter(f => f.payment_status === s) : allFacturen);
}

export async function openFactuurDetail(id) {
  if (!id) return;
  const mo  = document.getElementById('mo-fact-detail');
  const fdEl = document.getElementById('fd-content');
  fdEl.innerHTML = '<div style="text-align:center;padding:40px"><div class="spin" style="margin:0 auto 10px"></div>Laden\u2026</div>';
  mo.classList.remove('hidden');
  try {
    const [fr, lr] = await Promise.all([
      apiFetchRaw(`${API}/invoices/${id}`,                              {headers:{Authorization:`Bearer ${token}`}}),
      apiFetchRaw(`${API}/invoice-lines?invoice_id=${id}&per_page=50`, {headers:{Authorization:`Bearer ${token}`}})
    ]);
    const fj = await fr.json();
    const lj = await lr.json();
    const f = fj.data || fj.invoice || fj;
    const lines = lj.data?.items || lj.data || lj.items || (Array.isArray(lj) ? lj : []);
    if (!f || !f.id) { fdEl.innerHTML = '<div style="color:#ef4444;padding:20px">Factuur niet gevonden.</div>'; return; }

    const idx = allFacturen.findIndex(x => x.id == id);
    if (idx >= 0) allFacturen[idx] = {...allFacturen[idx], ...f};

    const sub = parseFloat(f.subtotal||0);
    const vat = parseFloat(f.vat_amount||0);
    const tot = parseFloat(f.total_amount||f.total||0);
    const ps  = f.payment_status || 'concept';

    const statusBtns = [
      {s:'betaald',      label:'\u2713 Betaald',      col:'#16a34a', bg:'#f0fdf4'},
      {s:'deels_betaald', label:'\xbd Gedeeltelijk',   col:'#b45309', bg:'#fffbeb'},
      {s:'verstuurd',    label:'Verstuurd',     col:'#1d4ed8', bg:'#eff6ff'},
      {s:'vervallen',    label:'\u26a0 Vervallen',     col:'#dc2626', bg:'#fef2f2'},
    ].map(x => `<button data-action-click="updateFactuurStatus" data-args-click='[${f.id},"${x.s}"]' style="font-size:11px;padding:4px 10px;border-radius:6px;border:1px solid ${x.col}33;background:${ps===x.s?x.bg:'transparent'};color:${x.col};cursor:pointer;font-weight:${ps===x.s?700:400}">${x.label}</button>`).join('');

    fdEl.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px;padding-right:30px">
        <div>
          <div style="font-size:20px;font-weight:800;color:#e8e0cc">${esc(f.invoice_number||'Factuur #'+id)}</div>
          <div style="font-size:13px;color:#9a9a9a;margin-top:4px">${esc(f.customer_name||'\u2014')}</div>
        </div>
        <div>${invStatusBadge(ps)}</div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px">
        <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Factuurdatum</div><div style="font-weight:700;margin-top:3px;font-size:13px">${fmtDate(f.issue_date)}</div></div>
        <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Vervaldatum</div><div style="font-weight:700;margin-top:3px;font-size:13px">${fmtDate(f.due_date)}</div></div>
        <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Betaald op</div><div style="font-weight:700;margin-top:3px;font-size:13px">${fmtDate(f.paid_date)||'\u2014'}</div></div>
        <div class="card" style="padding:10px;text-align:center"><div style="font-size:10px;color:#777;text-transform:uppercase">Type</div><div style="font-weight:700;margin-top:3px;text-transform:capitalize">${esc(f.type||'factuur')}</div></div>
      </div>
      <table class="tbl" style="margin-bottom:16px">
        <thead><tr><th>Omschrijving</th><th style="text-align:right">Qty</th><th style="text-align:right">Prijs</th><th style="text-align:right">BTW%</th><th style="text-align:right">Totaal</th></tr></thead>
        <tbody>${lines.length ? lines.map(l => `
          <tr>
            <td>${esc(l.description||'\u2014')}</td>
            <td style="text-align:right">${parseFloat(l.quantity||1).toFixed(2)}</td>
            <td style="text-align:right">${fmtEur(l.unit_price)}</td>
            <td style="text-align:right;color:#777">${parseFloat(l.vat_percentage ?? 21).toFixed(0)}%</td>
            <td style="text-align:right;font-weight:600">${fmtEur(l.total)}</td>
          </tr>`).join('') : '<tr><td colspan="5" style="text-align:center;color:#555;padding:16px">Geen factuurlijnen</td></tr>'}
        </tbody>
        <tfoot>
          <tr><td colspan="4" style="text-align:right;font-size:12px;color:#777;padding:5px 10px">Subtotaal</td><td style="text-align:right;padding:5px 10px">${fmtEur(sub)}</td></tr>
          <tr><td colspan="4" style="text-align:right;font-size:12px;color:#777;padding:5px 10px">BTW</td><td style="text-align:right;padding:5px 10px">${fmtEur(vat)}</td></tr>
          <tr><td colspan="4" style="text-align:right;font-weight:800;padding:6px 10px">Totaal</td><td style="text-align:right;font-weight:800;font-size:16px;color:#c18e1f;padding:6px 10px">${fmtEur(tot)}</td></tr>
        </tfoot>
      </table>
      ${f.notes ? `<div class="card" style="padding:10px 12px;margin-bottom:14px;font-size:12px;color:#aaa">${esc(f.notes)}</div>` : ''}
      <div style="margin-bottom:16px">
        <div style="font-size:11px;color:#777;margin-bottom:6px;text-transform:uppercase">Betaalstatus wijzigen</div>
        <div style="display:flex;gap:6px;flex-wrap:wrap">${statusBtns}</div>
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-fact-detail"]'>Sluiten</button>
        <button class="btn-g" style="background:#e0f2fe;color:#0369a1" data-action-click="sendFactuurEmail" data-args-click='[${f.id},{"$event":1}]'>E-mail versturen</button>
        <button class="btn-p" data-action-click="downloadFactuurPdf" data-args-click='[${f.id},{"$event":1}]'>PDF downloaden</button>
      </div>`;
  } catch(e) {
    document.getElementById('fd-content').innerHTML = `<div style="color:#ef4444;padding:20px">Fout: ${e.message}</div>`;
  }
}

export async function updateFactuurStatus(id, status) {
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}`, {
      method: 'PUT',
      headers:{Authorization:`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify({payment_status: status})
    });
    const j = await r.json();
    if (j.success || r.ok) {
      const idx = allFacturen.findIndex(x => x.id == id);
      if (idx >= 0) allFacturen[idx].payment_status = status;
      renderFacturen();
      openFactuurDetail(id);
    } else {
      alert('Fout: ' + apiErrorMessage(j, 'Kon status niet wijzigen'));
    }
  } catch(e) { alert('Verbindingsfout: ' + e.message); }
}

export async function downloadFactuurPdf(id, e) {
  if (e) e.stopPropagation();
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}/pdf`, {headers:{'Authorization':`Bearer ${token}`}});
    if (!r.ok) { alert('PDF niet beschikbaar'); return; }
    const blob = await r.blob();
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href     = url;
    a.download = `factuur-${id}.pdf`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 5000);
  } catch(err) {
    console.warn('PDF download error:', err);
    alert('PDF download mislukt');
  }
}

export async function sendFactuurEmail(id, e) {
  if (e) e.stopPropagation();
  if (!confirm('Factuur per e-mail versturen naar de klant?')) return;
  try {
    const btn = e?.target;
    const origText = btn?.textContent;
    if (btn) { btn.disabled = true; btn.textContent = 'Verzenden\u2026'; }
    const r = await apiFetch(`/invoices/${id}/send`, '', 'POST');
    if (btn) { btn.disabled = false; btn.textContent = origText ?? 'E-mail'; }
    if (r?.success) {
      alert(r.data?.message ?? 'E-mail verstuurd!');
    } else {
      alert('Fout: ' + (r?.error?.message ?? r?.message ?? 'Onbekende fout'));
    }
  } catch(err) {
    console.error('sendFactuurEmail error:', err);
    alert('Fout bij versturen: ' + err.message);
  }
}

export function openNewFactuur(preKlantId, preWoId) {
  const klSel = document.getElementById('nfact-klant');
  klSel.innerHTML = '<option value="">\u2014 Selecteer klant \u2014</option>' +
    allKlanten.map(k => `<option value="${k.id}" ${k.id==preKlantId?'selected':''}>${esc(k.name)}</option>`).join('');

  const woSel = document.getElementById('nfact-wo');
  woSel.innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allWO.map(w => `<option value="${w.id}" ${w.id==preWoId?'selected':''}>#${w.id} ${esc(w.description||'').substring(0,30)}</option>`).join('');

  document.getElementById('nfact-type').value = 'factuur';
  document.getElementById('nfact-status').value = 'concept';
  document.getElementById('nfact-datum').value = new Date().toISOString().slice(0,10);
  document.getElementById('nfact-verval').value = '';
  document.getElementById('nfact-excl').value = '';
  document.getElementById('nfact-btw').value = '';
  document.getElementById('nfact-total').value = '';
  document.getElementById('nfact-note').value = '';
  document.getElementById('nfact-err').style.display = 'none';
  document.getElementById('nfact-save-btn').disabled = false;
  document.getElementById('nfact-save-btn').textContent = 'Factuur aanmaken';
  document.getElementById('mo-new-fact').classList.remove('hidden');
}

export function nfactCalcTotal() {
  const excl = parseFloat(document.getElementById('nfact-excl').value) || 0;
  const btw  = parseFloat(document.getElementById('nfact-btw').value)  || 0;
  document.getElementById('nfact-total').value = (excl + btw).toFixed(2);
}

export async function saveNewFactuur() {
  const errEl = document.getElementById('nfact-err');
  const btn   = document.getElementById('nfact-save-btn');
  errEl.style.display = 'none';

  const klantId = document.getElementById('nfact-klant').value;
  const type    = document.getElementById('nfact-type').value;
  const issueDate = document.getElementById('nfact-datum').value;
  const dueDate = document.getElementById('nfact-verval').value;
  if (!klantId) { errEl.textContent = 'Klant is verplicht'; errEl.style.display = 'block'; return; }
  if (!type)    { errEl.textContent = 'Type is verplicht';  errEl.style.display = 'block'; return; }

  const klant = allKlanten.find(k => k.id == klantId);
  const woId  = document.getElementById('nfact-wo').value || undefined;
  const excl  = parseFloat(document.getElementById('nfact-excl').value) || 0;
  const btw   = parseFloat(document.getElementById('nfact-btw').value)  || 0;
  if (excl < 0 || btw < 0) { errEl.textContent = 'Bedragen mogen niet negatief zijn'; errEl.style.display = 'block'; return; }
  if (issueDate && dueDate && dueDate < issueDate) { errEl.textContent = 'Vervaldatum moet gelijk of na factuurdatum liggen'; errEl.style.display = 'block'; return; }
  const total = excl + btw;

  const payload = {
    customer_id:    parseInt(klantId),
    type,
    payment_status: document.getElementById('nfact-status').value,
    issue_date:     document.getElementById('nfact-datum').value || undefined,
    due_date:       document.getElementById('nfact-verval').value || undefined,
    subtotal:       excl || undefined,
    vat_amount:     btw  || undefined,
    total:          total || undefined,
    notes:          document.getElementById('nfact-note').value.trim() || undefined,
  };
  if (woId) payload.workorder_id = parseInt(woId);
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Aanmaken\u2026';
  try {
    const r = await apiFetchRaw(`${API}/invoices`, {
      method: 'POST',
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
      const saved = j.data || j.invoice || {};
      allFacturen.unshift({
        id:             saved.id || Date.now(),
        invoice_number: saved.invoice_number || 'NIEUW',
        customer_name:  klant ? klant.name : '',
        customer_id:    klantId,
        payment_status: payload.payment_status,
        issue_date:     payload.issue_date,
        due_date:       payload.due_date,
        subtotal:       excl,
        vat_amount:     btw,
        total_amount:   total,
        total:          total,
        type,
        ...saved,
      });
      renderFacturen();
      window.closeModal('mo-new-fact');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Factuur aanmaken';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = 'Factuur aanmaken';
  }
}

// Register globals
window.renderFacturen = renderFacturen;
window.filterFacturen = filterFacturen;
window.openFactuurDetail = openFactuurDetail;
window.updateFactuurStatus = updateFactuurStatus;
window.downloadFactuurPdf = downloadFactuurPdf;
window.sendFactuurEmail = sendFactuurEmail;
window.openNewFactuur = openNewFactuur;
window.nfactCalcTotal = nfactCalcTotal;
window.saveNewFactuur = saveNewFactuur;
