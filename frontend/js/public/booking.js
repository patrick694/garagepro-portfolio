/**
 * GaragePro — Publieke online boeking (anoniem)
 *
 * Contract:
 *   GET  /api/v1/public/booking/slots?date=YYYY-MM-DD
 *        -> {date, slots:[{start,end,available}]}
 *   POST /api/v1/public/booking
 *        {date,start,name,email,phone,license_plate,service,notes,website}
 *        -> 201 {booking_id,status:'pending'} | 409 | 422 | 429
 * (antwoorden eventueel verpakt in {success,data:{...}})
 *
 * Anti-spam zonder captcha-dienst: verborgen honeypot-veld
 * ('website', zie booking.html), minimale invultijd en de
 * server-side rate-limit (429 wordt netjes getoond). De afspraak is
 * altijd 'pending' tot de garage bevestigt — dat zegt de UI ook.
 *
 * @module public/booking
 */

import { t, applyI18n, setLang, currentLang } from '../i18n.js';
import { esc, isValidEmailAddress } from '../utils.js';

const API = '/api/v1';
const MIN_FILL_MS = 1500;
const _loadedAt = Date.now();
let _slots = [];
let _selectedStart = '';
let _slotsState = 'loading'; // loading | ok | error | disabled
let _submitting = false;

const $ = id => document.getElementById(id);

function isoDate(d) {
  const p = n => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

function msg(html, cls = 'gp-err') {
  const el = $('book-msg');
  if (el) el.innerHTML = html ? `<div class="${cls}" role="alert">${esc(html)}</div>` : '';
}

function slotLabel(slot) {
  const start = String(slot.start || '').slice(0, 5);
  const end = slot.end ? String(slot.end).slice(0, 5) : '';
  return end ? `${start}–${end}` : start;
}

function renderSlots() {
  const el = $('book-slots');
  if (!el) return;
  if (_slotsState === 'loading') {
    el.innerHTML = `<div class="gp-plate-hint">${esc(t('common.loading'))}</div>`;
    return;
  }
  if (_slotsState === 'error') {
    el.innerHTML = `<div class="gp-warn" role="alert">${esc(t('booking.slotsUnavailable'))}</div>`;
    return;
  }
  if (_slotsState === 'disabled') {
    // booking_enabled=false op de server: eerlijk melden i.p.v.
    // "geen vrije tijdstippen" + een formulier dat toch 409 geeft.
    el.innerHTML = `<div class="gp-warn" role="alert">${esc(t('booking.disabled'))}</div>`;
    const btn = $('book-submit');
    if (btn) btn.disabled = true;
    return;
  }
  const available = _slots.filter(s => s.available !== false);
  if (!_slots.length || !available.length) {
    // Zondag is structureel gesloten (server geeft dan geen slots):
    // dat is iets anders dan "volzet".
    const d = $('book-date')?.value;
    const isSunday = d && new Date(d + 'T00:00:00').getDay() === 0;
    el.innerHTML = `<div class="gp-plate-hint">${esc(t(isSunday ? 'booking.sundayClosed' : 'booking.noSlots'))}</div>`;
    return;
  }
  el.innerHTML = _slots.map((s, i) => {
    const start = String(s.start || '');
    const disabled = s.available === false;
    const id = `book-slot-${i}`;
    return `<span class="gp-slot">
      <input type="radio" name="book-slot" id="${id}" value="${esc(start)}"
        ${disabled ? 'disabled' : ''} ${start === _selectedStart ? 'checked' : ''}>
      <label for="${id}" class="${disabled ? 'gp-slot-off' : ''}">${esc(slotLabel(s))}</label>
    </span>`;
  }).join('');
  el.querySelectorAll('input[name="book-slot"]').forEach(radio => {
    radio.addEventListener('change', () => { _selectedStart = radio.value; msg(''); });
  });
}

let _slotsSeq = 0;
async function loadSlots() {
  const date = $('book-date').value;
  if (!date) return;
  const seq = ++_slotsSeq;
  _slotsState = 'loading';
  _selectedStart = '';
  renderSlots();
  try {
    const r = await fetch(`${API}/public/booking/slots?date=${encodeURIComponent(date)}`, {
      headers: { Accept: 'application/json' },
      signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(20_000) : undefined,
    });
    const j = await r.json().catch(() => null);
    if (seq !== _slotsSeq) return;
    if (!r.ok || j?.success === false) {
      _slotsState = 'error';
      _slots = [];
    } else {
      const data = j?.data ?? j ?? {};
      _slots = Array.isArray(data.slots) ? data.slots : [];
      _slotsState = data.booking_enabled === false ? 'disabled' : 'ok';
    }
  } catch (_) {
    if (seq !== _slotsSeq) return;
    _slotsState = 'error';
    _slots = [];
  }
  renderSlots();
}

function fmtDateLong(iso) {
  const m = String(iso).match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!m) return iso;
  const d = new Date(+m[1], +m[2] - 1, +m[3]);
  const locale = { nl: 'nl-BE', fr: 'fr-BE', en: 'en-GB' }[currentLang()] || 'nl-BE';
  return d.toLocaleDateString(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

async function submit(e) {
  e.preventDefault();
  if (_submitting) return;
  msg('');
  const date = $('book-date').value;
  const name = $('book-name').value.trim();
  const email = $('book-email').value.trim();
  const phone = $('book-phone').value.trim();
  if (!_selectedStart) { msg(t('booking.pickSlot'), 'gp-warn'); return; }
  if (!name || !email || !phone) { msg(t('booking.fillRequired'), 'gp-warn'); return; }
  if (!isValidEmailAddress(email)) { msg(t('booking.invalidEmail'), 'gp-warn'); $('book-email').focus(); return; }
  // Zelfde regels als de server (OnlineBookingService::validate):
  // zonder deze checks kreeg de bezoeker pas na versturen een
  // generieke NL-422, ook in de FR/EN-UI.
  if (!/^[+0-9][0-9\s/().-]{5,24}$/.test(phone)) { msg(t('booking.invalidPhone'), 'gp-warn'); $('book-phone').focus(); return; }
  if (!$('book-plate').value.trim()) { msg(t('booking.plateRequired'), 'gp-warn'); $('book-plate').focus(); return; }
  if (Date.now() - _loadedAt < MIN_FILL_MS) { msg(t('booking.tooFast'), 'gp-warn'); return; }

  const payload = {
    date,
    start: _selectedStart,
    name,
    email,
    phone,
    license_plate: $('book-plate').value.trim().toUpperCase(),
    service: $('book-service').value,
    notes: $('book-notes').value.trim(),
    website: $('book-website').value, // honeypot: leeg bij mensen
  };

  _submitting = true;
  const btn = $('book-submit');
  btn.disabled = true;
  btn.textContent = t('booking.submitting');
  try {
    const r = await fetch(`${API}/public/booking`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(payload),
      signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(20_000) : undefined,
    });
    const j = await r.json().catch(() => null);
    if (r.status === 201 || (r.ok && j?.success !== false)) {
      $('book-form').classList.add('hidden');
      const success = $('book-success');
      success.classList.remove('hidden');
      success.innerHTML = `
        <div class="gp-ok" role="status">
          <strong>${esc(t('booking.successTitle'))}</strong><br>
          ${esc(t('booking.successText', { date: fmtDateLong(date), time: String(_selectedStart).slice(0, 5) }))}
        </div>`;
      success.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    if (r.status === 409) {
      // 409 is niet altijd "slot genomen": uitgeschakeld of
      // dubbele aanvraag vragen een andere melding (en geen
      // slot-refresh die de keuze van de bezoeker wist).
      const code = j?.error?.code || j?.code;
      if (code === 'BOOKING_DISABLED') {
        _slotsState = 'disabled';
        renderSlots();
        msg(t('booking.disabled'), 'gp-warn');
      } else if (code === 'BOOKING_DUPLICATE') {
        // Generiek als een bezet slot: een specifieke duplicate-
        // melding verklapt dat dit e-mailadres/plaat al boekte.
        msg(t('booking.conflict'), 'gp-warn');
      } else {
        msg(t('booking.conflict'), 'gp-warn');
        await loadSlots();
      }
    } else if (r.status === 429) {
      msg(t('booking.rateLimited'), 'gp-warn');
    } else if (r.status === 422) {
      const details = j?.error?.details ?? j?.details;
      const first = Array.isArray(details)
        ? details.map(d => (typeof d === 'string' ? d : d?.message)).filter(Boolean)[0]
        : (details && typeof details === 'object'
          ? Object.values(details).flat().filter(Boolean)[0] : null);
      msg(first ? `${t('booking.failed')} (${first})` : t('booking.failed'), 'gp-warn');
    } else {
      msg(t('booking.failed'));
    }
  } catch (_) {
    msg(t('common.networkError'));
  } finally {
    _submitting = false;
    btn.disabled = _slotsState === 'disabled';
    btn.textContent = t('booking.submit');
  }
}

function init() {
  const dateEl = $('book-date');
  const today = new Date();
  const max = new Date(today.getTime() + 60 * 24 * 3600 * 1000);
  dateEl.min = isoDate(today);
  dateEl.max = isoDate(max);
  // Morgen als startwaarde: vandaag is meestal al vol/bezig.
  dateEl.value = isoDate(new Date(today.getTime() + 24 * 3600 * 1000));
  dateEl.addEventListener('change', loadSlots);
  $('book-form').addEventListener('submit', submit);
  $('book-lang')?.addEventListener('change', e => setLang(e.target.value));
  window.addEventListener('gp:lang-change', () => { renderSlots(); });
  applyI18n();
  loadSlots();
}

init();
