/**
 * GaragePro — Facturatie Module
 * Invoice list, detail, PDF, email, create, status updates.
 *
 * @module modules/facturatie
 */

import { API, token, allWO, allKlanten, allFacturen } from '../state.js';
import { apiFetch, apiFetchMeta, apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, fmtEur, invStatusBadge } from '../utils.js';

export function renderFacturen(list) {
  const fact = list || allFacturen;
  const open = fact.filter(f => ['concept','open','verstuurd','vervallen','deels_betaald'].includes(f.payment_status));
  const openTotal = open.reduce((s,f) => s + parseFloat(f.total_amount||f.total||0), 0);
  document.getElementById('fact-subtitle').textContent = `${fact.length} ${fact.length === 1 ? 'factuur' : 'facturen'} \xb7 Open: ${fmtEur(openTotal)}`;

  document.getElementById('fact-tbody').innerHTML = fact.length ? fact.map(f => `
    <tr class="u27" data-action-click="openFactuurDetail" data-args-click='[${f.id}]'>
      <td class="u29">${esc(f.invoice_number)}</td>
      <td class="u28">${esc(f.customer_name || f.customer_id || '\u2014')}</td>
      <td class="u8">${fmtDate(f.issue_date)}</td>
      <td class="u4">${fmtDate(f.due_date)}</td>
      <td class="u12">${fmtEur(f.subtotal)}</td>
      <td class="u129">${fmtEur(f.total_amount||f.total)}</td>
      <td>${invStatusBadge(f.payment_status)}</td>
      <td class="u102">
        <button class="btn-g u58" data-action-click="downloadFactuurPdf" data-args-click='[${f.id},{"$event":1}]'>PDF</button>
        <button class="btn-g u299" data-action-click="sendFactuurEmail" data-args-click='[${f.id},{"$event":1}]' title="Stuur factuur per e-mail">E-mail</button>
      </td>
    </tr>`).join('') : '<tr><td colspan="8" class="u7">Geen facturen</td></tr>';
}

export function filterFacturen(s) {
  renderFacturen(s ? allFacturen.filter(f => f.payment_status === s) : allFacturen);
}

let _factDetailSeq = 0;
export async function openFactuurDetail(id) {
  if (!id) return;
  const seq = ++_factDetailSeq;
  const mo  = document.getElementById('mo-fact-detail');
  const fdEl = document.getElementById('fd-content');
  fdEl.innerHTML = '<div class="u42"><div class="spin u30"></div>Laden\u2026</div>';
  window.openModal('mo-fact-detail');
  try {
    const [fr, lr] = await Promise.all([
      apiFetchRaw(`${API}/invoices/${id}`,                              {headers:{Authorization:`Bearer ${token}`}}),
      apiFetchRaw(`${API}/invoice-lines?invoice_id=${id}&per_page=50`, {headers:{Authorization:`Bearer ${token}`}})
    ]);
    const fj = await readJson(fr);
    const lj = await readJson(lr);
    if (seq !== _factDetailSeq) return; // nieuwere factuur geopend: stale antwoord negeren
    const f = fj.data || fj.invoice || fj;
    const lines = lj.data?.items || lj.data || lj.items || (Array.isArray(lj) ? lj : []);
    if (!f || !f.id) { fdEl.innerHTML = '<div class="u70">Factuur niet gevonden.</div>'; return; }

    const idx = allFacturen.findIndex(x => x.id == id);
    if (idx >= 0) allFacturen[idx] = {...allFacturen[idx], ...f};

    const sub = parseFloat(f.subtotal||0);
    const vat = parseFloat(f.vat_amount||0);
    const tot = parseFloat(f.total_amount||f.total||0);
    const ps  = f.payment_status || 'concept';

    const statusBtns = [
      {s:'betaald',      label:'\u2713 Betaald',    clsOn:'u513', clsOff:'u514'},
      {s:'deels_betaald', label:'\xbd Gedeeltelijk', clsOn:'u517', clsOff:'u518'},
      {s:'verstuurd',    label:'Verstuurd',   clsOn:'u515', clsOff:'u516'},
      {s:'vervallen',    label:'\u26a0 Vervallen',   clsOn:'u519', clsOff:'u520'},
    ].map(x => `<button data-action-click="updateFactuurStatus" data-args-click='[${f.id},"${x.s}"]' class="${ps===x.s ? x.clsOn : x.clsOff}">${x.label}</button>`).join('');

    fdEl.innerHTML = `
      <div class="u106">
        <div>
          <div class="u59">${esc(f.invoice_number||'Factuur #'+id)}</div>
          <div class="u126">${esc(f.customer_name||'\u2014')}</div>
        </div>
        <div>${invStatusBadge(ps)}</div>
      </div>
      <div class="u73">
        <div class="card u17"><div class="u11">Factuurdatum</div><div class="u62">${fmtDate(f.issue_date)}</div></div>
        <div class="card u17"><div class="u11">Vervaldatum</div><div class="u62">${fmtDate(f.due_date)}</div></div>
        <div class="card u17"><div class="u11">Betaald op</div><div class="u62">${fmtDate(f.paid_date)||'\u2014'}</div></div>
        <div class="card u17"><div class="u11">Type</div><div class="u130">${esc(f.type||'factuur')}</div></div>
      </div>
      <table class="tbl u87">
        <thead><tr><th>Omschrijving</th><th class="u31">Qty</th><th class="u31">Prijs</th><th class="u31">BTW%</th><th class="u31">Totaal</th></tr></thead>
        <tbody>${lines.length ? lines.map(l => `
          <tr>
            <td>${esc(l.description||'\u2014')}</td>
            <td class="u31">${parseFloat(l.quantity||1).toFixed(2)}</td>
            <td class="u31">${fmtEur(l.unit_price)}</td>
            <td class="u413">${parseFloat(l.vat_percentage ?? 21).toFixed(0)}%</td>
            <td class="u416">${fmtEur(l.total)}</td>
          </tr>`).join('') : '<tr><td colspan="5" class="u405">Geen factuurlijnen</td></tr>'}
        </tbody>
        <tfoot>
          <tr><td colspan="4" class="u145">Subtotaal</td><td class="u147">${fmtEur(sub)}</td></tr>
          <tr><td colspan="4" class="u145">BTW</td><td class="u147">${fmtEur(vat)}</td></tr>
          <tr><td colspan="4" class="u419">Totaal</td><td class="u418">${fmtEur(tot)}</td></tr>
        </tfoot>
      </table>
      ${f.notes ? `<div class="card u375">${esc(f.notes)}</div>` : ''}
      <div class="u87">
        <div class="u288">Betaalstatus wijzigen</div>
        <div class="u103">${statusBtns}</div>
      </div>
      <div class="u23">
        <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-fact-detail"]'>Sluiten</button>
        <button class="btn-g u177" data-action-click="sendFactuurEmail" data-args-click='[${f.id},{"$event":1}]'>E-mail versturen</button>
        <button class="btn-p" data-action-click="downloadFactuurPdf" data-args-click='[${f.id},{"$event":1}]'>PDF downloaden</button>
      </div>`;
  } catch(e) {
    if (seq === _factDetailSeq) document.getElementById('fd-content').innerHTML = `<div class="u70">${esc(networkErrorMessage(e))}</div>`;
  }
}

export async function updateFactuurStatus(id, status) {
  const btns = document.querySelectorAll('#fd-content button');
  btns.forEach(b => { b.disabled = true; });
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}`, {
      method: 'PUT',
      headers:{Authorization:`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify({payment_status: status})
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = allFacturen.findIndex(x => x.id == id);
      if (idx >= 0) allFacturen[idx].payment_status = status;
      renderFacturen();
      openFactuurDetail(id);
    } else {
      alert('Fout: ' + apiErrorMessage(j, 'Kon status niet wijzigen'));
      btns.forEach(b => { b.disabled = false; });
    }
  } catch(e) {
    alert('Verbindingsfout — probeer opnieuw');
    btns.forEach(b => { b.disabled = false; });
  }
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
    alert(networkErrorMessage(err));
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
  window.openModal('mo-new-fact');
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
  if (!(excl > 0)) { errEl.textContent = 'Bedrag excl. BTW moet groter dan 0 zijn'; errEl.style.display = 'block'; document.getElementById('nfact-excl').focus(); return; }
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
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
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
    errEl.textContent = networkErrorMessage(e);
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
