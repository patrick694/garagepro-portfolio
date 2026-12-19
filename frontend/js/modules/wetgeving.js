/**
 * GaragePro — Belgische wetgeving + nummerplaat-intake (frontend)
 *
 * Nummerplaat-first intake (dashboard / werkorders / voertuigen) en
 * gedeelde helpers voor Peppol-, Car-Pass- en betaal-UI.
 *
 * Defensief tegenover de backend: velden/endpoints die (nog) niet
 * bestaan geven een nette NL-melding, nooit een vals succes.
 * Aangenomen contracten staan in het rapport van deze ronde en bij
 * de callers (facturatie.js / werkorders.js).
 *
 * @module modules/wetgeving
 */

import { API, allKlanten, DATA } from '../state.js';
import { apiFetchRaw, readJson, apiErrorMessage } from '../api.js';
import { esc, plateHTML, plateKey, formatPlateBE, normalizeVin, isValidVin, vinOf, vinHTML } from '../utils.js';
import { t } from '../i18n.js';

// ── Gedeelde helpers ──────────────────────────────────────────────

/** Nette NL-melding voor nieuwe (wetgeving-)endpoints. */
export function beErrorMessage(status, payload, fallback) {
  if (status === 404) {
    return 'Deze functie is nog niet beschikbaar op de server (endpoint ontbreekt). ' +
      'Er is niets verstuurd of gewijzigd — probeer het later opnieuw.';
  }
  if ((payload?.error?.code || payload?.code) === 'DEMO_MODE') return t('demo.blocked');
  if (status === 403) return 'Je hebt geen toegang tot deze actie (alleen beheerder).';
  const vinErr = vinServerError(status, payload);
  if (vinErr) return vinErr;
  if (status === 409) {
    return apiErrorMessage(payload, 'Dit conflicteert met bestaande gegevens — controleer en probeer opnieuw.');
  }
  if (status === 422) {
    return apiErrorMessage(payload, 'Validatie mislukt — controleer de gegevens (bv. btw-nummer, adres).');
  }
  return apiErrorMessage(payload, fallback || 'Actie mislukt — probeer opnieuw.');
}

const DOWNLOAD_TYPES = {
  pdf: ['application/pdf'],
  xml: ['application/xml', 'text/xml'],
  csv: ['text/csv', 'text/plain', 'application/csv'],
  json: ['application/json'],
  zip: ['application/zip', 'application/x-zip-compressed'],
  txt: ['text/plain'],
};
/**
 * Download een blob-response; false als de response geen bestand is.
 * Content-Type wordt tegen de extensie gevalideerd: een JSON/HTML-
 * foutbody met 200 mag niet als .pdf/.xml/.csv op schijf belanden.
 * application/octet-stream blijft toegestaan (generieke download).
 */
export async function downloadResponseBlob(response, filename) {
  const ext = String(filename).split('.').pop().toLowerCase();
  const type = (response.headers.get('content-type') || '')
    .split(';')[0].trim().toLowerCase();
  const allowed = DOWNLOAD_TYPES[ext];
  if (allowed && type && type !== 'application/octet-stream'
      && !allowed.includes(type)) {
    return false;
  }
  const blob = await response.blob();
  if (allowed && blob.type && blob.type !== 'application/octet-stream'
      && !allowed.includes(blob.type.split(';')[0].trim().toLowerCase())) {
    return false;
  }
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
  return true;
}

/** Kopieer tekst; nette melding als clipboard niet beschikbaar is. */
export async function copyText(text, label, event) {
  // Kopieerknop in een klikbare rij/modal: niet mee navigeren.
  if (event && typeof event.stopPropagation === 'function') event.stopPropagation();
  const value = String(text ?? '');
  if (!value) { alert(t('msg.nothingToCopy')); return false; }
  try {
    await navigator.clipboard.writeText(value);
    alert(t('msg.copiedLabel', { label: label || t('msg.text'), value }));
    return true;
  } catch (_) {
    // Clipboard kan geblokkeerd zijn (http, permissies): toon de waarde
    // zodat de gebruiker ze handmatig kan overnemen.
    prompt(t('msg.copyManual', { label: label || t('msg.text') }), value);
    return false;
  }
}

// Dubbele-submit guard per actie-sleutel.
const _inFlight = new Set();
export function guardStart(key) {
  if (_inFlight.has(key)) return false;
  _inFlight.add(key);
  return true;
}
export function guardEnd(key) { _inFlight.delete(key); }

/** Eerste aanwezige veld uit een lijst veldnamen (tolerant contract). */
export function pick(obj, names) {
  if (!obj) return undefined;
  for (const n of names) {
    if (obj[n] !== undefined && obj[n] !== null && obj[n] !== '') return obj[n];
  }
  return undefined;
}

/**
 * Serverfout (422/409) die over het chassisnummer gaat → nette
 * i18n-melding; anders null (caller valt terug op apiErrorMessage).
 * Tolerant: code, veldnaam in details of meldingstekst kan de VIN
 * noemen; een 409 op een VIN-veld is per contract een duplicaat.
 */
export function vinServerError(status, payload) {
  if (status !== 422 && status !== 409) return null;
  const code = String(payload?.error?.code || payload?.code || '').toUpperCase();
  const details = payload?.error?.details ?? payload?.details;
  const fields = details && typeof details === 'object' && !Array.isArray(details)
    ? Object.keys(details).join(' ') : '';
  const text = `${code} ${fields} ${payload?.error?.message || payload?.message || ''}`.toLowerCase();
  const aboutVin = /vin|chassis/.test(text);
  if (!aboutVin && status === 422) return null;
  if (status === 409 || /duplicate|exists|unique|already/.test(text)) {
    return aboutVin ? t('vin.duplicate') : null;
  }
  return t('vin.serverInvalid');
}

/** VIN-veld live normaliseren (hoofdletters, geen spaties/streepjes). */
export function vinInput(el) {
  if (!el) return;
  const normalized = normalizeVin(el.value).slice(0, 17);
  if (el.value !== normalized) el.value = normalized;
  el.setAttribute('aria-invalid',
    normalized && !isValidVin(normalized) ? 'true' : 'false');
}

// ── Status-badges ─────────────────────────────────────────────────

const PEPPOL_LABELS = {
  queued: ['u68', 'Peppol: in wachtrij'],
  pending: ['u68', 'Peppol: in wachtrij'],
  sent: ['u463', 'Peppol: verstuurd'],
  delivered: ['u32', 'Peppol: afgeleverd'],
  accepted: ['u32', 'Peppol: aanvaard'],
  failed: ['u179', 'Peppol: mislukt'],
  error: ['u179', 'Peppol: mislukt'],
  rejected: ['u179', 'Peppol: geweigerd'],
  not_sent: ['u34', 'Peppol: niet verstuurd'],
  draft: ['u34', 'Peppol: niet verstuurd'],
};

export function peppolStatusOf(f) {
  const raw = pick(f, ['peppol_status', 'peppolStatus']);
  if (raw !== undefined) return String(raw).toLowerCase();
  // Alleen als 'status' een bekende Peppol-waarde is (facturen hebben
  // payment_status als canonieke status; een kale status kan iets
  // anders betekenen).
  const s = f?.status ? String(f.status).toLowerCase() : '';
  return PEPPOL_LABELS[s] ? s : undefined;
}

export function peppolBadge(f) {
  const s = peppolStatusOf(f);
  if (!s) return '';
  const [cls, label] = PEPPOL_LABELS[s] || ['u34', `Peppol: ${s}`];
  return `<span class="badge ${cls}">${esc(label)}</span>`;
}

const CARPASS_LABELS = {
  queued: ['u68', 'Car-Pass: in wachtrij'],
  pending: ['u68', 'Car-Pass: in wachtrij'],
  sending: ['u68', 'Car-Pass: wordt verstuurd'],
  sent: ['u463', 'Car-Pass: doorgestuurd'],
  submitted: ['u463', 'Car-Pass: doorgestuurd'],
  ongoing: ['u463', 'Car-Pass: in verwerking'],
  reviewing: ['u463', 'Car-Pass: in verwerking'],
  waiting_div: ['u463', 'Car-Pass: in verwerking'],
  processed: ['u32', 'Car-Pass: verwerkt'],
  corrected: ['u32', 'Car-Pass: gecorrigeerd'],
  issue: ['u179', 'Car-Pass: probleem — actie nodig'],
  rejected: ['u179', 'Car-Pass: geweigerd'],
  delivered: ['u32', 'Car-Pass: bevestigd'],
  confirmed: ['u32', 'Car-Pass: bevestigd'],
  ok: ['u32', 'Car-Pass: bevestigd'],
  failed: ['u179', 'Car-Pass: mislukt'],
  error: ['u179', 'Car-Pass: mislukt'],
  superseded: ['u34', 'Car-Pass: vervangen door nieuwere melding'],
  not_sent: ['u34', 'Car-Pass: nog niet doorgestuurd'],
};

export function carpassStatusOf(wo) {
  const raw = pick(wo, ['carpass_status', 'car_pass_status'])
    ?? wo?.carpass?.status ?? wo?.car_pass?.status;
  return raw !== undefined && raw !== null && raw !== ''
    ? String(raw).toLowerCase() : undefined;
}

export function carpassBadge(wo) {
  const s = carpassStatusOf(wo);
  if (!s) return '<span class="badge u34">Car-Pass: nog niet doorgestuurd</span>';
  const [cls, label] = CARPASS_LABELS[s] || ['u34', `Car-Pass: ${s}`];
  return `<span class="badge ${cls}">${esc(label)}</span>`;
}

// ── Nummerplaat-intake ────────────────────────────────────────────
// Drie plekken met dezelfde markup: dashboard (dash), werkorders (wo),
// voertuigen (vt). Input: #plate-intake-<bron>, resultaat:
// #plate-result-<bron>. Zoeken gebeurt eerst lokaal in DATA.voertuigen
// (alle voertuigen zijn al geladen); bij geen treffer wordt defensief
// GET vehicles?search=<plaat> geprobeerd.

let _plateSeq = 0;

function findVehiclesByPlate(raw) {
  const key = plateKey(raw);
  if (key.length < 2) return { exact: [], partial: [] };
  const vts = DATA.voertuigen || [];
  const exact = vts.filter(v => plateKey(v.license_plate) === key);
  const partial = exact.length ? [] : vts.filter(v =>
    plateKey(v.license_plate).includes(key)).slice(0, 5);
  return { exact, partial };
}

function findVehiclesByVin(raw) {
  const key = normalizeVin(raw);
  if (key.length < 4) return { exact: [], partial: [] };
  const vts = DATA.voertuigen || [];
  const exact = vts.filter(v => vinOf(v) === key);
  const partial = exact.length ? [] : vts.filter(v =>
    vinOf(v).includes(key)).slice(0, 5);
  return { exact, partial };
}

function klantNaam(v) {
  if (v.customer_name) return v.customer_name;
  const k = allKlanten.find(x => x.id == v.customer_id);
  return k ? k.name : (v.customer_id ? `Klant #${v.customer_id}` : '—');
}

function vehicleResultHTML(v) {
  return `<div class="gp-plate-hit">
    <div class="gp-plate-hit-main">
      ${plateHTML(formatPlateBE(v.license_plate))}
      <span class="gp-plate-hit-txt"><strong>${esc(klantNaam(v))}</strong>
      · ${esc(v.make || '')} ${esc(v.model || '')}${v.year ? ' (' + esc(v.year) + ')' : ''}</span>
      ${vinHTML(v, { missing: true })}
    </div>
    <div class="gp-plate-actions">
      <button class="btn-p gp-touch" data-action-click="plateIntakeWO" data-args-click='[${Number(v.id)}]'>+ Werkbon</button>
      <button class="btn-g gp-touch" data-action-click="plateIntakeAfspraak" data-args-click='[${Number(v.id)}]'>+ Afspraak</button>
      <button class="btn-g gp-touch" data-action-click="vtOpenDetail" data-args-click='[${Number(v.id)}]'>Voertuig</button>
    </div>
  </div>`;
}

function renderPlateResult(source, raw, found, vinRaw = '') {
  const vin = normalizeVin(vinRaw);
  const el = document.getElementById(`plate-result-${source}`);
  if (!el) return;
  const formatted = formatPlateBE(raw);
  if (found.exact.length) {
    el.innerHTML = found.exact.map(vehicleResultHTML).join('');
    return;
  }
  if (found.partial.length) {
    el.innerHTML = `<div class="gp-plate-hint">Bedoel je een van deze voertuigen?</div>` +
      found.partial.map(vehicleResultHTML).join('');
    return;
  }
  el.innerHTML = `<div class="gp-plate-hit">
    <div class="gp-plate-hit-main">${formatted ? plateHTML(formatted) : ''}
      ${vin ? vinHTML(vin) : ''}
      <span class="gp-plate-hit-txt">${esc(vin && !formatted ? t('vin.unknown')
        : 'Onbekende nummerplaat — nog geen voertuig met deze plaat.')}</span>
    </div>
    <div class="gp-plate-actions">
      <button class="btn-p gp-touch" data-action-click="plateIntakeNewVehicle"
        data-args-click='${esc(JSON.stringify([formatted, vin]))}'>Voertuig aanmaken met deze plaat/VIN</button>
    </div>
  </div>`;
}

/** Live suggesties tijdens het typen (vanaf 3 tekens). */
export function plateIntakeInput(source, value) {
  const el = document.getElementById(`plate-result-${source}`);
  if (!el) return;
  if (plateKey(value).length < 3) { el.innerHTML = ''; return; }
  renderPlateResult(source, value, findVehiclesByPlate(value));
}

/** Live zoeken op (deel van het) chassisnummer, vanaf 4 tekens. */
export function vinIntakeInput(source, el) {
  vinInput(el);
  const result = document.getElementById(`plate-result-${source}`);
  if (!result) return;
  const vin = normalizeVin(el.value);
  if (vin.length < 4) { result.innerHTML = ''; return; }
  const found = findVehiclesByVin(vin);
  if (found.exact.length || found.partial.length) {
    renderPlateResult(source, '', found, vin);
  } else if (vin.length === 17 && !isValidVin(vin)) {
    result.innerHTML = `<div class="gp-plate-hint" role="alert">${esc(t('vin.invalid'))}</div>`;
  } else {
    result.innerHTML = '';
  }
}

/** Enter / knop "Zoek": intake op nummerplaat én/of VIN. */
export async function plateIntakeSearch(source) {
  const input = document.getElementById(`plate-intake-${source}`);
  const vinEl = document.getElementById(`vin-intake-${source}`);
  const el = document.getElementById(`plate-result-${source}`);
  if (!input || !el) return;
  const raw = input.value.trim();
  const vin = normalizeVin(vinEl?.value || '');
  if (vinEl) vinEl.value = vin;
  if (vin && !isValidVin(vin)) {
    el.innerHTML = `<div class="gp-plate-hint" role="alert">${esc(t('vin.invalid'))}</div>`;
    vinEl.focus();
    return;
  }
  if (!vin && plateKey(raw).length < 2) {
    el.innerHTML = '<div class="gp-plate-hint" role="alert">Geef een nummerplaat of chassisnummer (VIN) in, bv. 1-ABC-123.</div>';
    input.focus();
    return;
  }
  if (raw) input.value = formatPlateBE(raw);
  // VIN is het kernveld: een VIN-treffer wint van de plaat.
  const found = vin ? findVehiclesByVin(vin) : findVehiclesByPlate(raw);
  const plateFound = vin && raw ? findVehiclesByPlate(raw) : { exact: [], partial: [] };
  const merged = {
    exact: [...found.exact, ...plateFound.exact.filter(v =>
      !found.exact.some(x => x.id == v.id))],
    partial: found.partial.length ? found.partial : plateFound.partial,
  };
  if (merged.exact.length || merged.partial.length) {
    renderPlateResult(source, raw, merged, vin);
    return;
  }
  // Lokaal niets: defensief de server vragen (voertuig kan net door
  // een collega zijn aangemaakt). Stil bij fout/404: dan blijft het
  // "onbekend"-pad staan.
  const seq = ++_plateSeq;
  el.innerHTML = '<div class="gp-plate-hint">Zoeken…</div>';
  try {
    const q = vin || plateKey(raw);
    const r = await apiFetchRaw(
      `${API}/vehicles?search=${encodeURIComponent(q)}&per_page=20`,
      {});
    if (seq !== _plateSeq) return;
    if (r.ok) {
      const j = await readJson(r);
      const items = j.data?.items || j.data || j.items || [];
      const hits = (Array.isArray(items) ? items : []).filter(v =>
        vin ? vinOf(v) === vin : plateKey(v.license_plate) === plateKey(raw));
      if (hits.length) {
        if (!DATA.voertuigen) DATA.voertuigen = [];
        hits.forEach(h => {
          if (!DATA.voertuigen.some(v => v.id == h.id)) DATA.voertuigen.unshift(h);
        });
        renderPlateResult(source, raw, { exact: hits, partial: [] }, vin);
        return;
      }
    }
  } catch (_) { /* val terug op onbekend */ }
  if (seq === _plateSeq) renderPlateResult(source, raw, { exact: [], partial: [] }, vin);
}

export function plateIntakeWO(vehicleId) {
  window.openNewWO(vehicleId);
}

export function plateIntakeAfspraak(vehicleId) {
  const v = (DATA.voertuigen || []).find(x => x.id == vehicleId);
  const plate = v ? formatPlateBE(v.license_plate) : '';
  window.openNewAfspraak(null, {
    title: `Intake ${plate}${v ? ' — ' + klantNaam(v) : ''}`.trim(),
    description: v
      ? `Nummerplaat-intake: ${plate} (${v.make || ''} ${v.model || ''}), klant ${klantNaam(v)}.`
      : '',
  });
}

export function plateIntakeNewVehicle(plate, vin) {
  window.openNewVoertuig(null, plate ? formatPlateBE(plate) : '', normalizeVin(vin || ''));
}

// Register globals (data-action-* allowlist in actions.js)
window.plateIntakeInput = plateIntakeInput;
window.plateIntakeSearch = plateIntakeSearch;
window.plateIntakeWO = plateIntakeWO;
window.plateIntakeAfspraak = plateIntakeAfspraak;
window.plateIntakeNewVehicle = plateIntakeNewVehicle;
window.copyText = copyText;
window.vinInput = vinInput;
window.vinIntakeInput = vinIntakeInput;
