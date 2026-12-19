/**
 * GaragePro — Facturatie Module
 * Invoice list, detail, PDF, email, create, status updates.
 *
 * @module modules/facturatie
 */

import { API, token, allWO, allKlanten, allFacturen, DATA } from '../state.js';
import { apiFetch, apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, fmtEur, invStatusBadge, vinOf, vinHTML, todayISO } from '../utils.js';
import {
  beErrorMessage, downloadResponseBlob, guardStart, guardEnd, pick,
  peppolBadge, peppolStatusOf,
} from './wetgeving.js';
import { renderQr } from '../qr.js';
import { t } from '../i18n.js';

let _factStatus = '';
export function renderFacturen(list) {
  if (list === undefined && _factStatus) {
    renderFacturen(allFacturen.filter(f => f.payment_status === _factStatus));
    return;
  }
  const fact = list || allFacturen;
  const open = fact.filter(f => ['concept','open','verstuurd','vervallen','deels_betaald'].includes(f.payment_status));
  const openTotal = open.reduce((s,f) => s + parseFloat(f.total_amount||f.total||0), 0);
  loadPeppolInbox();
  document.getElementById('fact-subtitle').textContent = t('inv.subtitle', { count: fact.length, unit: t(fact.length === 1 ? 'inv.unitOne' : 'inv.unitMany'), amount: fmtEur(openTotal) });

  document.getElementById('fact-tbody').innerHTML = fact.length ? fact.map(f => `
    <tr class="u27" data-action-click="openFactuurDetail" data-args-click='[${Number(f.id)||0}]'>
      <td class="u29">${esc(f.invoice_number)}</td>
      <td class="u28">${esc(f.customer_name || f.customer_id || '\u2014')}</td>
      <td class="u8">${fmtDate(f.issue_date)}</td>
      <td class="u4">${fmtDate(f.due_date)}</td>
      <td class="u12">${fmtEur(f.subtotal)}</td>
      <td class="u129">${fmtEur(f.total_amount||f.total)}</td>
      <td>${invStatusBadge(f.payment_status)}</td>
      <td>${peppolBadge(f) || '<span class="u186">\u2014</span>'}</td>
      <td class="u102">
        <button class="btn-g u58" data-action-click="downloadFactuurPdf" data-args-click='[${Number(f.id)||0},{"$event":1}]'>PDF</button>
        <button class="btn-g u299" data-action-click="sendFactuurEmail" data-args-click='[${Number(f.id)||0},{"$event":1}]' title="Stuur factuur per e-mail">E-mail</button>
      </td>
    </tr>`).join('') : `<tr><td colspan="9" class="u7">${esc(t('inv.none'))}</td></tr>`;
}

export function filterFacturen(s) {
  _factStatus = s || '';
  loadPeppolInbox();
  renderFacturen();
}

// GET invoices/{id}/legal: wettelijke vermeldingen, OGM, EPC-payload,
// btw per tarief en archiefinfo. Tolerant: bij fout blijft het detail
// gewoon werken met de velden uit de factuurpayload zelf.
async function fetchFactuurLegal(id) {
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}/legal`,
      {});
    if (!r.ok) return null;
    const j = await readJson(r);
    return isApiSuccess(r, j) ? (j.data || null) : null;
  } catch (_) {
    return null;
  }
}

function mergeFactuurLegal(f, legal) {
  if (!f || !legal) return f;
  f.legal = legal;
  if (legal.structured_reference) {
    f.structured_reference = f.structured_reference || legal.structured_reference;
    f.structured_communication = f.structured_communication || legal.structured_reference;
  }
  if (legal.epc_payload) f.epc_payload = f.epc_payload || legal.epc_payload;
  if (Array.isArray(legal.epc_errors)) f.epc_errors = legal.epc_errors;
  if (Array.isArray(legal.tax_breakdown) && legal.tax_breakdown.length) {
    f.vat_breakdown = legal.tax_breakdown;
  }
  if (Array.isArray(legal.legal_mentions) && legal.legal_mentions.length) {
    f.legal_mentions = legal.legal_mentions;
  }
  if (legal.archive) f.archive = legal.archive;
  if (legal.supplier?.iban) f.iban = f.iban || legal.supplier.iban;
  if (legal.peppol_status) f.peppol_status = f.peppol_status || legal.peppol_status;
  if (legal.peppol_registered !== undefined && legal.peppol_registered !== null) {
    f.peppol_registered = legal.peppol_registered;
  }
  if (legal.peppol_lookup && typeof legal.peppol_lookup === 'object') {
    f.peppol_lookup = legal.peppol_lookup;
  }
  if (legal.service_date) f.service_date = f.service_date || legal.service_date;
  if (legal.vat_regime) f.vat_regime = f.vat_regime || legal.vat_regime;
  if (legal.original_invoice_id) {
    f.original_invoice_id = f.original_invoice_id || legal.original_invoice_id;
  }
  if (legal.payment_days !== null && legal.payment_days !== undefined) {
    f.payment_days = legal.payment_days;
  }
  const legalVin = vinOf(legal);
  if (legalVin) f.vin = f.vin || legalVin;
  if (legal.license_plate) f.license_plate = f.license_plate || legal.license_plate;
  if (legal.vehicle && typeof legal.vehicle === 'object') {
    f.vehicle = f.vehicle || legal.vehicle;
  }
  return f;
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
    const [fr, lr, legal] = await Promise.all([
      apiFetchRaw(`${API}/invoices/${id}`,                              {}),
      apiFetchRaw(`${API}/invoice-lines?invoice_id=${id}&per_page=50`, {}),
      fetchFactuurLegal(id),
    ]);
    const fj = await readJson(fr);
    const lj = await readJson(lr);
    if (seq !== _factDetailSeq) return; // nieuwere factuur geopend: stale antwoord negeren
    const f = fj.data || fj.invoice || fj;
    const lines = lj.data?.items || lj.data || lj.items || (Array.isArray(lj) ? lj : []);
    if (!f || !f.id) { fdEl.innerHTML = '<div class="u70">Factuur niet gevonden.</div>'; return; }

    mergeFactuurLegal(f, legal);
    const idx = allFacturen.findIndex(x => x.id == id);
    if (idx >= 0) allFacturen[idx] = {...allFacturen[idx], ...f};

    const sub = parseFloat(f.subtotal||0);
    const vat = parseFloat(f.vat_amount||0);
    const tot = parseFloat(f.total_amount||f.total||0);
    const ps  = f.payment_status || 'concept';

    // Alleen overgangen die de backend toestaat (InvoiceController::
    // TRANSITIONS); de rest gaf alleen een 422 na de klik.
    const INV_TRANSITIONS = {
      concept: ['open', 'verstuurd', 'betaald', 'geannuleerd'],
      open: ['verstuurd', 'deels_betaald', 'betaald', 'vervallen', 'geannuleerd'],
      verstuurd: ['deels_betaald', 'betaald', 'vervallen', 'geannuleerd'],
      deels_betaald: ['betaald', 'vervallen'],
      vervallen: ['deels_betaald', 'betaald'],
      betaald: [], geannuleerd: [],
    };
    const allowedNext = INV_TRANSITIONS[ps] || [];
    const statusBtns = [
      {s:'open',         label:'Open',              clsOff:'u516'},
      {s:'betaald',      label:'\u2713 Betaald',    clsOff:'u514'},
      {s:'deels_betaald', label:'\xbd Gedeeltelijk', clsOff:'u518'},
      {s:'verstuurd',    label:'Verstuurd',         clsOff:'u516'},
      {s:'vervallen',    label:'\u26a0 Vervallen', clsOff:'u520'},
      {s:'geannuleerd',  label:'Geannuleerd',       clsOff:'u520'},
    ].filter(x => allowedNext.includes(x.s))
      .map(x => `<button data-action-click="updateFactuurStatus" data-args-click='[${Number(f.id)||0},${esc(JSON.stringify(x.s))}]' class="${x.clsOff}">${x.label}</button>`).join('');
    // Betaalmiddel + betaaldatum gaan mee bij (deels) betaald zetten:
    // payment_type belandt ook als payment_method in het kasboek.
    // Een deelbedrag kent de backend niet (geen veld in de PUT), dus
    // dat vragen we niet — maar we waarschuwen er eerlijk voor in de
    // UI in plaats van te suggereren dat het bedrag wordt bijgehouden.
    const payTypes = [
      ['overschrijving', t('inv.payTransfer')], ['bank', t('inv.payBank')],
      ['cash', t('inv.payCash')], ['kaart', t('inv.payCard')],
    ];
    const showPayRow = allowedNext.includes('betaald') || allowedNext.includes('deels_betaald');
    const payRow = showPayRow ? `<div class="gp-pay-row">
        <div class="gp-pay-field"><div class="u36">${esc(t('inv.paymentMethod'))}</div>
          <select id="fd-pay-type" class="inp u4">${payTypes.map(([v, label]) =>
            `<option value="${esc(v)}"${(f.payment_type || 'overschrijving') === v ? ' selected' : ''}>${esc(label)}</option>`).join('')}</select></div>
        <div class="gp-pay-field"><div class="u36">${esc(t('inv.paymentDate'))}</div>
          <input id="fd-paid-date" class="inp u4" type="date" value="${esc(f.paid_date || todayISO())}"></div>
        ${allowedNext.includes('deels_betaald')
          ? `<div class="gp-warn" id="fd-partial-warning" role="note">${esc(t('inv.partialNoAmountWarning'))}</div>` : ''}
      </div>` : '';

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
        <div class="card u17"><div class="u11">Betaald op</div><div class="u62">${fmtDate(f.paid_date)||'\u2014'}${f.payment_type ? ` <span class="u8">(${esc(f.payment_type)})</span>` : ''}</div></div>
        <div class="card u17"><div class="u11">Type</div><div class="u130">${esc(f.type||'factuur')}</div></div>
      </div>
      <table class="tbl u87">
        <thead><tr><th>Omschrijving</th><th class="u31">Qty</th><th class="u31">Prijs</th><th class="u31">BTW%</th><th class="u31">Totaal</th></tr></thead>
        <tbody>${lines.length ? lines.map(l => `
          <tr>
            <td>${esc(l.description||'\u2014')}</td>
            <td class="u31">${(parseFloat(l.quantity) || 1).toFixed(2)}</td>
            <td class="u31">${fmtEur(l.unit_price)}</td>
            <td class="u413">${l.vat_percentage == null ? '—' : (parseFloat(l.vat_percentage) || 0).toFixed(0) + '%'}</td>
            <td class="u416">${fmtEur(l.total)}</td>
          </tr>`).join('') : `<tr><td colspan="5" class="u405">${esc(t('inv.noLines'))}</td></tr>`}
        </tbody>
        <tfoot>
          <tr><td colspan="4" class="u145">Subtotaal</td><td class="u147">${fmtEur(sub)}</td></tr>
          <tr><td colspan="4" class="u145">BTW</td><td class="u147">${fmtEur(vat)}</td></tr>
          <tr><td colspan="4" class="u419">Totaal</td><td class="u418">${fmtEur(tot)}</td></tr>
        </tfoot>
      </table>
      ${f.notes ? `<div class="card u375">${esc(f.notes)}</div>` : ''}
      ${factuurWetgevingHTML(f, lines)}
      ${(statusBtns || ['betaald', 'deels_betaald'].includes(ps)) ? `<div class="u87">
        <div class="u288">Betaalstatus wijzigen</div>
        ${payRow}
        <div class="u103 gp-mt">${statusBtns}
        ${['betaald', 'deels_betaald'].includes(ps)
          ? `<button class="btn-g gp-touch" id="fd-reverse-payment" data-action-click="reverseFactuurPayment" data-args-click='[${Number(f.id)||0},{"$this":1}]'>${esc(t('inv.reversePayment'))}</button>` : ''}
        </div>
        <div id="fd-reverse-msg" aria-live="polite"></div>
      </div>` : ''}
      <div class="u23">
        <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-fact-detail"]'>Sluiten</button>
        <button class="btn-g u177" data-action-click="sendFactuurEmail" data-args-click='[${Number(f.id)||0},{"$event":1}]'>E-mail versturen</button>
        ${String(f.type || 'factuur').toLowerCase() !== 'creditnota'
          ? `<button class="btn-g" data-action-click="createCreditnota" data-args-click='[${Number(f.id)||0},{"$this":1}]'>Creditnota maken</button>` : ''}
        <button class="btn-p" data-action-click="downloadFactuurPdf" data-args-click='[${Number(f.id)||0},{"$event":1}]'>PDF downloaden</button>
      </div>`;
    initFactuurExtras(f);
  } catch(e) {
    if (seq === _factDetailSeq) document.getElementById('fd-content').innerHTML = `<div class="u70">${esc(networkErrorMessage(e))}</div>`;
  }
}

export async function updateFactuurStatus(id, status) {
  const body = { payment_status: status };
  if (status === 'betaald' || status === 'deels_betaald') {
    const payType = document.getElementById('fd-pay-type')?.value;
    if (payType) body.payment_type = payType;
  }
  if (status === 'betaald') {
    const paidDate = document.getElementById('fd-paid-date')?.value;
    if (paidDate) body.paid_date = paidDate;
  }
  // Eindstatussen (betaald/geannuleerd) en deelbetaling eerst
  // bevestigen met bedrag + betaalmiddel-samenvatting. Annuleren
  // van de confirm = géén request en knoppen blijven actief.
  if (['betaald', 'geannuleerd', 'deels_betaald'].includes(status)) {
    const inv = allFacturen.find(x => x.id == id) || {};
    const methodLabels = {
      overschrijving: t('inv.payTransfer'), bank: t('inv.payBank'),
      cash: t('inv.payCash'), kaart: t('inv.payCard'),
    };
    const vars = {
      invoice: inv.invoice_number || `#${id}`,
      amount: fmtEur(inv.total_amount || inv.total),
      method: methodLabels[body.payment_type] || body.payment_type || '—',
      date: body.paid_date ? fmtDate(body.paid_date) : '—',
    };
    const key = status === 'betaald' ? 'inv.confirmPaid'
      : status === 'geannuleerd' ? 'inv.confirmCancelled'
      : 'inv.confirmPartlyPaid';
    if (!confirm(t(key, vars))) return;
  }
  const btns = document.querySelectorAll('#fd-content button');
  btns.forEach(b => { b.disabled = true; });
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = allFacturen.findIndex(x => x.id == id);
      if (idx >= 0) {
        allFacturen[idx].payment_status = status;
        if (body.payment_type) allFacturen[idx].payment_type = body.payment_type;
        if (body.paid_date) allFacturen[idx].paid_date = body.paid_date;
      }
      renderFacturen();
      openFactuurDetail(id);
    } else {
      alert(t('msg.errorPrefix') + apiErrorMessage(j, t('msg.statusChangeFailed')));
      btns.forEach(b => { b.disabled = false; });
    }
  } catch(e) {
    alert(t('msg.connRetry'));
    btns.forEach(b => { b.disabled = false; });
  }
}

export async function downloadFactuurPdf(id, e) {
  if (e) e.stopPropagation();
  try {
    const r = await apiFetchRaw(`${API}/invoices/${Number(id)||0}/pdf`, {});
    if (!r.ok) { alert(t('msg.pdfUnavailable')); return; }
    if (!await downloadResponseBlob(r, `factuur-${Number(id)||0}.pdf`)) {
      alert(t('msg.pdfUnavailable'));
    }
  } catch(err) {
    console.warn('PDF download error:', err);
    alert(t('msg.pdfFailed'));
  }
}

export async function sendFactuurEmail(id, e) {
  if (e) e.stopPropagation();
  if (!confirm(t('msg.emailInvoiceConfirm'))) return;
  try {
    const btn = e?.target;
    const origText = btn?.textContent;
    if (btn) { btn.disabled = true; btn.textContent = 'Verzenden\u2026'; }
    const r = await apiFetch(`/invoices/${id}/send`, '', 'POST');
    if (btn) { btn.disabled = false; btn.textContent = origText ?? 'E-mail'; }
    if (r?.success) {
      alert(r.data?.message ?? t('msg.emailSent'));
    } else {
      alert(t('msg.errorPrefix') + (r?.error?.message ?? r?.message ?? t('msg.unknownError')));
    }
  } catch(err) {
    console.error('sendFactuurEmail error:', err);
    alert(networkErrorMessage(err));
  }
}

export function openNewFactuur(preKlantId, preWoId) {
  const klSel = document.getElementById('nfact-klant');
  klSel.innerHTML = '<option value="">\u2014 Selecteer klant \u2014</option>' +
    allKlanten.map(k => `<option value="${Number(k.id)||0}" ${k.id==preKlantId?'selected':''}>${esc(k.name)}</option>`).join('');

  const woSel = document.getElementById('nfact-wo');
  woSel.innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allWO.map(w => `<option value="${Number(w.id)||0}" ${w.id==preWoId?'selected':''}>#${w.id} ${esc(w.description||'').substring(0,30)}</option>`).join('');

  document.getElementById('nfact-type').value = 'factuur';
  document.getElementById('nfact-status').value = 'concept';
  document.getElementById('nfact-datum').value = todayISO();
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
      headers: { 'Content-Type': 'application/json' },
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

// ── Belgische wetgeving: Peppol / betaalgegevens / btw / creditnota ──
// Backend-contract (docs/BELGISCHE_WETGEVING.md):
//   GET  invoices/{id}/legal              → wettelijke velden (merge in detail)
//   POST peppol/send/{id}                 → direct versturen, status sent
//   POST peppol/queue/{id}                → klaarzetten, status queued (202)
//   POST peppol/retry/{id}                → opnieuw na failed (queued)
//   POST peppol/validate/{id}             → UBL-validatie, errors in body
//   GET  peppol/ubl/{id}?format=xml       → UBL-XML download
//   GET  peppol/incoming                  → inkomende Peppol-facturen (lijst)
//   POST peppol/incoming                  → ruwe UBL-XML als body
//   POST invoices/{id}/credit-note        → creditnota aanmaken
//   GET  invoices/archive-export          → archief-export (zip/csv)
// Factuurvelden tolerant: peppol_status|status, peppol_error,
// peppol_sent_at/delivered_at, structured_communication|ogm|
// payment_reference, epc_qr_payload|epc_payload|qr_payload,
// epc_qr_image|qr_image_url, iban, vat_breakdown, legal_mentions.

function btwPerTarief(f, lines) {
  const backend = pick(f, ['vat_breakdown', 'tax_breakdown', 'btw_per_tarief', 'vat_by_rate']);
  if (Array.isArray(backend) && backend.length) {
    return backend.map(r => ({
      rate: parseFloat(pick(r, ['rate', 'vat_percentage', 'percentage', 'tarief']) ?? 0),
      base: parseFloat(pick(r, ['base', 'taxable', 'taxable_amount', 'grondslag', 'subtotal']) ?? 0),
      vat: parseFloat(pick(r, ['vat', 'vat_amount', 'btw', 'tax_amount']) ?? 0),
    }));
  }
  const groups = new Map();
  (lines || []).forEach(l => {
    const rate = parseFloat(l.vat_percentage ?? 21);
    const base = parseFloat(pick(l, ['total_excl', 'subtotal', 'total']) ?? 0);
    const vat = l.vat_amount !== undefined && l.vat_amount !== null
      ? parseFloat(l.vat_amount) : base * rate / 100;
    const g = groups.get(rate) || { rate, base: 0, vat: 0 };
    g.base += base; g.vat += vat;
    groups.set(rate, g);
  });
  return [...groups.values()].sort((a, b) => b.rate - a.rate);
}

function factuurValidatie(f, lines, klant) {
  const meldingen = [];
  const backend = pick(f, ['validation_errors', 'peppol_errors', 'errors']);
  if (Array.isArray(backend)) {
    backend.forEach(e => meldingen.push(typeof e === 'string' ? e : (e?.message || JSON.stringify(e))));
  }
  const isBedrijf = klant && (klant.type === 'zakelijk' || klant.company_name);
  if (isBedrijf && !klant.vat_number) {
    meldingen.push('BTW-nummer van de klant ontbreekt — verplicht voor een Peppol-factuur aan een bedrijf. Vul het aan bij de klant.');
  }
  if (klant && isBedrijf && !(klant.address && klant.postal_code && klant.city)) {
    meldingen.push('Adres van de klant is onvolledig (straat, postcode, gemeente) — Peppol/UBL vereist een volledig adres.');
  }
  if (!lines.length) meldingen.push('Deze factuur heeft geen factuurlijnen.');
  return meldingen;
}

/** VIN bij een factuur: eigen/legal veld of via werkorder→voertuig. */
function vinOfFactuur(f) {
  const direct = vinOf(f);
  if (direct) return direct;
  const wo = allWO.find(w => w.id == (f.workorder_id || f.work_order_id));
  if (wo) {
    return vinOf(wo)
      || vinOf((DATA.voertuigen || []).find(v => v.id == wo.vehicle_id) || {});
  }
  return vinOf((DATA.voertuigen || []).find(v => v.id == f.vehicle_id) || {});
}
function plateOfFactuur(f) {
  if (f.license_plate) return f.license_plate;
  const wo = allWO.find(w => w.id == (f.workorder_id || f.work_order_id));
  const v = (DATA.voertuigen || []).find(x =>
    x.id == (f.vehicle_id || wo?.vehicle_id));
  return v?.license_plate || wo?.license_plate || '';
}

function factuurWetgevingHTML(f, lines) {
  const klant = allKlanten.find(k => k.id == f.customer_id);
  const peppolStatus = peppolStatusOf(f);
  const peppolError = pick(f, ['peppol_error', 'peppol_last_error', 'last_error']);
  const peppolRecipient = pick(f, ['peppol_recipient_id', 'customer_peppol_id', 'peppol_id'])
    || klant?.peppol_id;
  const peppolFirst = f.peppol_first === true || f.peppol_available === true
    || !!peppolRecipient || !!(klant && (klant.type === 'zakelijk' || klant.vat_number));
  const structured = pick(f, ['structured_communication', 'structuredCommunication', 'ogm', 'payment_reference', 'gestructureerde_mededeling']);
  const epcPayload = pick(f, ['epc_qr_payload', 'epc_payload', 'qr_payload', 'payment_qr_payload']);
  const epcImage = pick(f, ['epc_qr_image', 'qr_image_url', 'epc_qr_image_url']);
  const iban = pick(f, ['iban', 'payment_iban', 'bank_account']);
  const legal = pick(f, ['legal_mentions', 'wettelijke_vermeldingen', 'legal_text', 'mentions']);
  const legalList = Array.isArray(legal) ? legal : (legal ? [legal] : []);
  const archive = (f.archive && typeof f.archive === 'object') ? f.archive : null;
  const serviceDate = pick(f, ['service_date', 'datum_dienst']);
  const vatRegime = pick(f, ['vat_regime', 'btw_regime']);
  const buyerReference = pick(f, ['buyer_reference']);
  const orderReference = pick(f, ['purchase_order_reference']);
  const isConcept = String(f.payment_status || 'concept') === 'concept';
  const paymentDays = pick(f, ['payment_days', 'betaaltermijn_dagen']);
  const btwRows = btwPerTarief(f, lines);
  const validatie = factuurValidatie(f, lines, klant);
  const isCredit = String(f.type || '').toLowerCase() === 'creditnota';
  const originalRef = pick(f, ['original_invoice_number', 'credit_for_invoice_number', 'related_invoice_number']);

  const factVin = vinOfFactuur(f);
  const factPlate = plateOfFactuur(f);
  return `
  <div class="gp-section" aria-label="${esc(t('vin.vehicle'))}">
    <div class="gp-section-title">${esc(t('vin.vehicle'))}</div>
    <div class="gp-kv">
      ${factPlate ? `<div><div class="lbl">${esc(t('common.plate'))}</div><div>${esc(factPlate)}</div></div>` : ''}
      <div><div class="lbl">${esc(t('vin.label'))}</div><div>${vinHTML(factVin, { missing: true })}</div></div>
    </div>
  </div>
  <div class="gp-section" aria-label="Peppol">
    <div class="gp-section-title">Peppol (e-facturatie) ${peppolBadge(f)}
      ${isCredit ? '<span class="badge u68">Creditnota</span>' : ''}</div>
    ${peppolFirst && peppolStatus !== 'delivered' && peppolStatus !== 'accepted'
      ? '<div class="gp-warn">Peppol-first: deze klant lijkt een Peppol-ontvanger (bedrijf/btw-nummer). Verstuur bij voorkeur via Peppol in plaats van alleen per e-mail.</div>' : ''}
    <div class="gp-kv">
      <div><div class="lbl">Status</div><div>${peppolStatus ? esc(peppolStatus) : 'Nog niet via Peppol verstuurd'}</div></div>
      ${peppolRecipient ? `<div><div class="lbl">Peppol-ID ontvanger</div><div class="gp-mono">${esc(peppolRecipient)}</div></div>` : ''}
      ${pick(f, ['peppol_sent_at', 'sent_at']) ? `<div><div class="lbl">Verstuurd op</div><div>${fmtDate(pick(f, ['peppol_sent_at', 'sent_at']))}</div></div>` : ''}
      ${pick(f, ['peppol_delivered_at', 'delivered_at']) ? `<div><div class="lbl">Afgeleverd op</div><div>${fmtDate(pick(f, ['peppol_delivered_at', 'delivered_at']))}</div></div>` : ''}
      ${originalRef ? `<div><div class="lbl">Creditnota voor</div><div>${esc(originalRef)}</div></div>` : ''}
      <div><div class="lbl">Klantreferentie (Peppol)</div><div>${buyerReference ? esc(buyerReference) : '— ontbreekt —'}</div></div>
      <div><div class="lbl">Bestelbonnummer klant</div><div>${orderReference ? esc(orderReference) : '—'}</div></div>
      <div><div class="lbl">Peppol-registratie ontvanger</div>
        <div class="gp-peppol-lookup" id="peppol-lookup-status" aria-live="polite">Nog niet gecontroleerd</div></div>
    </div>
    ${peppolError ? `<div class="gp-err" role="alert">Peppol-fout: ${esc(peppolError)}</div>` : ''}
    ${(!buyerReference && !orderReference) ? '<div class="gp-warn" role="alert">Geen klantreferentie of bestelbonnummer: Peppol weigert de factuur dan (regel PEPPOL-EN16931-R003). Vul de referentie in die de klant opgaf.</div>' : ''}
    ${isConcept ? `<div class="gp-kv">
      <div><div class="lbl"><label for="peppol-buyer-reference">Klantreferentie</label></div>
        <input id="peppol-buyer-reference" type="text" maxlength="100" value="${esc(buyerReference || '')}" placeholder="bv. kostenplaats of contactcode"></div>
      <div><div class="lbl"><label for="peppol-order-reference">Bestelbonnummer</label></div>
        <input id="peppol-order-reference" type="text" maxlength="100" value="${esc(orderReference || '')}" placeholder="bv. PO-2026-7781"></div>
    </div>
    <div class="gp-actions">
      <button class="btn-g gp-touch" data-action-click="savePeppolReferences" data-args-click='[${Number(f.id)||0},{"$this":1}]'>Referenties opslaan</button>
    </div>` : ''}
    ${validatie.length ? `<div class="gp-warn" role="alert"><strong>Controleer vóór verzending:</strong><br>${validatie.map(esc).join('<br>')}</div>` : ''}
    <div id="peppol-actie-msg" aria-live="polite"></div>
    <div class="gp-actions">
      ${['failed', 'error', 'rejected'].includes(peppolStatus)
        ? `<button class="btn-p gp-touch" data-action-click="sendPeppolFactuur" data-args-click='[${Number(f.id)||0},{"$this":1},true]'>Opnieuw versturen via Peppol</button>`
        : `<button class="btn-p gp-touch" data-action-click="sendPeppolFactuur" data-args-click='[${Number(f.id)||0},{"$this":1},false]'>Versturen via Peppol</button>`}
      <button class="btn-g gp-touch" data-action-click="validatePeppolFactuur" data-args-click='[${Number(f.id)||0},{"$this":1}]'>UBL valideren</button>
      <button class="btn-g gp-touch" data-action-click="downloadPeppolUBL" data-args-click='[${Number(f.id)||0},{"$this":1}]'>UBL downloaden</button>
      <button class="btn-g gp-touch" data-action-click="checkPeppolLookup" data-args-click='[${Number(f.id)||0},{"$this":1}]'>Peppol-registratie controleren</button>
    </div>
  </div>
  ${(structured || epcPayload || epcImage || iban) ? `
  <div class="gp-section" aria-label="Betaalgegevens">
    <div class="gp-section-title">Betaalgegevens</div>
    <div class="gp-kv">
      ${structured ? `<div><div class="lbl">Gestructureerde mededeling</div><div class="gp-mono">${esc(structured)}</div></div>` : ''}
      ${iban ? `<div><div class="lbl">IBAN</div><div class="gp-mono">${esc(iban)}</div></div>` : ''}
      <div><div class="lbl">Te betalen</div><div>${fmtEur(f.total_amount || f.total)}</div></div>
    </div>
    ${epcPayload ? `<div class="gp-qr-wrap">
        <canvas id="epc-qr-canvas" class="gp-qr-canvas" width="220" height="220" role="img"
          aria-label="EPC-betaal-QR-code voor deze factuur"></canvas>
        <div class="gp-plate-hint">Scan met een bankapp om te betalen.<br>
          De QR wordt lokaal in de browser gemaakt uit de EPC-payload.</div>
      </div>`
      : (epcImage && /^(data:image\/|\/(?!\/))/.test(String(epcImage))
        ? `<div class="gp-actions"><img class="gp-qr" src="${esc(epcImage)}" alt="EPC-betaal-QR-code voor deze factuur"></div>` : '')}
    ${epcPayload ? `<div class="gp-actions">
      <button class="btn-g gp-touch" data-action-click="copyText" data-args-click='${esc(JSON.stringify([String(epcPayload), 'EPC QR-payload']))}'>Betaal-QR-payload kopiëren</button>
      ${structured ? `<button class="btn-g gp-touch" data-action-click="copyText" data-args-click='${esc(JSON.stringify([String(structured), 'Gestructureerde mededeling']))}'>Mededeling kopiëren</button>` : ''}
    </div>
    <details><summary class="gp-plate-hint">EPC QR-payload tonen</summary><div class="gp-mono u4">${esc(epcPayload)}</div></details>` : ''}
  </div>` : ''}
  ${betaallinkHTML(f)}
  ${btwRows.length ? `
  <div class="gp-section" aria-label="BTW per tarief">
    <div class="gp-section-title">BTW per tarief</div>
    <table class="tbl"><thead><tr><th>Tarief</th><th class="u31">Grondslag excl.</th><th class="u31">BTW</th><th class="u31">Incl.</th></tr></thead>
    <tbody>${btwRows.map(r => `<tr>
      <td>${r.rate.toFixed(0)}%</td><td class="u31">${fmtEur(r.base)}</td>
      <td class="u31">${fmtEur(r.vat)}</td><td class="u31">${fmtEur(r.base + r.vat)}</td></tr>`).join('')}
    </tbody></table>
  </div>` : ''}
  ${(legalList.length || archive || serviceDate || vatRegime) ? `
  <div class="gp-section" aria-label="Wettelijke vermeldingen">
    <div class="gp-section-title">Wettelijke vermeldingen</div>
    <div class="gp-kv">
      ${serviceDate ? `<div><div class="lbl">Datum dienst</div><div>${fmtDate(serviceDate)}</div></div>` : ''}
      ${vatRegime ? `<div><div class="lbl">Btw-regime</div><div>${esc(vatRegime)}</div></div>` : ''}
      ${paymentDays !== undefined ? `<div><div class="lbl">Betaaltermijn</div><div>${esc(paymentDays)} dagen</div></div>` : ''}
      ${archive?.retain_until ? `<div><div class="lbl">Bewaren tot (10 jaar)</div><div>${fmtDate(archive.retain_until)}</div></div>` : ''}
      ${archive?.issued_at ? `<div><div class="lbl">Uitgegeven op</div><div>${fmtDate(archive.issued_at)}</div></div>` : ''}
      ${archive?.archive_hash ? `<div><div class="lbl">Archief-hash</div><div class="gp-mono">${esc(String(archive.archive_hash).slice(0, 16))}…</div></div>` : ''}
    </div>
    ${legalList.map(m => `<div class="u4">${esc(m)}</div>`).join('')}
  </div>` : ''}`;
}

function peppolMsg(html, cls) {
  const el = document.getElementById('peppol-actie-msg');
  if (el) el.innerHTML = `<div class="${cls || 'gp-ok'}" role="status">${esc(html)}</div>`;
}

export async function sendPeppolFactuur(id, btn, isRetry) {
  const key = `peppol-send-${id}`;
  if (!guardStart(key)) return;
  if (!confirm(isRetry
    ? 'Deze factuur opnieuw via Peppol versturen?'
    : 'Deze factuur via Peppol versturen naar de klant?')) { guardEnd(key); return; }
  const orig = btn?.textContent;
  if (btn) { btn.disabled = true; btn.textContent = 'Versturen…'; }
  try {
    const endpoint = isRetry ? `peppol/retry/${id}` : `peppol/send/${id}`;
    const r = await apiFetchRaw(`${API}/${endpoint}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({}),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const status = pick(j.data || {}, ['peppol_status', 'status']) || 'queued';
      const idx = allFacturen.findIndex(x => x.id == id);
      if (idx >= 0) allFacturen[idx].peppol_status = status;
      renderFacturen();
      peppolMsg(`Peppol-verzending gestart — status: ${status}.`);
      setTimeout(() => openFactuurDetail(id), 600);
    } else {
      peppolMsg(beErrorMessage(r.status, j, 'Peppol-verzending mislukt.'), 'gp-err');
      if (btn) { btn.disabled = false; btn.textContent = orig; }
    }
  } catch (e) {
    peppolMsg(networkErrorMessage(e), 'gp-err');
    if (btn) { btn.disabled = false; btn.textContent = orig; }
  } finally { guardEnd(key); }
}

export async function savePeppolReferences(id, btn) {
  const key = `peppol-references-${id}`;
  if (!guardStart(key)) return;
  if (btn) btn.disabled = true;
  try {
    const buyer = document.getElementById('peppol-buyer-reference')?.value?.trim() || null;
    const order = document.getElementById('peppol-order-reference')?.value?.trim() || null;
    const r = await apiFetchRaw(`${API}/invoices/${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ buyer_reference: buyer, purchase_order_reference: order }),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = allFacturen.findIndex(x => x.id == id);
      if (idx >= 0) {
        allFacturen[idx].buyer_reference = buyer;
        allFacturen[idx].purchase_order_reference = order;
      }
      peppolMsg('Referenties opgeslagen.');
      setTimeout(() => openFactuurDetail(id), 600);
    } else {
      peppolMsg(beErrorMessage(r.status, j, 'Referenties opslaan mislukt.'), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    peppolMsg(networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  } finally {
    guardEnd(key);
  }
}

export async function validatePeppolFactuur(id, btn) {
  const key = `peppol-validate-${id}`;
  if (!guardStart(key)) return;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/peppol/validate/${id}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({}),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const errors = pick(j.data || {}, ['errors', 'validation_errors']) || [];
      if (Array.isArray(errors) && errors.length) {
        peppolMsg('UBL-validatie: ' + errors.map(e => typeof e === 'string' ? e : (e?.message || '')).filter(Boolean).join('; '), 'gp-warn');
      } else {
        peppolMsg('Interne UBL-validatie geslaagd. Dit is geen Schematron- of Access-Point-controle; echte verzending kan nog geweigerd worden.');
      }
    } else {
      peppolMsg(beErrorMessage(r.status, j, 'UBL-validatie mislukt.'), r.status === 422 ? 'gp-warn' : 'gp-err');
    }
  } catch (e) {
    peppolMsg(networkErrorMessage(e), 'gp-err');
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

export async function downloadPeppolUBL(id, btn) {
  const key = `peppol-ubl-${id}`;
  if (!guardStart(key)) return;
  if (btn) btn.disabled = true;
  try {
    // Zonder ?format=xml geeft de backend JSON {xml, filename} terug;
    // voor een echte .xml-download is format=xml nodig.
    const r = await apiFetchRaw(`${API}/peppol/ubl/${id}?format=xml`,
      {});
    if (!r.ok) {
      const j = await readJson(r);
      peppolMsg(beErrorMessage(r.status, j, 'UBL-download mislukt.'), 'gp-err');
      return;
    }
    const downloaded = await downloadResponseBlob(r, `factuur-${Number(id)||0}-peppol.xml`);
    peppolMsg(downloaded ? 'UBL-bestand gedownload.' : 'UBL-download mislukt.',
      downloaded ? 'gp-ok' : 'gp-err');
  } catch (e) {
    peppolMsg(networkErrorMessage(e), 'gp-err');
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

export async function createCreditnota(id, btn) {
  const key = `creditnota-${id}`;
  if (!guardStart(key)) return;
  if (!confirm(t('msg.creditConfirm'))) {
    guardEnd(key); return;
  }
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}/credit-note`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({}),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const credit = j.data?.invoice || j.data || {};
      if (credit.id) allFacturen.unshift({ type: 'creditnota', ...credit });
      renderFacturen();
      alert(t('msg.creditCreated', { nr: credit.invoice_number || '' }).trim());
      if (credit.id) openFactuurDetail(credit.id);
    } else {
      alert(beErrorMessage(r.status, j, t('msg.creditFailed')));
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    alert(networkErrorMessage(e));
    if (btn) btn.disabled = false;
  } finally { guardEnd(key); }
}

export async function exportFacturenArchief(btn) {
  const key = 'facturen-archief';
  if (!guardStart(key)) return;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/invoices/archive-export`,
      {});
    if (!r.ok) {
      const j = await readJson(r);
      alert(beErrorMessage(r.status, j, t('msg.archiveFailed')));
      return;
    }
    const type = r.headers.get('content-type') || '';
    const ext = type.includes('zip') ? 'zip' : type.includes('csv') ? 'csv' : 'zip';
    await downloadResponseBlob(r, `facturen-archief.${ext}`);
  } catch (e) {
    alert(networkErrorMessage(e));
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

// Inkomende Peppol-facturen: sectie alleen tonen als het endpoint
// bestaat (404 = nog niet gebouwd → sectie blijft verborgen).
let _peppolInboxAt = 0;
let _peppolInboxBusy = false;
export async function loadPeppolInbox(force = false) {
  const el = document.getElementById('peppol-inbox');
  if (!el || _peppolInboxBusy) return;
  if (!force && Date.now() - _peppolInboxAt < 60_000) return;
  _peppolInboxBusy = true;
  try {
    const r = await apiFetchRaw(`${API}/peppol/incoming?per_page=20`,
      {});
    _peppolInboxAt = Date.now();
    if (r.status === 404 || r.status === 403) { el.classList.add('hidden'); return; }
    if (!r.ok) { el.classList.add('hidden'); return; }
    const j = await readJson(r);
    const items = j.data?.items || j.data || j.items || [];
    const list = Array.isArray(items) ? items : [];
    el.classList.remove('hidden');
    el.innerHTML = `
      <div class="gp-section-title">Inkomende Peppol-facturen (${list.length})</div>
      ${list.length ? `<table class="tbl"><thead><tr><th>Leverancier</th><th>Nummer</th><th>Datum</th><th class="u31">Totaal</th><th>Status</th></tr></thead>
      <tbody>${list.map(x => `<tr>
        <td>${esc(pick(x, ['supplier_name', 'sender_name', 'supplier', 'sender']) || '—')}</td>
        <td>${esc(pick(x, ['invoice_number', 'number', 'document_id']) || '—')}</td>
        <td>${fmtDate(pick(x, ['issue_date', 'received_at', 'date']))}</td>
        <td class="u31">${fmtEur(pick(x, ['total_amount', 'total', 'amount']))}</td>
        <td>${esc(pick(x, ['status', 'peppol_status']) || 'ontvangen')}</td>
      </tr>`).join('')}</tbody></table>`
      : '<div class="gp-plate-hint">Nog geen inkomende Peppol-facturen ontvangen.</div>'}
      <div class="gp-actions">
        <label class="lbl" for="peppol-ubl-file">UBL-factuur importeren (.xml)</label>
        <input id="peppol-ubl-file" class="inp" type="file" accept=".xml,application/xml,text/xml">
        <button class="btn-g gp-touch" data-action-click="importPeppolUBL" data-args-click='[{"$this":1}]'>Importeren</button>
      </div>
      <div id="peppol-inbox-msg" aria-live="polite"></div>`;
  } catch (_) {
    el.classList.add('hidden');
  } finally { _peppolInboxBusy = false; }
}

export async function importPeppolUBL(btn) {
  const key = 'peppol-import';
  if (!guardStart(key)) return;
  const input = document.getElementById('peppol-ubl-file');
  const msg = document.getElementById('peppol-inbox-msg');
  const file = input?.files?.[0];
  if (!file) {
    if (msg) msg.innerHTML = '<div class="gp-warn" role="alert">Kies eerst een UBL-bestand (.xml).</div>';
    guardEnd(key); return;
  }
  // Client-limieten spiegelen de server (UBL-parse max 2 MB).
  const ublExt = file.name.split('.').pop().toLowerCase();
  if (ublExt !== 'xml'
      || (file.type && !['application/xml', 'text/xml'].includes(file.type))) {
    if (msg) msg.innerHTML = '<div class="gp-warn" role="alert">Alleen een UBL-bestand (.xml) is toegestaan.</div>';
    guardEnd(key); return;
  }
  if (file.size <= 0 || file.size > 2_000_000) {
    if (msg) msg.innerHTML = '<div class="gp-warn" role="alert">UBL-bestand is leeg of te groot (max 2 MB).</div>';
    guardEnd(key); return;
  }
  if (btn) btn.disabled = true;
  try {
    // Backend verwacht de ruwe UBL-XML als body (of JSON {xml}).
    const xml = await file.text();
    const r = await apiFetchRaw(`${API}/peppol/incoming`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/xml' },
      body: xml,
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      if (msg) msg.innerHTML = '<div class="gp-ok" role="status">UBL-factuur geïmporteerd.</div>';
      _peppolInboxAt = 0;
      setTimeout(() => loadPeppolInbox(true), 400);
    } else if (msg) {
      msg.innerHTML = `<div class="gp-err" role="alert">${esc(beErrorMessage(r.status, j, 'Import mislukt — is dit een geldige UBL-factuur?'))}</div>`;
    }
  } catch (e) {
    if (msg) msg.innerHTML = `<div class="gp-err" role="alert">${esc(networkErrorMessage(e))}</div>`;
  } finally {
    guardEnd(key);
    if (btn) btn.disabled = false;
  }
}

// ── Betaallink + EPC-QR + Peppol-lookup ───────────────────────────
// Contracten:
//   POST   invoices/{id}/payment-link -> {url, token_expires_at}
//   DELETE invoices/{id}/payment-link -> intrekken
//   GET    invoices/{id}/peppol-lookup -> {registered:true|false|null}
//          (fallback: peppol/lookup?vat=..)
// Antwoorden mogen in {success,data:{...}} verpakt zitten.

const _paymentLinks = Object.create(null);      // invoiceId -> {url, expires}
const _peppolLookupCache = Object.create(null); // vat/peppol-id -> true|false|null
window.addEventListener('gp:logout', () => {
  Object.keys(_paymentLinks).forEach(k => delete _paymentLinks[k]);
  Object.keys(_peppolLookupCache).forEach(k => delete _peppolLookupCache[k]);
});

function betaallinkHTML(f) {
  return `
  <div class="gp-section" aria-label="Betaallink">
    <div class="gp-section-title">Betaallink voor de klant</div>
    <div class="gp-plate-hint">Een anonieme link waarmee de klant deze factuur kan
      bekijken en betalen (QR + gestructureerde mededeling), zonder in te loggen.
      Wie de link heeft, kan ze gebruiken — deel ze alleen met de klant.</div>
    <div id="betaallink-state" aria-live="polite"></div>
    <div class="gp-actions">
      <button class="btn-p gp-touch" data-action-click="generatePaymentLink" data-args-click='[${Number(f.id)||0},{"$this":1}]'>Betaallink genereren</button>
      <button class="btn-g gp-touch" id="betaallink-copy" data-action-click="copyPaymentLink" data-args-click='[${Number(f.id)||0}]'>Link kopiëren</button>
      <button class="btn-g gp-touch" id="betaallink-revoke" data-action-click="revokePaymentLink" data-args-click='[${Number(f.id)||0},{"$this":1}]'>Link intrekken</button>
    </div>
  </div>`;
}

function normalizePaymentUrl(data) {
  // Alleen same-origin paden accepteren en het token altijd in het
  // fragment (#token=) zetten: nooit in query/pad (logs/Referer) en
  // nooit een externe URL uit een API-response overnemen.
  const tokenValue = pick(data, ['token', 'payment_token']);
  let url = pick(data, ['url', 'payment_url', 'link']);
  let token = tokenValue ? String(tokenValue) : '';
  if (url) {
    url = String(url).trim();
    try {
      const u = new URL(url, window.location.origin);
      if (u.origin !== window.location.origin
          || (u.protocol !== 'http:' && u.protocol !== 'https:')) return '';
      if (!token) {
        const hashParams = new URLSearchParams(u.hash.replace(/^#/, ''));
        token = hashParams.get('token') || hashParams.get('t')
          || u.searchParams.get('token') || u.searchParams.get('t') || '';
        const betaal = u.pathname.match(/^\/(?:betaal|app\/payment(?:\.html)?)\/([^/?#]+)$/);
        if (!token && betaal) token = decodeURIComponent(betaal[1]);
      }
    } catch (_) { return ''; }
  }
  if (!token) return '';
  return `${window.location.origin}/app/payment.html#token=${encodeURIComponent(token)}`;
}

function renderPaymentLinkState(id) {
  const el = document.getElementById('betaallink-state');
  if (!el) return;
  const link = _paymentLinks[id];
  const copyBtn = document.getElementById('betaallink-copy');
  const revokeBtn = document.getElementById('betaallink-revoke');
  if (copyBtn) copyBtn.disabled = !link?.url;
  if (revokeBtn) revokeBtn.disabled = !link?.url;
  if (!link?.url) {
    el.innerHTML = '<div class="gp-plate-hint">Nog geen betaallink gegenereerd in deze sessie.</div>';
    return;
  }
  el.innerHTML = `
    <div class="gp-ok" role="status">Betaallink actief${link.expires
      ? ` — geldig tot ${esc(fmtDate(link.expires))}` : ''}.</div>
    <div class="gp-mono gp-payment-link-url">${esc(link.url)}</div>`;
}

export async function generatePaymentLink(id, btn) {
  const key = `betaallink-${id}`;
  if (!guardStart(key)) return;
  if (btn) { btn.disabled = true; btn.textContent = 'Genereren…'; }
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}/payment-link`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({}),
    });
    const j = await readJson(r);
    const data = j.data ?? j ?? {};
    const url = normalizePaymentUrl(data);
    if (isApiSuccess(r, j) && url) {
      _paymentLinks[id] = {
        url,
        expires: pick(data, ['token_expires_at', 'expires_at', 'expires']),
      };
      renderPaymentLinkState(id);
    } else {
      const el = document.getElementById('betaallink-state');
      if (el) el.innerHTML = `<div class="gp-err" role="alert">${esc(
        isApiSuccess(r, j)
          ? 'De server gaf geen bruikbare betaallink terug.'
          : beErrorMessage(r.status, j, 'Betaallink genereren mislukt.'))}</div>`;
    }
  } catch (e) {
    const el = document.getElementById('betaallink-state');
    if (el) el.innerHTML = `<div class="gp-err" role="alert">${esc(networkErrorMessage(e))}</div>`;
  } finally {
    guardEnd(key);
    if (btn) { btn.disabled = false; btn.textContent = 'Betaallink genereren'; }
  }
}

export async function copyPaymentLink(id) {
  const link = _paymentLinks[id];
  if (!link?.url) return;
  try {
    await navigator.clipboard.writeText(link.url);
    const el = document.getElementById('betaallink-state');
    if (el) {
      const note = document.createElement('div');
      note.className = 'gp-ok';
      note.setAttribute('role', 'status');
      note.textContent = 'Betaallink gekopieerd.';
      el.appendChild(note);
    }
  } catch (_) {
    prompt('Betaallink — kopieer handmatig:', link.url);
  }
}

export async function revokePaymentLink(id, btn) {
  const key = `betaallink-revoke-${id}`;
  if (!guardStart(key)) return;
  if (!confirm(t('msg.revokeLinkConfirm'))) {
    guardEnd(key);
    return;
  }
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/invoices/${id}/payment-link`, {
      method: 'DELETE',
      
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j) || r.status === 404) {
      delete _paymentLinks[id];
      renderPaymentLinkState(id);
      const el = document.getElementById('betaallink-state');
      if (el) el.innerHTML = '<div class="gp-warn" role="status">Betaallink ingetrokken.</div>';
    } else {
      alert(beErrorMessage(r.status, j, t('msg.revokeLinkFailed')));
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    alert(networkErrorMessage(e));
    if (btn) btn.disabled = false;
  } finally { guardEnd(key); }
}

function peppolLookupLabel(registered) {
  if (registered === true) return '✓ Geregistreerd op Peppol';
  if (registered === false) return '✗ Niet geregistreerd op Peppol';
  return '? Onbekend';
}

function setPeppolLookupText(text) {
  const el = document.getElementById('peppol-lookup-status');
  if (el) el.textContent = text;
}

export async function checkPeppolLookup(id, btn, force = true) {
  const f = allFacturen.find(x => x.id == id) || {};
  const klant = allKlanten.find(k => k.id == f.customer_id);
  // Backend kan het antwoord al in de factuur/legal-payload meegeven.
  const known = f.peppol_registered ?? f.peppol_lookup?.registered
    ?? klant?.peppol_registered ?? klant?.peppol_lookup?.registered;
  if (known !== undefined && known !== null && !force) {
    setPeppolLookupText(peppolLookupLabel(known === true));
    return;
  }
  const vat = klant?.vat_number || f.customer_vat_number || '';
  const cacheKey = `factuur-${id}`;
  if (!force && cacheKey in _peppolLookupCache) {
    setPeppolLookupText(peppolLookupLabel(_peppolLookupCache[cacheKey]));
    return;
  }
  // Eerder in deze sessie 403 gekregen (rol zonder peppol.lookup):
  // niet opnieuw proberen bij elke factuur die opent, en de knop
  // blijft uitgeschakeld met een eerlijke melding.
  if (_peppolLookupCache.__forbidden) {
    setPeppolLookupText('? Onbekend — geen toegang tot de Peppol-lookup voor jouw rol');
    if (btn) btn.disabled = true;
    return;
  }
  setPeppolLookupText('Controleren…');
  if (btn) btn.disabled = true;
  try {
    // Primair: lookup op factuurniveau (backend kent de klant);
    // fallback op btw-nummer als dat endpoint er niet is.
    let r = await apiFetchRaw(`${API}/invoices/${id}/peppol-lookup`,
      {});
    if (r.status === 404 && vat) {
      r = await apiFetchRaw(`${API}/peppol/lookup?vat=${encodeURIComponent(vat)}`,
        {});
    }
    const j = await readJson(r);
    const data = j.data ?? j ?? {};
    if (isApiSuccess(r, j) && 'registered' in data) {
      const registered = data.registered === true ? true
        : data.registered === false ? false : null;
      _peppolLookupCache[cacheKey] = registered;
      setPeppolLookupText(peppolLookupLabel(registered));
    } else if (r.status === 403) {
      // Geen permissie (peppol.lookup): opnieuw proberen helpt niet.
      // Onthoud het voor de sessie zodat de auto-check bij het openen
      // van een factuur geen 403 blijft herhalen.
      _peppolLookupCache.__forbidden = true;
      setPeppolLookupText('? Onbekend — geen toegang tot de Peppol-lookup voor jouw rol');
      if (btn) btn.dataset.peppolForbidden = '1';
    } else {
      // Eerlijk onbekend: een mislukte lookup is géén "niet geregistreerd".
      setPeppolLookupText(r.status === 404
        ? '? Onbekend — lookup nog niet beschikbaar op de server'
        : r.status === 429
          ? '? Onbekend — te veel lookups, wacht even en probeer opnieuw'
          : '? Onbekend — lookup mislukt, probeer opnieuw');
    }
  } catch (_) {
    setPeppolLookupText('? Onbekend — lookup mislukt, probeer opnieuw');
  } finally {
    // Bij 403 blijft de knop uit: de rol mag de lookup niet doen.
    if (btn) btn.disabled = !!btn.dataset.peppolForbidden;
  }
}

function initFactuurExtras(f) {
  const epcPayload = pick(f, ['epc_qr_payload', 'epc_payload', 'qr_payload', 'payment_qr_payload']);
  const canvas = document.getElementById('epc-qr-canvas');
  if (canvas && epcPayload) {
    renderQr(canvas, epcPayload).then(ok => {
      if (!ok) canvas.classList.add('hidden');
    });
  }
  // Bestaande link uit de payload (als backend die meegeeft) tonen.
  const existing = normalizePaymentUrl({
    url: pick(f, ['payment_link_url', 'payment_url']),
  });
  if (existing && !_paymentLinks[f.id]) {
    _paymentLinks[f.id] = {
      url: existing,
      expires: pick(f, ['payment_link_expires_at', 'token_expires_at']),
    };
  }
  renderPaymentLinkState(f.id);
  checkPeppolLookup(f.id, null, false);
}


// ── GP-080: betaling terugdraaien (correctie met auditspoor) ──────
// Voorkeurscontract (backend-expert): POST invoices/{id}/reverse-payment
//   {reason} -> factuur weer 'open', paid_date/payment_type gewist,
//   kasboek-tegenboeking + audit-log met reden. Zolang dat endpoint
//   ontbreekt (404/405) valt de UI terug op PUT invoices/{id}
//   {payment_status:'open', payment_reversal_reason: reason}; weigert
//   de server ook dat (422, huidige TRANSITIONS betaald->[betaald]),
//   dan tonen we die melding eerlijk en verandert er niets lokaal.
export async function reverseFactuurPayment(id, btn) {
  const inv = allFacturen.find(x => x.id == id) || {};
  const methodLabels = {
    overschrijving: t('inv.payTransfer'), bank: t('inv.payBank'),
    cash: t('inv.payCash'), kaart: t('inv.payCard'),
  };
  if (!confirm(t('inv.reverseConfirm', {
    invoice: inv.invoice_number || ('#' + id),
    amount: fmtEur(inv.total_amount || inv.total),
    date: inv.paid_date ? fmtDate(inv.paid_date) : '—',
    method: methodLabels[inv.payment_type] || inv.payment_type || '—',
  }))) return;
  const reason = (prompt(t('inv.reverseReason')) || '').trim();
  const msg = document.getElementById('fd-reverse-msg');
  const showMsg = (html, cls) => {
    if (msg) msg.innerHTML = `<div class="${cls || 'gp-ok'}" role="status">${esc(html)}</div>`;
  };
  if (!reason) { showMsg(t('inv.reverseReasonRequired'), 'gp-warn'); return; }
  if (btn) btn.disabled = true;
  try {
    let r = await apiFetchRaw(`${API}/invoices/${id}/reverse-payment`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ reason }),
    });
    let j = await readJson(r);
    if (r.status === 404 || r.status === 405) {
      r = await apiFetchRaw(`${API}/invoices/${id}`, {
        method: 'PUT', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ payment_status: 'open', payment_reversal_reason: reason }),
      });
      j = await readJson(r);
      // Onbekend veld geweigerd? Dan zonder reden-veld opnieuw, zodat
      // een backend die alleen de transitie opent ook werkt.
      if (!isApiSuccess(r, j) && r.status === 422
          && /payment_reversal_reason|onbekend/i.test(apiErrorMessage(j, ''))) {
        r = await apiFetchRaw(`${API}/invoices/${id}`, {
          method: 'PUT', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ payment_status: 'open' }),
        });
        j = await readJson(r);
      }
    }
    if (isApiSuccess(r, j)) {
      const idx = allFacturen.findIndex(x => x.id == id);
      if (idx >= 0) {
        allFacturen[idx].payment_status = j.data?.payment_status || 'open';
        allFacturen[idx].paid_date = j.data?.paid_date ?? null;
      }
      renderFacturen();
      openFactuurDetail(id);
      setTimeout(() => {
        const m = document.getElementById('fd-reverse-msg');
        if (m) m.innerHTML = `<div class="gp-ok" role="status">${esc(t('inv.reverseDone'))}</div>`;
      }, 300);
    } else {
      showMsg(t('inv.reverseFailed', {
        error: apiErrorMessage(j, t('msg.unknownError')),
      }), 'gp-err');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    showMsg(networkErrorMessage(e), 'gp-err');
    if (btn) btn.disabled = false;
  }
}

// Register globals
window.renderFacturen = renderFacturen;
window.filterFacturen = filterFacturen;
window.openFactuurDetail = openFactuurDetail;
window.updateFactuurStatus = updateFactuurStatus;
window.reverseFactuurPayment = reverseFactuurPayment;
window.downloadFactuurPdf = downloadFactuurPdf;
window.sendFactuurEmail = sendFactuurEmail;
window.openNewFactuur = openNewFactuur;
window.nfactCalcTotal = nfactCalcTotal;
window.saveNewFactuur = saveNewFactuur;
window.sendPeppolFactuur = sendPeppolFactuur;
window.validatePeppolFactuur = validatePeppolFactuur;
  window.savePeppolReferences = savePeppolReferences;
window.downloadPeppolUBL = downloadPeppolUBL;
window.createCreditnota = createCreditnota;
window.exportFacturenArchief = exportFacturenArchief;
window.importPeppolUBL = importPeppolUBL;
window.loadPeppolInbox = loadPeppolInbox;
window.generatePaymentLink = generatePaymentLink;
window.copyPaymentLink = copyPaymentLink;
window.revokePaymentLink = revokePaymentLink;
window.checkPeppolLookup = checkPeppolLookup;
window.normalizePaymentUrl = normalizePaymentUrl;
