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

import { API, token, allKlanten, DATA } from '../state.js';
import { apiFetchRaw, readJson, apiErrorMessage, networkErrorMessage } from '../api.js';
import { esc, plateHTML, plateKey, formatPlateBE } from '../utils.js';

// ── Gedeelde helpers ──────────────────────────────────────────────

/** Nette NL-melding voor nieuwe (wetgeving-)endpoints. */
export function beErrorMessage(status, payload, fallback) {
  if (status === 404) {
    return 'Deze functie is nog niet beschikbaar op de server (endpoint ontbreekt). ' +
      'Er is niets verstuurd of gewijzigd — probeer het later opnieuw.';
  }
  if (status === 403) return 'Je hebt geen toegang tot deze actie (alleen beheerder).';
  if (status === 422) {
    return apiErrorMessage(payload, 'Validatie mislukt — controleer de gegevens (bv. btw-nummer, adres).');
  }
  return apiErrorMessage(payload, fallback || 'Actie mislukt — probeer opnieuw.');
}

/** Download een blob-response; false als de response geen bestand is. */
export async function downloadResponseBlob(response, filename) {
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}

/** Kopieer tekst; nette melding als clipboard niet beschikbaar is. */
export async function copyText(text, label) {
  const value = String(text ?? '');
  if (!value) { alert('Niets om te kopiëren.'); return false; }
  try {
    await navigator.clipboard.writeText(value);
    alert(`${label || 'Tekst'} gekopieerd: ${value}`);
    return true;
  } catch (_) {
    // Clipboard kan geblokkeerd zijn (http, permissies): toon de waarde
    // zodat de gebruiker ze handmatig kan overnemen.
    prompt(`${label || 'Tekst'} — kopieer handmatig:`, value);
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
  sent: ['u463', 'Car-Pass: doorgestuurd'],
  submitted: ['u463', 'Car-Pass: doorgestuurd'],
  processed: ['u32', 'Car-Pass: verwerkt'],
  issue: ['u179', 'Car-Pass: probleem'],
  rejected: ['u179', 'Car-Pass: geweigerd'],
  delivered: ['u32', 'Car-Pass: bevestigd'],
  confirmed: ['u32', 'Car-Pass: bevestigd'],
  ok: ['u32', 'Car-Pass: bevestigd'],
  failed: ['u179', 'Car-Pass: mislukt'],
  error: ['u179', 'Car-Pass: mislukt'],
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
    </div>
    <div class="gp-plate-actions">
      <button class="btn-p gp-touch" data-action-click="plateIntakeWO" data-args-click='[${Number(v.id)}]'>+ Werkbon</button>
      <button class="btn-g gp-touch" data-action-click="plateIntakeAfspraak" data-args-click='[${Number(v.id)}]'>+ Afspraak</button>
      <button class="btn-g gp-touch" data-action-click="vtOpenDetail" data-args-click='[${Number(v.id)}]'>Voertuig</button>
    </div>
  </div>`;
}

function renderPlateResult(source, raw, found) {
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
    <div class="gp-plate-hit-main">${plateHTML(formatted)}
      <span class="gp-plate-hit-txt">Onbekende nummerplaat — nog geen voertuig met deze plaat.</span>
    </div>
    <div class="gp-plate-actions">
      <button class="btn-p gp-touch" data-action-click="plateIntakeNewVehicle"
        data-args-click='${esc(JSON.stringify([formatted]))}'>Voertuig aanmaken met deze plaat</button>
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

/** Enter / knop "Zoek": volledige intake-zoekopdracht. */
export async function plateIntakeSearch(source) {
  const input = document.getElementById(`plate-intake-${source}`);
  const el = document.getElementById(`plate-result-${source}`);
  if (!input || !el) return;
  const raw = input.value.trim();
  if (plateKey(raw).length < 2) {
    el.innerHTML = '<div class="gp-plate-hint" role="alert">Geef een nummerplaat in, bv. 1-ABC-123.</div>';
    input.focus();
    return;
  }
  input.value = formatPlateBE(raw);
  const found = findVehiclesByPlate(raw);
  if (found.exact.length || found.partial.length) {
    renderPlateResult(source, raw, found);
    return;
  }
  // Lokaal niets: defensief de server vragen (voertuig kan net door
  // een collega zijn aangemaakt). Stil bij fout/404: dan blijft het
  // "onbekende plaat"-pad staan.
  const seq = ++_plateSeq;
  el.innerHTML = '<div class="gp-plate-hint">Zoeken…</div>';
  try {
    const r = await apiFetchRaw(
      `${API}/vehicles?search=${encodeURIComponent(plateKey(raw))}&per_page=20`,
      { headers: { Authorization: `Bearer ${token}` } });
    if (seq !== _plateSeq) return;
    if (r.ok) {
      const j = await readJson(r);
      const items = j.data?.items || j.data || j.items || [];
      const hits = (Array.isArray(items) ? items : [])
        .filter(v => plateKey(v.license_plate) === plateKey(raw));
      if (hits.length) {
        if (!DATA.voertuigen) DATA.voertuigen = [];
        hits.forEach(h => {
          if (!DATA.voertuigen.some(v => v.id == h.id)) DATA.voertuigen.unshift(h);
        });
        renderPlateResult(source, raw, { exact: hits, partial: [] });
        return;
      }
    }
  } catch (_) { /* val terug op onbekende plaat */ }
  if (seq === _plateSeq) renderPlateResult(source, raw, { exact: [], partial: [] });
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

export function plateIntakeNewVehicle(plate) {
  window.openNewVoertuig(null, formatPlateBE(plate));
}

// Register globals (data-action-* allowlist in actions.js)
window.plateIntakeInput = plateIntakeInput;
window.plateIntakeSearch = plateIntakeSearch;
window.plateIntakeWO = plateIntakeWO;
window.plateIntakeAfspraak = plateIntakeAfspraak;
window.plateIntakeNewVehicle = plateIntakeNewVehicle;
window.copyText = copyText;
