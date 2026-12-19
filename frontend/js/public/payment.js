/**
 * GaragePro — Publieke betaalpagina (anoniem, token in de URL)
 *
 * Contract: POST /api/v1/public/payment {token} ->
 *   {invoice_number, amount_due, currency, structured_communication,
 *    epc_payload, status, due_date, company_name}
 * (iban/beneficiary_name worden tolerant meegenomen als de API ze
 * ooit meegeeft; anders komen ze uit de EPC-payload zelf.)
 * (eventueel verpakt in {success,data:{...}}).
 *
 * Bewust géén Authorization-header en géén klantgegevens op deze
 * pagina: wie de link heeft, ziet alleen wat nodig is om te betalen.
 * Ongeldig/verlopen token (404/410) en andere fouten krijgen een
 * nette NL/FR/EN-melding zonder interne details.
 *
 * @module public/payment
 */

import { t, applyI18n, setLang, currentLang } from '../i18n.js';
import { esc, fmtDate } from '../utils.js';
import { renderQr } from '../qr.js';

const API = '/api/v1';
let _data = null;
let _state = 'loading'; // loading | ok | invalid | error | notoken

function tokenFromUrl() {
  // Voorkeur: fragment (#token=…) — komt niet in serverlogs/Referer.
  // Direct strippen zodat het token niet in de adresbalk/historie blijft.
  if (location.hash.length > 1) {
    const hash = location.hash.slice(1);
    const hashParams = new URLSearchParams(hash);
    const fromHash = (hashParams.get('token') || hashParams.get('t')
      || (hash.includes('=') ? '' : hash)).trim();
    if (fromHash) {
      try { history.replaceState(null, '', location.pathname + location.search); } catch (_) {}
      return fromHash;
    }
  }
  // Tolerant: oude query-links blijven werken, ook gestript.
  const params = new URLSearchParams(location.search);
  const fromQuery = params.get('token') || params.get('t');
  if (fromQuery) {
    try {
      params.delete('token'); params.delete('t');
      const q = params.toString();
      history.replaceState(null, '', location.pathname + (q ? '?' + q : ''));
    } catch (_) {}
    return fromQuery.trim();
  }
  // Pad-vorm /app/payment/<token> als de server dat ooit serveert.
  const parts = location.pathname.split('/').filter(Boolean);
  const last = parts[parts.length - 1];
  if (last && last !== 'payment.html' && last !== 'payment' && last !== 'betaal') {
    try { history.replaceState(null, '', '/app/payment.html'); } catch (_) {}
    return decodeURIComponent(last);
  }
  return '';
}

function fmtAmount(amount, currency) {
  const n = parseFloat(amount);
  if (Number.isNaN(n)) return '—';
  const locale = { nl: 'nl-BE', fr: 'fr-BE', en: 'en-GB' }[currentLang()] || 'nl-BE';
  try {
    return new Intl.NumberFormat(locale, {
      style: 'currency', currency: currency || 'EUR',
    }).format(n);
  } catch (_) {
    return `€ ${n.toFixed(2)}`;
  }
}

const PAID_STATUSES = ['betaald', 'paid', 'afgehandeld', 'completed'];

// Statuscode van de server is NL (verstuurd/vervallen/...): vertaal
// voor FR/EN in plaats van de kale code te tonen.
const STATUS_KEYS = {
  open: 'payment.statusOpen', verstuurd: 'payment.statusSent',
  betaald: 'payment.statusPaid', paid: 'payment.statusPaid',
  vervallen: 'payment.statusOverdue', deels_betaald: 'payment.statusPartlyPaid',
  concept: 'payment.statusConcept', geannuleerd: 'payment.statusCancelled',
};
function statusLabel(status) {
  const key = STATUS_KEYS[String(status || '').toLowerCase()];
  return key ? t(key) : String(status || '');
}

// Eind-/conceptstatussen zijn nooit betaalbaar, ook niet als een
// eerder aangemaakte link nog een EPC-payload/bedrag meekrijgt:
// dan géén QR, géén mededeling en géén IBAN tonen (FE-02).
const CANCELLED_STATUSES = ['geannuleerd', 'cancelled', 'canceled'];
const CONCEPT_STATUSES = ['concept', 'draft'];

// IBAN alleen tonen als hij echt klopt (mod-97): nooit een
// verzonnen of verminkt rekeningnummer als betaalfallback tonen.
function validIban(raw) {
  const iban = String(raw || '').replace(/\s+/g, '').toUpperCase();
  if (!/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/.test(iban)) return '';
  const rearranged = iban.slice(4) + iban.slice(0, 4);
  let rest = 0;
  for (const ch of rearranged) {
    const digits = ch >= 'A' && ch <= 'Z' ? String(ch.charCodeAt(0) - 55) : ch;
    for (const d of digits) rest = (rest * 10 + Number(d)) % 97;
  }
  return rest === 1 ? iban : '';
}
function formatIban(iban) {
  return iban.replace(/(.{4})/g, '$1 ').trim();
}

// EPC (BCD/002/1/SCT/BIC/begunstigde/IBAN/bedrag/…): begunstigde en
// IBAN eruit halen als handmatige-overschrijving-fallback naast de QR.
function parseEpc(payload) {
  const lines = String(payload || '').split(/\r?\n/);
  if (lines[0] !== 'BCD' || lines.length < 7) return {};
  return { beneficiary: (lines[5] || '').trim(), iban: validIban(lines[6]) };
}

function bindCopy(btnId, text, msgId, sourceId) {
  document.getElementById(btnId)?.addEventListener('click', async () => {
    const msgEl = document.getElementById(msgId);
    try {
      await navigator.clipboard.writeText(text);
      if (msgEl) msgEl.innerHTML = `<div class="gp-ok" role="status">${esc(t('common.copied'))}</div>`;
    } catch (_) {
      // Clipboard geblokkeerd: selecteer de tekst zodat kopiëren handmatig kan.
      const node = document.getElementById(sourceId);
      if (node) {
        const range = document.createRange();
        range.selectNodeContents(node);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
      }
    }
  });
}

async function render() {
  const el = document.getElementById('pay-content');
  if (!el) return;
  if (_state === 'loading') {
    el.innerHTML = `<div class="u42"><div class="spin u30"></div>${esc(t('common.loading'))}</div>`;
    return;
  }
  if (_state === 'notoken') {
    el.innerHTML = `<div class="gp-err" role="alert"><strong>${esc(t('payment.invalidTitle'))}</strong><br>${esc(t('payment.noToken'))}</div>`;
    return;
  }
  if (_state === 'invalid') {
    el.innerHTML = `<div class="gp-err" role="alert"><strong>${esc(t('payment.invalidTitle'))}</strong><br>${esc(t('payment.invalidText'))}</div>`;
    return;
  }
  if (_state === 'error' || !_data) {
    el.innerHTML = `<div class="gp-err" role="alert">${esc(t('payment.loadError'))}</div>`;
    return;
  }

  const d = _data;
  const status = String(d.status || '').toLowerCase();
  const paid = PAID_STATUSES.includes(status);
  const cancelled = CANCELLED_STATUSES.includes(status);
  const concept = CONCEPT_STATUSES.includes(status);
  const notPayable = cancelled || concept;
  const structured = d.structured_communication || d.structured_reference || d.ogm || '';
  // Betaalgegevens alleen voor betaalbare facturen: API-veld wint,
  // anders uit de EPC-payload; geen geldige IBAN = geen fallback-IBAN.
  const epc = notPayable || paid ? {} : parseEpc(d.epc_payload);
  const iban = notPayable || paid ? ''
    : validIban(d.iban || d.creditor_iban || d.beneficiary_iban || epc.iban);
  const beneficiary = iban
    ? String(d.beneficiary_name || d.beneficiary || d.account_holder
        || epc.beneficiary || d.company_name || '').trim()
    : '';
  const showManual = !paid && !notPayable && !!(iban || structured);
  el.innerHTML = `
    ${d.company_name ? `<div class="gp-public-company">${esc(d.company_name)}</div>` : ''}
    <div class="gp-kv">
      <div><div class="lbl">${esc(t('payment.invoice'))}</div>
        <div class="gp-public-strong">${esc(d.invoice_number || '—')}</div></div>
      ${notPayable ? '' : `<div><div class="lbl">${esc(t('payment.amountDue'))}</div>
        <div class="gp-public-amount">${esc(fmtAmount(d.amount_due ?? d.amount ?? d.total, d.currency))}</div></div>`}
      ${d.due_date && !notPayable ? `<div><div class="lbl">${esc(t('payment.dueDate'))}</div>
        <div>${esc(fmtDate(d.due_date))}</div></div>` : ''}
      ${d.status ? `<div><div class="lbl">${esc(t('payment.status'))}</div>
        <div>${esc(statusLabel(d.status))}</div></div>` : ''}
    </div>
    ${paid ? `<div class="gp-ok" role="status">${esc(t('payment.paid'))}</div>` : ''}
    ${cancelled ? `<div class="gp-err" role="alert">${esc(t('payment.notPayableCancelled'))}</div>` : ''}
    ${concept ? `<div class="gp-warn" role="alert">${esc(t('payment.notPayableConcept'))}</div>` : ''}
    ${!paid && !notPayable && d.epc_payload ? `
      <div class="gp-qr-wrap gp-qr-center">
        <canvas id="pay-qr" class="gp-qr-canvas" width="220" height="220" role="img"
          aria-label="${esc(t('payment.qrAlt'))}"></canvas>
      </div>
      <p class="gp-public-intro gp-center">${esc(t('payment.scanQr'))}</p>` : ''}
    ${showManual ? `
      <div class="gp-section">
        <div class="gp-section-title">${esc(t('payment.manualTransfer'))}</div>
        <div class="gp-kv">
          ${beneficiary ? `<div><div class="lbl">${esc(t('payment.beneficiary'))}</div>
            <div class="gp-public-strong">${esc(beneficiary)}</div></div>` : ''}
          ${iban ? `<div><div class="lbl">${esc(t('payment.iban'))}</div>
            <div class="gp-mono gp-public-strong" id="pay-iban">${esc(formatIban(iban))}</div></div>` : ''}
          ${structured ? `<div><div class="lbl">${esc(t('payment.structured'))}</div>
            <div class="gp-mono gp-public-strong" id="pay-structured">${esc(structured)}</div></div>` : ''}
        </div>
        <div class="gp-actions">
          ${iban ? `<button type="button" class="btn-g gp-touch" id="pay-copy-iban">${esc(t('payment.copyIban'))}</button>` : ''}
          ${structured ? `<button type="button" class="btn-g gp-touch" id="pay-copy">${esc(t('payment.copyStructured'))}</button>` : ''}
        </div>
        <div id="pay-copy-msg" aria-live="polite"></div>
      </div>` : ''}`;

  if (!paid && !notPayable && d.epc_payload) {
    const ok = await renderQr(document.getElementById('pay-qr'), d.epc_payload);
    if (!ok) document.getElementById('pay-qr')?.classList.add('hidden');
  }
  if (iban) bindCopy('pay-copy-iban', iban, 'pay-copy-msg', 'pay-iban');
  if (structured && showManual) bindCopy('pay-copy', structured, 'pay-copy-msg', 'pay-structured');
}

async function load() {
  const token = tokenFromUrl();
  if (!token) { _state = 'notoken'; render(); return; }
  _state = 'loading';
  render();
  try {
    // Token in de POST-body, nooit in het URL-pad (logs/Referer).
    const r = await fetch(`${API}/public/payment`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ token }),
      signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(20_000) : undefined,
    });
    const j = await r.json().catch(() => null);
    if (r.status === 404 || r.status === 410 || r.status === 401 || r.status === 403) {
      _state = 'invalid';
    } else if (!r.ok || j?.success === false) {
      _state = 'error';
    } else {
      _data = j?.data ?? j;
      _state = _data ? 'ok' : 'error';
    }
  } catch (_) {
    _state = 'error';
  }
  render();
}

document.getElementById('pay-lang')?.addEventListener('change', e => setLang(e.target.value));
window.addEventListener('gp:lang-change', () => render());
applyI18n();
load();
