/**
 * GaragePro — Overige Module
 * Catch-all for smaller domain screens:
 *   Kasboek, Voorraad, Leveranciers, Bestellingen, Personeel,
 *   Vervangwagens, Contracten, Vlootbeheer, Car Hotel,
 *   Garageregister, Statistieken.
 *
 * @module modules/overige
 */

import { API, DATA, allWO, allKlanten, allLeveranciers, allBestellingen, currentRole } from '../state.js';
import { apiErrorMessage, apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, initials, avatarColor, isValidEmailAddress, csvCell, normalizeVin, isValidVin, vinOf, vinHTML, compatibleVinsOf, todayISO, truncatedRow, truncatedOption } from '../utils.js';
import { beErrorMessage, downloadResponseBlob, guardStart, guardEnd, pick, vinServerError } from './wetgeving.js';
import { t } from '../i18n.js';

/* ──── local state ──── */
let _editLevId = null;

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   KASBOEK
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderKasboek() {
  const kd = document.getElementById('kas-datum');
  if (kd && !kd.value) kd.value = todayISO();
  const kas = DATA.kas || [];
  const inkomsten = kas.filter(k => ['in','income','ontvangst','credit'].includes((k.transaction_type||k.type||'').toLowerCase()));
  const uitgaven  = kas.filter(k => ['out','uit','expense','uitgave','debit'].includes((k.transaction_type||k.type||'').toLowerCase()));
  const totIn  = inkomsten.reduce((s,k) => s + parseFloat(k.amount||k.credit||0), 0);
  const totUit = uitgaven.reduce((s,k) => s + parseFloat(k.amount||k.debit||0), 0);

  document.getElementById('kas-subtitle').textContent = t('cash.subtitle', { count: kas.length, amount: fmtEur(totIn-totUit) });

  document.getElementById('kas-tbody').innerHTML = kas.length ? kas.slice(0,50).map(k => {
    const isIn = ['in','income','ontvangst','credit'].includes((k.transaction_type||k.type||'').toLowerCase());
    const amt = parseFloat(k.amount||k.credit||k.debit||0);
    return `<tr>
      <td class="u8">${fmtDate(k.date||k.transaction_date||k.created_at)}</td>
      <td class="u28">${esc(k.description||k.memo||'\u2014')}</td>
      <td>${isIn ? `<span class="badge u32">${esc(t('common.income'))}</span>` : `<span class="badge u34">${esc(t('common.expense'))}</span>`}</td>
      <td class="${isIn ? 'u342' : 'u345'}">${isIn?'+':'-'}${fmtEur(amt)}</td>
      <td class="u8">${esc(k.reference||k.invoice_number||'\u2014')}</td>
    </tr>`;
  }).join('') + truncatedRow(50, kas.length, 5) : `<tr><td colspan="5" class="u7">${esc(t('cash.none'))}</td></tr>`;

  document.getElementById('kas-summary').innerHTML = `
    <div class="sec u47">${esc(t('common.summary'))}</div>
    <div class="u107"><span class="u8">${esc(t('common.incomes'))}</span><span class="u342">${fmtEur(totIn)}</span></div>
    <div class="u107"><span class="u8">${esc(t('common.expenses'))}</span><span class="u345">${fmtEur(totUit)}</span></div>
    <div class="u246"><span class="u307">${esc(t('common.net'))}</span><span class="u352">${fmtEur(totIn-totUit)}</span></div>`;
}

export async function saveKasboekEntry() {
  const errEl = document.getElementById('kas-err');
  const btn   = document.getElementById('kas-btn');
  errEl.style.display = 'none';

  const bedrag = parseFloat(document.getElementById('kas-bedrag').value);
  const omschr = document.getElementById('kas-omschr').value.trim();
  if (!bedrag || bedrag <= 0) { errEl.textContent = t('cash.invalidAmount'); errEl.style.display = 'block'; return; }
  if (!omschr) { errEl.textContent = t('cash.descRequired'); errEl.style.display = 'block'; return; }

  const datum = document.getElementById('kas-datum').value || todayISO();
  const payload = {
    date:        datum,
    type:        document.getElementById('kas-type').value,
    amount:      bedrag,
    description: omschr,
    category:    document.getElementById('kas-cat').value.trim() || undefined,
    reference:   document.getElementById('kas-ref').value.trim() || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = t('cash.booking');
  try {
    const r = await apiFetchRaw(`${API}/cashbook`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.entry || {};
      if (!DATA.kas) DATA.kas = [];
      DATA.kas.unshift({ id: saved.id || Date.now(), ...payload, ...saved });
      renderKasboek();
      document.getElementById('kas-bedrag').value = '';
      document.getElementById('kas-omschr').value = '';
      document.getElementById('kas-cat').value   = '';
      document.getElementById('kas-ref').value   = '';
      document.getElementById('kas-datum').value  = '';
      document.getElementById('kas-type').value   = 'in';
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij boeken');
      errEl.style.display = 'block';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
  }
  btn.disabled = false; btn.textContent = t('cash.book');
}

export async function exportKasboekCODA() {
  try {
    const r = await apiFetchRaw(`${API}/coda/export`, {});
    if (r.ok) {
      // downloadResponseBlob revoket pas na 5s: direct revoken brak
      // de download in sommige browsers (lege/mislukte CODA-export).
      await downloadResponseBlob(r, 'kasboek_export.csv');
    } else {
      alert(t('msg.codaUnavailable'));
    }
  } catch(e) { alert(t('msg.codaFailed') + networkErrorMessage(e)); }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   VOORRAAD
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderVoorraad(list) {
  if (list === undefined && (_vrQuery || _vrVin)) { applyVoorraadFilter(); return; }
  const vr = list || DATA.voorraad || [];
  const low = vr.filter(a => parseFloat(a.quantity||a.stock_quantity||0) < parseFloat(a.min_quantity||a.minimum_quantity||0));
  document.getElementById('vr-subtitle').textContent = t('stock.subtitle', { count: vr.length, low: low.length });

  document.getElementById('vr-tbody').innerHTML = vr.length ? vr.map(a => {
    const compat = compatibleVinsOf(a);
    const qty = parseFloat(a.quantity||a.stock_quantity||0);
    const min = parseFloat(a.min_quantity||a.minimum_quantity||0);
    const isLow = qty < min;
    const status = isLow ? '<span class="badge u68">Laag</span>' : '<span class="badge u32">OK</span>';
    return `<tr>
      <td class="u347">${esc(a.part_code||a.article_number||a.sku||a.id)}</td>
      <td class="u28">${esc(a.part_name||a.description||a.name||'\u2014')}</td>
      <td>${compat.length ? compat.map(v => vinHTML(v, { label: false })).join(' ') : `<span class="u186">${esc(t('vin.universal'))}</span>`}</td>
      <td class="u4">${esc((a.category||'\u2014').replace(/_/g,' '))}</td>
      <td class="u12">${qty} ${esc(a.unit||'st')}</td>
      <td class="u8">${min} ${esc(a.unit||'st')}</td>
      <td class="u8">${esc(a.location||a.storage_location||'\u2014')}</td>
      <td>${fmtEur(a.purchase_price||a.cost_price)}</td>
      <td class="u12">${fmtEur(a.sell_price||a.sale_price||a.selling_price)}</td>
      <td>${status}</td>
    </tr>`;
  }).join('') : `<tr><td colspan="10" class="u7">${esc(t('stock.none'))}</td></tr>`;
}

let _vrQuery = '', _vrVin = '';
function applyVoorraadFilter() {
  let list = DATA.voorraad || [];
  if (_vrQuery) {
    list = list.filter(a => JSON.stringify(a).toLowerCase().includes(_vrQuery));
  }
  if (_vrVin) {
    // Onderdelen zoeken op VIN: compatibele + universele artikelen.
    list = list.filter(a => {
      const compat = compatibleVinsOf(a);
      return !compat.length || compat.some(v => v.includes(_vrVin));
    });
  }
  renderVoorraad(list);
}
export function filterVoorraad(q) {
  _vrQuery = String(q || '').toLowerCase();
  applyVoorraadFilter();
}
export function filterVoorraadVin(el) {
  if (el) el.value = normalizeVin(el.value).slice(0, 17);
  _vrVin = normalizeVin(el?.value || '');
  applyVoorraadFilter();
}

export function openNewArtikel() {
  document.getElementById('nar-lev').innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allLeveranciers.map(l => `<option value="${Number(l.id)||0}">${esc(l.name)}</option>`).join('');
  ['nar-naam','nar-code','nar-cat','nar-qty','nar-min','nar-inkoop','nar-verkoop','nar-loc'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nar-btw').value = '21';
  document.getElementById('nar-err').style.display = 'none';
  document.getElementById('nar-btn').disabled = false;
  document.getElementById('nar-btn').textContent = 'Artikel aanmaken';
  window.openModal('mo-new-artikel');
}

export async function saveNewArtikel() {
  const errEl = document.getElementById('nar-err');
  const btn   = document.getElementById('nar-btn');
  errEl.style.display = 'none';
  const naam = document.getElementById('nar-naam').value.trim();
  const qty = parseFloat(document.getElementById('nar-qty').value) || 0;
  const minQty = parseFloat(document.getElementById('nar-min').value) || 0;
  const purchase = document.getElementById('nar-inkoop').value ? parseFloat(document.getElementById('nar-inkoop').value) : null;
  const sell = document.getElementById('nar-verkoop').value ? parseFloat(document.getElementById('nar-verkoop').value) : null;
  if (!naam) { errEl.textContent = t('cash.descRequired'); errEl.style.display = 'block'; return; }
  if (qty < 0 || minQty < 0) { errEl.textContent = 'Voorraad en minimumvoorraad mogen niet negatief zijn'; errEl.style.display = 'block'; return; }
  if (purchase !== null && purchase < 0) { errEl.textContent = 'Inkoopprijs mag niet negatief zijn'; errEl.style.display = 'block'; return; }
  if (sell !== null && sell < 0) { errEl.textContent = 'Verkoopprijs mag niet negatief zijn'; errEl.style.display = 'block'; return; }

  const levId = document.getElementById('nar-lev').value;
  const payload = {
    part_name:        naam,
    part_code:        document.getElementById('nar-code').value.trim() || undefined,
    category:         document.getElementById('nar-cat').value.trim() || undefined,
    quantity:         parseFloat(document.getElementById('nar-qty').value) || 0,
    minimum_quantity: parseFloat(document.getElementById('nar-min').value) || 0,
    purchase_price:   parseFloat(document.getElementById('nar-inkoop').value) || undefined,
    sell_price:       parseFloat(document.getElementById('nar-verkoop').value) || undefined,
    vat_percentage:   (() => { const v = parseInt(document.getElementById('nar-btw').value); return Number.isNaN(v) ? 21 : v; })(),
    location:         document.getElementById('nar-loc').value.trim() || undefined,
  };
  if (levId) payload.supplier_id = parseInt(levId);
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Aanmaken\u2026';
  try {
    const r = await apiFetchRaw(`${API}/stock`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.item || {};
      if (!DATA.voorraad) DATA.voorraad = [];
      DATA.voorraad.unshift({ id: saved.id || Date.now(), ...payload, ...saved });
      renderVoorraad();
      window.closeModal('mo-new-artikel');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Artikel aanmaken';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Artikel aanmaken';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   LEVERANCIERS
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
let _selectedLevId = null;
let _levQuery = '';

export function renderLeveranciers(list) {
  if (list === undefined && _levQuery) {
    renderLeveranciers(allLeveranciers.filter(l => JSON.stringify(l).toLowerCase().includes(_levQuery)));
    return;
  }
  const levs = list || allLeveranciers;
  document.getElementById('lev-subtitle').textContent = t('suppliers.subtitle', { count: levs.length });
  document.getElementById('lev-list-header').textContent = `Leveranciers (${levs.length})`;

  document.getElementById('lev-list').innerHTML = (levs.length
    ? levs.slice(0,100).map(l => `
    <div class="kl-item ${l.id == _selectedLevId ? 'active' : ''}" tabindex="0" role="button" data-action-click="showLeverancier" data-args-click='[${Number(l.id)||0}]'>
      <div class="u49">${esc(l.name)}</div>
      ${l.category ? `<div class="u2">${esc(l.category.replace(/_/g,' '))}</div>` : ''}
      ${l.city ? `<div class="u119">${esc(l.city)}</div>` : ''}
    </div>`).join('')
      + (levs.length > 100
        ? `<div class="u69">Eerste 100 van ${levs.length} — verfijn je zoekopdracht</div>` : '')
    : `<div class="u69">${esc(t('suppliers.none'))}</div>`);

  if (!list) {
    const keep = levs.find(l => l.id == _selectedLevId);
    if (keep) showLeverancier(keep.id);
    else if (levs.length > 0) showLeverancier(levs[0].id);
    else {
      _selectedLevId = null;
      document.getElementById('lev-detail').innerHTML =
        `<div class="u69">${esc(t('suppliers.empty'))}</div>`;
    }
  }
}

export function showLeverancier(id) {
  const l = allLeveranciers.find(x => x.id == id);
  if (!l) return;
  _selectedLevId = l.id;
  document.querySelectorAll('#lev-list .kl-item').forEach(el => {
    let active = false;
    try { active = JSON.parse(el.dataset.argsClick || '[]')[0] == id; } catch (_) { /* geen args */ }
    el.classList.toggle('active', active);
  });
  document.getElementById('lev-detail').innerHTML = `
    <div class="u395">
      <div class="u242">
        <div><div class="u83">${esc(l.name)}</div><div class="u8">${esc((l.category||'').replace(/_/g,' '))}${l.supplier_number?' \u00b7 '+esc(l.supplier_number):''}</div></div>
        <button class="btn-g" data-action-click="openEditLeverancier" data-args-click='[${Number(l.id)||0}]'>Bewerken</button>
      </div>
      <div class="u248">
        <div><div class="lbl">Contactpersoon</div><div class="u3">${esc(l.contact_person||'\u2014')}</div></div>
        <div><div class="lbl">Email</div><div class="u3">${esc(l.email||'\u2014')}</div></div>
        <div><div class="lbl">Telefoon</div><div class="u3">${esc(l.phone||'\u2014')}</div></div>
        <div><div class="lbl">BTW</div><div class="u3">${esc(l.vat_number||'\u2014')}</div></div>
        <div><div class="lbl">Stad</div><div class="u3">${esc([l.city, l.country].filter(Boolean).join(', ')||'\u2014')}</div></div>
        <div><div class="lbl">Betaaltermijn</div><div class="u3">${l.payment_terms ? esc(l.payment_terms)+' dagen' : '\u2014'}</div></div>
      </div>
      ${currentRole() === 'admin' ? '<div id="lev-credentials"></div>' : ''}
    </div>`;
  if (currentRole() === 'admin') loadSupplierCredentials(l.id);
}

// Supplier-credentials (admin-only): server geeft alleen maskers +
// has_*-vlaggen terug, nooit plaintext. Leeg laten = ongewijzigd;
// een gemaskeerde waarde wordt nooit teruggestuurd.
async function loadSupplierCredentials(id) {
  const el = document.getElementById('lev-credentials');
  if (!el) return;
  el.innerHTML = `<div class="gp-plate-hint">${esc(t('common.loading'))}</div>`;
  try {
    const r = await apiFetchRaw(`${API}/suppliers/${Number(id)||0}/credentials`, {});
    const j = await readJson(r);
    if (!isApiSuccess(r, j)) {
      el.innerHTML = `<div class="gp-warn" role="alert">${esc(
        r.status === 403 ? t('common.forbidden')
          : beErrorMessage(r.status, j, t('supplierCred.loadFailed')))}</div>`;
      return;
    }
    const c = j.data ?? j ?? {};
    const field = (key, label, type = 'password') => `
      <div>
        <label class="lbl" for="lev-cred-${key}">${esc(label)}</label>
        <input class="inp" id="lev-cred-${key}" type="${type}" autocomplete="off"
          placeholder="${esc(c[key + '_masked'] || (c['has_' + key]
            ? t('supplierCred.setUnchanged') : t('supplierCred.notSet')))}">
        <div class="gp-plate-hint">${esc(c['has_' + key]
          ? t('supplierCred.isSet') : t('supplierCred.notSet'))}</div>
      </div>`;
    el.innerHTML = `
      <div class="gp-section">
        <div class="gp-section-title">${esc(t('supplierCred.title'))}</div>
        <div class="gp-plate-hint">${esc(t('supplierCred.hint'))}</div>
        <div class="gp-form-grid">
          ${field('username', t('supplierCred.username'), 'text')}
          ${field('password', t('tfa.password'))}
          ${field('api_key', 'API key')}
          ${field('auth_token', 'Auth token')}
        </div>
        <div id="lev-cred-msg" aria-live="polite"></div>
        <div class="gp-actions">
          <button class="btn-p gp-touch" data-action-click="saveSupplierCredentials"
            data-args-click='[${Number(id)||0},{"$this":1}]'>${esc(t('common.save'))}</button>
        </div>
      </div>`;
  } catch (e) {
    el.innerHTML = `<div class="gp-err" role="alert">${esc(networkErrorMessage(e))}</div>`;
  }
}

export async function saveSupplierCredentials(id, btn) {
  const msg = document.getElementById('lev-cred-msg');
  const payload = {};
  for (const key of ['username', 'password', 'api_key', 'auth_token']) {
    const v = document.getElementById(`lev-cred-${key}`)?.value.trim() || '';
    // Leeg of gemaskeerd (begint met *) = ongewijzigd, niet sturen.
    if (v && !v.startsWith('*')) payload[key] = v;
  }
  if (!Object.keys(payload).length) {
    if (msg) msg.innerHTML = `<div class="gp-warn" role="alert">${esc(t('supplierCred.nothingToSave'))}</div>`;
    return;
  }
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/suppliers/${Number(id)||0}/credentials`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      ['username', 'password', 'api_key', 'auth_token'].forEach(key => {
        const input = document.getElementById(`lev-cred-${key}`);
        if (input) input.value = '';
      });
      await loadSupplierCredentials(id);
      const m2 = document.getElementById('lev-cred-msg');
      if (m2) m2.innerHTML = `<div class="gp-ok" role="status">${esc(t('supplierCred.saved'))}</div>`;
    } else if (msg) {
      msg.innerHTML = `<div class="gp-err" role="alert">${esc(
        r.status === 403 ? t('common.forbidden')
          : beErrorMessage(r.status, j, t('supplierCred.saveFailed')))}</div>`;
    }
  } catch (e) {
    if (msg) msg.innerHTML = `<div class="gp-err" role="alert">${esc(networkErrorMessage(e))}</div>`;
  } finally {
    if (btn) btn.disabled = false;
  }
}

export function filterLeveranciers(q) {
  _levQuery = String(q || '').toLowerCase();
  renderLeveranciers();
}

export function openNewLeverancier() {
  ['nlev-name','nlev-email','nlev-phone','nlev-contact','nlev-vat','nlev-adres','nlev-stad','nlev-post','nlev-notes'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nlev-land').value  = 'Belgi\u00eb';
  document.getElementById('nlev-terms').value = '30';
  document.getElementById('nlev-type').value  = 'leverancier';
  document.getElementById('nlev-err').style.display = 'none';
  document.getElementById('nlev-btn').disabled = false;
  document.getElementById('nlev-btn').textContent = 'Leverancier toevoegen';
  window.openModal('mo-new-leverancier');
}

export async function saveNewLeverancier() {
  const errEl = document.getElementById('nlev-err');
  const btn   = document.getElementById('nlev-btn');
  errEl.style.display = 'none';
  const name  = document.getElementById('nlev-name').value.trim();
  const email = document.getElementById('nlev-email').value.trim();
  const termsRaw = document.getElementById('nlev-terms').value;
  if (!name) { errEl.textContent = 'Naam is verplicht'; errEl.style.display = 'block'; return; }
  if (email && !isValidEmailAddress(email)) { errEl.textContent = 'Geef een geldig e-mailadres in'; errEl.style.display = 'block'; return; }
  if (termsRaw && parseInt(termsRaw, 10) < 0) { errEl.textContent = 'Betalingstermijn mag niet negatief zijn'; errEl.style.display = 'block'; return; }

  const payload = {
    name, type: document.getElementById('nlev-type').value,
    email:          document.getElementById('nlev-email').value.trim()   || undefined,
    phone:          document.getElementById('nlev-phone').value.trim()   || undefined,
    contact_person: document.getElementById('nlev-contact').value.trim() || undefined,
    vat_number:     document.getElementById('nlev-vat').value.trim()     || undefined,
    address:        document.getElementById('nlev-adres').value.trim()   || undefined,
    city:           document.getElementById('nlev-stad').value.trim()    || undefined,
    postal_code:    document.getElementById('nlev-post').value.trim()    || undefined,
    country:        document.getElementById('nlev-land').value.trim()    || undefined,
    payment_terms:  parseInt(document.getElementById('nlev-terms').value) || undefined,
    notes:          document.getElementById('nlev-notes').value.trim()   || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Toevoegen\u2026';
  try {
    const r = await apiFetchRaw(`${API}/suppliers`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.supplier || {};
      allLeveranciers.unshift({ id: saved.id || Date.now(), ...payload, ...saved });
      renderLeveranciers();
      window.closeModal('mo-new-leverancier');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij toevoegen');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Leverancier toevoegen';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Leverancier toevoegen';
  }
}

export function openEditLeverancier(id) {
  const l = allLeveranciers.find(x => x.id == id);
  if (!l) return;
  _editLevId = id;
  document.getElementById('nlev-name').value    = l.name || '';
  document.getElementById('nlev-email').value   = l.email || '';
  document.getElementById('nlev-phone').value   = l.phone || '';
  document.getElementById('nlev-contact').value = l.contact_person || '';
  document.getElementById('nlev-vat').value     = l.vat_number || '';
  document.getElementById('nlev-adres').value   = l.address || '';
  document.getElementById('nlev-stad').value    = l.city || '';
  document.getElementById('nlev-post').value    = l.postal_code || '';
  document.getElementById('nlev-land').value    = l.country || 'Belgi\u00eb';
  document.getElementById('nlev-terms').value   = l.payment_terms || '30';
  document.getElementById('nlev-notes').value   = l.notes || '';
  document.getElementById('nlev-type').value    = l.type || 'leverancier';
  document.getElementById('nlev-err').style.display = 'none';
  document.getElementById('nlev-btn').disabled = false;
  document.getElementById('nlev-btn').textContent = 'Opslaan';
  document.getElementById('nlev-btn').onclick = saveEditLeverancier;
  document.querySelector('#mo-new-leverancier .modal-hdr span').textContent = 'Leverancier bewerken';
  window.openModal('mo-new-leverancier');
}

export async function saveEditLeverancier() {
  const errEl = document.getElementById('nlev-err');
  const btn   = document.getElementById('nlev-btn');
  errEl.style.display = 'none';
  const name  = document.getElementById('nlev-name').value.trim();
  const email = document.getElementById('nlev-email').value.trim();
  const termsRaw = document.getElementById('nlev-terms').value;
  if (!name)  { errEl.textContent = 'Naam is verplicht'; errEl.style.display = 'block'; return; }
  if (email && !isValidEmailAddress(email)) { errEl.textContent = 'Geef een geldig e-mailadres in'; errEl.style.display = 'block'; return; }
  if (termsRaw && parseInt(termsRaw, 10) < 0) { errEl.textContent = 'Betalingstermijn mag niet negatief zijn'; errEl.style.display = 'block'; return; }
  const payload = {
    name, type: document.getElementById('nlev-type').value,
    email:          document.getElementById('nlev-email').value.trim()||undefined,
    phone:          document.getElementById('nlev-phone').value.trim()||undefined,
    contact_person: document.getElementById('nlev-contact').value.trim()||undefined,
    vat_number:     document.getElementById('nlev-vat').value.trim()||undefined,
    address:        document.getElementById('nlev-adres').value.trim()||undefined,
    city:           document.getElementById('nlev-stad').value.trim()||undefined,
    postal_code:    document.getElementById('nlev-post').value.trim()||undefined,
    country:        document.getElementById('nlev-land').value.trim()||undefined,
    payment_terms:  parseInt(document.getElementById('nlev-terms').value)||undefined,
    notes:          document.getElementById('nlev-notes').value.trim()||undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  btn.disabled = true; btn.textContent = 'Opslaan\u2026';
  try {
    const r = await apiFetchRaw(`${API}/suppliers/${_editLevId}`, {
      method:'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = allLeveranciers.findIndex(x => x.id == _editLevId);
      if (idx >= 0) allLeveranciers[idx] = {...allLeveranciers[idx], ...payload};
      renderLeveranciers();
      window.closeModal('mo-new-leverancier');
      document.querySelector('#mo-new-leverancier .modal-hdr span').textContent = 'Leverancier toevoegen';
      document.getElementById('nlev-btn').textContent = 'Leverancier toevoegen';
      document.getElementById('nlev-btn').onclick = saveNewLeverancier;
    } else {
      errEl.textContent = j.error?.message || j.message || 'Fout bij opslaan';
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Opslaan';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Opslaan';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   BESTELLINGEN
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
let _bestStatus = '';
export function renderBestellingen(list) {
  if (list === undefined && _bestStatus) {
    renderBestellingen(allBestellingen.filter(b => b.status === _bestStatus));
    return;
  }
  const best = list || allBestellingen;
  const open = best.filter(b => !['DELIVERED','CANCELLED','AFGEHANDELD','COMPLETED','GEANNULEERD','received','cancelled'].includes(b.status));
  document.getElementById('best-subtitle').textContent = t('orders.subtitle', { count: best.length, open: open.length });

  const statusMap = orderStatusLabels();
  const statusClass = {CONCEPT:'u490',ORDERED:'u473',CONFIRMED:'u473',SHIPPED:'u485',PARTIALLY_DELIVERED:'u485',DELIVERED:'u32',GELEVERD:'u32',CANCELLED:'u34',GEANNULEERD:'u34',AFGEHANDELD:'u177',COMPLETED:'u177',draft:'u490',ordered:'u473',partial:'u485',received:'u32',cancelled:'u34'};

  document.getElementById('best-tbody').innerHTML = best.length ? best.map(b => {
    const st = b.status || 'draft';
    return `<tr>
      <td class="u29">${esc(b.order_number||b.id)}</td>
      <td class="u28">${esc(b.supplier_name||b.supplier_id||'\u2014')}</td>
      <td class="u8">${fmtDate(b.ordered_at||b.date||b.order_date||b.created_at)}</td>
      <td class="u4">${fmtDate(b.expected_delivery||b.delivery_date)}</td>
      <td class="u12">${fmtEur(b.total_price||b.total||b.total_amount)}</td>
      <td><span class="badge ${statusClass[st]||''}">${esc(statusMap[st]||st)}</span></td>
      <td><button class="btn-g u58" data-action-click="openBestelling" data-args-click='[${Number(b.id)||0}]'>Detail</button></td>
    </tr>`;
  }).join('') : `<tr><td colspan="7" class="u7">${esc(t('orders.none'))}</td></tr>`;
}

export function filterBestellingen(s) {
  _bestStatus = s || '';
  renderBestellingen();
}

export function openNewBestelling() {
  document.getElementById('nbes-lev').innerHTML = '<option value="">\u2014 Selecteer \u2014</option>' +
    allLeveranciers.map(l => `<option value="${Number(l.id)||0}">${esc(l.name)}</option>`).join('');
  document.getElementById('nbes-wo').innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allWO.slice(0,100).map(w => {
      const vin = vinOf(w) || vinOf((DATA.voertuigen || []).find(v => v.id == w.vehicle_id) || {});
      return `<option value="${Number(w.id)||0}">#${w.id} ${esc((w.description||'').substring(0,30))}${vin ? ' · VIN ' + esc(vin) : ''}</option>`;
    }).join('') + truncatedOption(100, allWO.length);
  document.getElementById('nbes-datum').value  = '';
  document.getElementById('nbes-note').value   = '';
  document.getElementById('nbes-err').style.display = 'none';
  document.getElementById('nbes-btn').disabled = false;
  document.getElementById('nbes-btn').textContent = 'Bestelling aanmaken';
  window.openModal('mo-new-bestelling');
}

export async function saveNewBestelling() {
  const errEl = document.getElementById('nbes-err');
  const btn   = document.getElementById('nbes-btn');
  errEl.style.display = 'none';
  const levId = document.getElementById('nbes-lev').value;
  if (!levId) { errEl.textContent = 'Leverancier is verplicht'; errEl.style.display = 'block'; return; }

  const lev = allLeveranciers.find(l => l.id == levId);
  const woId = document.getElementById('nbes-wo').value || undefined;
  const payload = {
    supplier_id:       parseInt(levId),
    expected_delivery: document.getElementById('nbes-datum').value || undefined,
    notes:             document.getElementById('nbes-note').value.trim() || undefined,
  };
  if (woId) payload.workorder_id = parseInt(woId);
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Aanmaken\u2026';
  try {
    const r = await apiFetchRaw(`${API}/orders`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.order || {};
      allBestellingen.unshift({
        id: saved.id || Date.now(), order_number: saved.order_number || ('#' + (saved.id || '')),
        supplier_name: lev ? lev.name : '', supplier_id: levId, status: payload.status,
        expected_delivery: payload.expected_delivery, ordered_at: todayISO(), ...saved,
      });
      renderBestellingen();
      window.closeModal('mo-new-bestelling');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Bestelling aanmaken';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Bestelling aanmaken';
  }
}

function orderStatusLabels() {
  return {
    CONCEPT: t('orders.statusConcept'), ORDERED: t('orders.statusOrdered'),
    CONFIRMED: t('orders.statusConfirmed'), SHIPPED: t('orders.statusShipped'),
    PARTIALLY_DELIVERED: t('orders.statusPartial'), DELIVERED: t('orders.statusDelivered'),
    CANCELLED: t('orders.statusCancelled'),
    GELEVERD: t('orders.statusDelivered'), GEANNULEERD: t('orders.statusCancelled'),
    AFGEHANDELD: t('orders.statusDelivered'), COMPLETED: t('orders.statusDelivered'),
    draft: t('orders.statusConcept'), ordered: t('orders.statusOrdered'),
    partial: t('orders.statusPartial'), received: t('orders.statusDelivered'),
    cancelled: t('orders.statusCancelled'),
  };
}

// Spiegelt OrderService::STATUS_TRANSITIONS, maar PARTIALLY_DELIVERED
// en DELIVERED staan er bewust niet in: die zet alleen de ontvangst
// (POST /orders/{id}/receive), anders klopt de voorraad niet.
// Annuleren na volledige ontvangst verbergt de UI ook: de backend
// boekt de voorraad dan niet terug, dus dat zou misleidend zijn.
const ORDER_UI_TRANSITIONS = {
  CONCEPT: ['ORDERED', 'CANCELLED'],
  ORDERED: ['CONFIRMED', 'SHIPPED', 'CANCELLED', 'CONCEPT'],
  CONFIRMED: ['SHIPPED', 'CANCELLED'],
  SHIPPED: ['CANCELLED'],
  PARTIALLY_DELIVERED: ['CANCELLED'],
  DELIVERED: [],
  CANCELLED: ['CONCEPT'],
};
const ORDER_RECEIVABLE = ['ORDERED', 'CONFIRMED', 'SHIPPED', 'PARTIALLY_DELIVERED'];

let _bestDetailSeq = 0;
export async function openBestelling(id) {
  const b = (allBestellingen || []).find(x => x.id == id);
  if (!b) return;
  const seq = ++_bestDetailSeq;
  const statusMap = orderStatusLabels();
  const statusClass = {CONCEPT:'u490',ORDERED:'u473',CONFIRMED:'u473',SHIPPED:'u485',PARTIALLY_DELIVERED:'u485',DELIVERED:'u32',CANCELLED:'u34'};
  const transitions = ORDER_UI_TRANSITIONS[b.status] || [];
  document.getElementById('mbd-content').innerHTML = `
    <div class="u243">
      <div>
        <div class="u83">Bestelling ${esc(b.order_number || '#' + b.id)}</div>
        <div class="u301">${esc(b.supplier_name || '—')}</div>
      </div>
      <span class="badge ${statusClass[b.status] || 'u477'}">${esc(statusMap[b.status] || b.status || '—')}</span>
    </div>
    ${(() => {
      const wo = allWO.find(w => w.id == (b.workorder_id || b.work_order_id));
      const vin = vinOf(b) || vinOf(wo || {})
        || vinOf((DATA.voertuigen || []).find(v => v.id == wo?.vehicle_id) || {});
      return vin ? `<div>${vinHTML(vin)}</div>` : '';
    })()}
    <div class="u247">
      <div><div class="lbl">Besteldatum</div>${fmtDate(b.ordered_at || b.order_date || b.date || b.created_at)}</div>
      <div><div class="lbl">${esc(t('orders.colExpected'))}</div>${fmtDate(b.expected_delivery)}</div>
      <div><div class="lbl">${esc(t('common.total'))}</div><strong>${fmtEur(b.total_price || b.total || b.total_amount)}</strong></div>
      <div><div class="lbl">${esc(t('common.reference'))}</div>${esc(b.supplier_reference || b.reference || '—')}</div>
      ${b.notes ? `<div class="u1"><div class="lbl">${esc(t('common.notes'))}</div>${esc(b.notes)}</div>` : ''}
    </div>
    <div class="lbl u33">${esc(t('orders.items'))}</div>
    <div id="mbd-items"><div class="u42"><div class="spin u30"></div>${esc(t('common.loading'))}</div></div>
    ${transitions.length ? `<div class="lbl u33 gp-mt">${esc(t('orders.changeStatus'))}</div>
    <div class="u103">
      ${transitions.map(code =>
        `<button class="btn-g u521" data-action-click="updateBestStatus" data-args-click='[${Number(b.id)||0},${esc(JSON.stringify(code))},{"$this":1}]'>${esc(statusMap[code] || code)}</button>`
      ).join('')}
    </div>` : ''}
    <div id="mbd-err" class="u204"></div>`;
  window.openModal('mo-bestelling-detail');

  // Bestelregels echt ophalen: zonder regels is ontvangst onmogelijk
  // te boeken (receive vraagt item_id + received_quantity per regel).
  let items = null;
  try {
    const r = await apiFetchRaw(`${API}/orders/${id}/items`,
      {});
    const j = await readJson(r);
    if (isApiSuccess(r, j)) items = j.data?.items || j.data || j.items || [];
  } catch (_) { items = null; }
  if (seq !== _bestDetailSeq) return;
  const el = document.getElementById('mbd-items');
  if (!el) return;
  if (!Array.isArray(items)) {
    el.innerHTML = `<div class="gp-err" role="alert">${esc(t('orders.itemsLoadFailed'))}</div>`;
    return;
  }
  const receivable = ORDER_RECEIVABLE.includes(b.status);
  el.innerHTML = items.length ? `
    <table class="tbl"><thead><tr>
      <th>${esc(t('orders.colPart'))}</th><th class="u142">${esc(t('orders.colOrdered'))}</th>
      <th class="u142">${esc(t('orders.colReceived'))}</th>
      ${receivable ? `<th class="u142">${esc(t('orders.colReceiveNow'))}</th>` : ''}
      <th class="u31">${esc(t('common.price'))}</th>
    </tr></thead><tbody>
    ${items.map(it => {
      const ordered = parseInt(it.quantity, 10) || 0;
      const received = parseInt(it.received_quantity, 10) || 0;
      const remaining = Math.max(0, ordered - received);
      return `<tr>
        <td>${esc(it.part_name || it.description || '—')}${it.part_code ? `<div class="gp-stock-code">${esc(it.part_code)}</div>` : ''}</td>
        <td class="u142">${ordered}</td>
        <td class="u142">${received}</td>
        ${receivable ? `<td class="u142">${remaining > 0
          ? `<input class="inp gp-recv-qty" type="number" min="0" max="${Number(remaining)||0}" step="1" value="${Number(remaining)||0}" data-item-id="${Number(it.id)||0}" aria-label="${esc(t('orders.colReceiveNow'))}">`
          : '✓'}</td>` : ''}
        <td class="u31">${fmtEur(it.unit_price)}</td>
      </tr>`;
    }).join('')}
    </tbody></table>
    ${receivable ? `<div class="gp-stock-hint">${esc(t('orders.receiveHint'))} ${esc(t('orders.deliveredViaReceive'))}</div>
    <div class="u104"><button class="btn-p" id="mbd-receive-btn" data-action-click="receiveBestelling" data-args-click='[${Number(b.id)||0},{"$this":1}]'>${esc(t('orders.receive'))}</button></div>`
    : (b.status === 'CONCEPT' ? `<div class="gp-warn">${esc(t('orders.receiveFirst'))}</div>` : '')}`
    : `<div class="u190">${esc(t('orders.noItems'))}</div>`
      + (b.status === 'CONCEPT' ? `<div class="gp-warn">${esc(t('orders.receiveFirst'))}</div>` : '');
}

export async function receiveBestelling(id, btn) {
  const errEl = document.getElementById('mbd-err');
  errEl.style.display = 'none';
  const items = [...document.querySelectorAll('#mbd-items .gp-recv-qty')]
    .map(input => ({
      item_id: parseInt(input.dataset.itemId, 10),
      received_quantity: parseInt(input.value, 10) || 0,
    }))
    .filter(x => x.item_id > 0 && x.received_quantity > 0);
  if (!items.length) {
    errEl.textContent = t('orders.nothingToReceive');
    errEl.style.display = 'block';
    return;
  }
  const origText = btn.textContent;
  btn.disabled = true; btn.textContent = t('orders.receiving');
  try {
    // Backend-contract: POST /orders/{id}/receive
    // { items: [{ item_id, received_quantity }] } — boekt voorraad
    // bij en zet PARTIALLY_DELIVERED/DELIVERED zelf.
    const r = await apiFetchRaw(`${API}/orders/${id}/receive`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ items }),
    });
    const j = await readJson(r);
    if (!isApiSuccess(r, j)) {
      errEl.textContent = apiErrorMessage(j, t('orders.itemsLoadFailed'));
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = origText;
      return;
    }
    // Nieuwe status + totalen van de server halen (receive-response
    // bevat alleen tellingen, geen status).
    let fresh = null;
    try {
      const or = await apiFetchRaw(`${API}/orders/${id}`,
        {});
      const oj = await readJson(or);
      if (isApiSuccess(or, oj)) fresh = oj.data || null;
    } catch (_) { /* afgeleide status hieronder als fallback */ }
    const idx = (allBestellingen || []).findIndex(x => x.id == id);
    if (idx >= 0) {
      if (fresh) allBestellingen[idx] = { ...allBestellingen[idx], ...fresh };
      else allBestellingen[idx].status = j.data?.all_received ? 'DELIVERED' : 'PARTIALLY_DELIVERED';
    }
    renderBestellingen();
    openBestelling(id);
  } catch (e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = origText;
  }
}

export async function updateBestStatus(id, newStatus, btn) {
  const errEl = document.getElementById('mbd-err');
  errEl.style.display = 'none';
  const origText = btn.textContent;
  btn.disabled = true; btn.textContent = '…';
  try {
    const r = await apiFetchRaw(`${API}/orders/${id}/status`, {
      method:'PATCH', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ status: newStatus }),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const idx = (allBestellingen||[]).findIndex(x => x.id == id);
      if (idx >= 0) allBestellingen[idx].status = newStatus;
      renderBestellingen();
      openBestelling(id);
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = origText;
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = origText;
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   PERSONEEL
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderPersoneel() {
  const pers = DATA.personeel || [];
  document.getElementById('pers-subtitle').textContent = t('staff.subtitle', { count: pers.length });

  document.getElementById('pers-grid').innerHTML = pers.length ? pers.map((p,i) => `
    <div class="card u394">
      <div class="u208">
        <div class="u539 ${avatarColor(i)}">${esc(initials(p.name||p.first_name))}</div>
        <div><div class="u349">${esc([p.first_name, p.name].filter(Boolean).join(' ') || p.name || '')}</div><div class="u2">${esc(p.role||p.job_title||'Medewerker')}</div></div>
      </div>
      ${p.email ? `<div class="u77">${esc(p.email)}</div>` : ''}
      ${p.phone ? `<div class="u77">${esc(p.phone)}</div>` : ''}
      <div class="u236">
        <span class="badge u32">Actief</span>
        <button class="btn-g u58" data-action-click="openPersDetail" data-args-click='[${Number(p.id)||0}]'>Profiel</button>
      </div>
    </div>`).join('') : `<div class="u143">${esc(t('staff.none'))}</div>`;
}

export function openNewMedewerker() {
  ['nmed-voornaam','nmed-naam','nmed-email','nmed-telefoon'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nmed-rol').value    = 'monteur';
  document.getElementById('nmed-tarief').value = '0';
  document.getElementById('nmed-err').style.display = 'none';
  document.getElementById('nmed-btn').disabled = false;
  document.getElementById('nmed-btn').textContent = 'Medewerker aanmaken';
  window.openModal('mo-new-medewerker');
}

export async function saveNewMedewerker() {
  const errEl = document.getElementById('nmed-err');
  const btn   = document.getElementById('nmed-btn');
  errEl.style.display = 'none';
  const first  = document.getElementById('nmed-voornaam').value.trim();
  const last   = document.getElementById('nmed-naam').value.trim();
  const email  = document.getElementById('nmed-email').value.trim();
  const tarief = parseFloat(document.getElementById('nmed-tarief').value) || 0;
  if (!first || !last) { errEl.textContent = 'Voornaam en naam zijn verplicht'; errEl.style.display = 'block'; return; }
  if (email && !isValidEmailAddress(email)) { errEl.textContent = 'Geef een geldig e-mailadres in'; errEl.style.display = 'block'; return; }
  if (tarief < 0) { errEl.textContent = 'Uurtarief mag niet negatief zijn'; errEl.style.display = 'block'; return; }
  const payload = {
    first_name: first, name: last,
    email:       document.getElementById('nmed-email').value.trim()||undefined,
    phone:       document.getElementById('nmed-telefoon').value.trim()||undefined,
    role:        document.getElementById('nmed-rol').value,
    hourly_rate: parseFloat(document.getElementById('nmed-tarief').value)||0,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  btn.disabled = true; btn.textContent = 'Aanmaken\u2026';
  try {
    const r = await apiFetchRaw(`${API}/employees`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      if (!DATA.personeel) DATA.personeel = [];
      DATA.personeel.push({ ...payload, ...(j.data || {}), id: j.data?.id || Date.now() });
      renderPersoneel();
      window.closeModal('mo-new-medewerker');
    } else {
      errEl.textContent = j.error?.message || j.message || 'Fout bij aanmaken';
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Medewerker aanmaken';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Medewerker aanmaken';
  }
}

export function openPersDetail(id) {
  const p = (DATA.personeel||[]).find(x => x.id == id);
  if (!p) return;
  const name = [p.first_name, p.name].filter(Boolean).join(' ') || '#' + id;
  document.getElementById('mo-wo-content').innerHTML = `
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' class="u10">\u2715</button>
    <div class="u211">
      <div class="u437">${esc(initials(name))}</div>
      <div>
        <div class="u59">${esc(name)}</div>
        <div class="u8">${esc(p.role||p.job_title||'Medewerker')}</div>
      </div>
    </div>
    <div class="u54">
      <div><div class="lbl">E-mail</div><div class="u3">${esc(p.email||'\u2014')}</div></div>
      <div><div class="lbl">Telefoon</div><div class="u3">${esc(p.phone||'\u2014')}</div></div>
      <div><div class="lbl">Uurtarief</div><div class="u320">${fmtEur(p.hourly_rate||0)}/u</div></div>
      <div><div class="lbl">Status</div><div>${p.is_active !== false ? '<span class="badge u32">Actief</span>' : '<span class="badge u34">Inactief</span>'}</div></div>
    </div>
    <div class="u23">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
    </div>`;
  window.openModal('mo-wo');
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   VERVANGWAGENS
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderVervangwagens() {
  const vcs = DATA.vervangwagens || [];
  document.getElementById('vc-subtitle').textContent = t('replacement.subtitle', { count: vcs.length });

  const gridEl = document.getElementById('vc-grid');
  if (vcs.length === 0) {
    gridEl.innerHTML = `<div class="u90">${esc(t('replacement.none'))}</div>`;
    return;
  }
  gridEl.innerHTML = vcs.map(v => {
    const avail = v.status === 'available' || v.status === 'beschikbaar' || v.is_available;
    const statusBadge = avail
      ? '<span class="badge u32">Beschikbaar</span>'
      : v.status === 'onderhoud'
        ? '<span class="badge u34">Onderhoud</span>'
        : '<span class="badge u68">In gebruik</span>';
    return `<div class="card u22">
      <div class="u240">
        <div class="u85">${esc(v.make||'')} ${esc(v.model||v.name||'')}</div>
        ${statusBadge}
      </div>
      ${v.license_plate ? plateHTML(v.license_plate) : ''}
      <div>${vinHTML(v, { missing: true })}</div>
      ${v.mileage ? `<div class="u290">${parseInt(v.mileage).toLocaleString()} km</div>` : ''}
      <div class="u361">
        <button class="btn-p u121" data-action-click="openNewReservering" data-args-click='[${Number(v.id)||0}]'>Reserveer</button>
        <button class="btn-g u58" data-action-click="toggleVCStatus" data-args-click='[${Number(v.id)||0},{"$event":1}]'>
          ${(v.status==='available'||v.status==='beschikbaar'||v.is_available) ? '\u2192 In gebruik' : '\u2192 Beschikbaar'}
        </button>
      </div>
    </div>`;
  }).join('');
}

export async function toggleVCStatus(id, ev) {
  if (ev) ev.stopPropagation();
  const vc = (DATA.vervangwagens||[]).find(x => x.id == id);
  if (!vc) return;
  const isAvail = vc.status === 'available' || vc.status === 'beschikbaar' || vc.is_available == 1 || vc.is_available === true;
  const newStatus = isAvail ? 'verhuurd' : 'beschikbaar';
  const btn = ev && ev.currentTarget;
  if (btn) { btn.disabled = true; btn.textContent = '\u2026'; }
  try {
    const r = await apiFetchRaw(`${API}/replacement-vehicles/${id}`, {
      method:'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ status: newStatus }),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      vc.status = newStatus; vc.is_available = !isAvail;
      renderVervangwagens();
    } else {
      alert(apiErrorMessage(j, 'Fout bij statuswissel'));
      if (btn) { btn.disabled = false; btn.textContent = isAvail ? '\u2192 In gebruik' : '\u2192 Beschikbaar'; }
    }
  } catch(e) {
    alert(networkErrorMessage(e));
    if (btn) { btn.disabled = false; btn.textContent = isAvail ? '\u2192 In gebruik' : '\u2192 Beschikbaar'; }
  }
}

export function openNewReservering(vehicleId) {
  const sel = document.getElementById('nrv-vehicle');
  sel.innerHTML = '<option value="">\u2014 Selecteer voertuig \u2014</option>';
  (DATA.vervangwagens || []).filter(v => v.status === 'beschikbaar').forEach(v => {
    const opt = document.createElement('option');
    opt.value = v.id;
    opt.textContent = `${v.make||''} ${v.model||''} \u2014 ${v.license_plate||''}${vinOf(v) ? ' · VIN ' + vinOf(v) : ''}`.trim();
    sel.appendChild(opt);
  });
  if (vehicleId) sel.value = vehicleId;
  document.getElementById('nrv-start').value    = todayISO();
  document.getElementById('nrv-end').value      = '';
  document.getElementById('nrv-renter').value   = '';
  document.getElementById('nrv-rate').value     = '';
  document.getElementById('nrv-mileage').value  = '';
  document.getElementById('nrv-err').style.display = 'none';
  document.getElementById('nrv-btn').disabled = false;
  document.getElementById('nrv-btn').textContent = 'Uitleen registreren';
  window.openModal('mo-new-reservering');
}

export async function saveNewReservering() {
  const errEl = document.getElementById('nrv-err');
  const btn   = document.getElementById('nrv-btn');
  errEl.style.display = 'none';
  const vehicleId = document.getElementById('nrv-vehicle').value;
  const renter    = document.getElementById('nrv-renter').value.trim();
  const startDate = document.getElementById('nrv-start').value;
  const endDate   = document.getElementById('nrv-end').value;
  const mileageRaw = document.getElementById('nrv-mileage').value;
  const rateRaw    = document.getElementById('nrv-rate').value;
  if (!vehicleId) { errEl.textContent = 'Selecteer een voertuig'; errEl.style.display = 'block'; return; }
  if (!renter)    { errEl.textContent = 'Huurder is verplicht';   errEl.style.display = 'block'; return; }
  if (startDate && endDate && endDate < startDate) { errEl.textContent = 'Einddatum moet gelijk of na startdatum liggen'; errEl.style.display = 'block'; return; }
  if (mileageRaw && parseInt(mileageRaw, 10) < 0) { errEl.textContent = 'Kilometerstand mag niet negatief zijn'; errEl.style.display = 'block'; return; }
  if (rateRaw && parseFloat(rateRaw) < 0) { errEl.textContent = 'Dagprijs mag niet negatief zijn'; errEl.style.display = 'block'; return; }

  const payload = {
    status:       'verhuurd',
    renter,
    rental_start: document.getElementById('nrv-start').value   || undefined,
    rental_end:   document.getElementById('nrv-end').value     || undefined,
    mileage:      parseInt(document.getElementById('nrv-mileage').value) || undefined,
    daily_rate:   parseFloat(document.getElementById('nrv-rate').value)  || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Registreren\u2026';
  try {
    const r = await apiFetchRaw(`${API}/replacement-vehicles/${vehicleId}`, {
      method:'PUT', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const v = (DATA.vervangwagens || []).find(x => x.id == vehicleId);
      if (v) Object.assign(v, payload);
      renderVervangwagens();
      window.closeModal('mo-new-reservering');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij registreren');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Uitleen registreren';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Uitleen registreren';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   CONTRACTEN
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderContracten() {
  const cons = DATA.contracten || [];
  document.getElementById('con-subtitle').textContent = t('contracts.subtitle', { count: cons.length });

  document.getElementById('con-tbody').innerHTML = cons.length ? cons.map(c => {
    const active = ['active','actief'].includes((c.status||'').toLowerCase()) || c.is_active == 1;
    return `<tr>
      <td class="u29">${esc(c.contract_number||c.id)}</td>
      <td class="u28">${esc(c.customer_name||c.customer_id||'\u2014')}${vinOf(c) ? `<div>${vinHTML(c)}</div>` : ''}</td>
      <td class="u4">${esc(((c.type||c.contract_type||'\u2014')+'').replace(/^./, ch => ch.toUpperCase()))}</td>
      <td class="u125">${esc(c.frequency||'\u2014')}</td>
      <td class="u8">${fmtDate(c.start_date)}</td>
      <td class="u4">${fmtDate(c.end_date)}</td>
      <td class="u12">${fmtEur(c.amount||c.annual_value||c.yearly_value||c.value)}</td>
      <td>${active ? '<span class="badge u32">Actief</span>' : '<span class="badge u34">Vervallen</span>'}</td>
    </tr>`;
  }).join('') : `<tr><td colspan="8" class="u7">${esc(t('contracts.none'))}</td></tr>`;
}

export function openNewContract() {
  const sel = document.getElementById('ncon-klant');
  sel.innerHTML = '<option value="">\u2014 Selecteer klant \u2014</option>';
  (allKlanten || []).forEach(k => {
    const opt = document.createElement('option');
    opt.value = k.id;
    opt.textContent = k.name || k.company_name || `Klant ${k.id}`;
    sel.appendChild(opt);
  });
  ['ncon-start','ncon-end'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('ncon-start').value = todayISO();
  document.getElementById('ncon-amount').value = '';
  document.getElementById('ncon-desc').value   = '';
  document.getElementById('ncon-autoinv').checked   = false;
  document.getElementById('ncon-autorenew').checked  = false;
  document.getElementById('ncon-err').style.display  = 'none';
  document.getElementById('ncon-btn').disabled = false;
  document.getElementById('ncon-btn').textContent = 'Contract aanmaken';
  window.openModal('mo-new-contract');
}

export async function saveNewContract() {
  const errEl = document.getElementById('ncon-err');
  const btn   = document.getElementById('ncon-btn');
  errEl.style.display = 'none';
  const customer_id = document.getElementById('ncon-klant').value;
  const start_date  = document.getElementById('ncon-start').value;
  const end_date    = document.getElementById('ncon-end').value;
  const amountRaw   = document.getElementById('ncon-amount').value;
  if (!customer_id) { errEl.textContent = 'Selecteer een klant';       errEl.style.display = 'block'; return; }
  if (!start_date)  { errEl.textContent = 'Startdatum is verplicht';   errEl.style.display = 'block'; return; }
  if (!end_date)    { errEl.textContent = 'Einddatum is verplicht';    errEl.style.display = 'block'; return; }
  if (end_date && end_date < start_date) { errEl.textContent = 'Einddatum moet gelijk of na startdatum liggen'; errEl.style.display = 'block'; return; }
  if (amountRaw && parseFloat(amountRaw) < 0) { errEl.textContent = 'Bedrag mag niet negatief zijn'; errEl.style.display = 'block'; return; }

  const klant = (allKlanten || []).find(k => k.id == customer_id);
  const payload = {
    customer_id:   parseInt(customer_id),
    customer_name: klant ? (klant.name || klant.company_name) : undefined,
    type:          document.getElementById('ncon-type').value,
    start_date,
    end_date:      document.getElementById('ncon-end').value     || undefined,
    amount:        parseFloat(document.getElementById('ncon-amount').value) || undefined,
    frequency:     document.getElementById('ncon-freq').value,
    description:   document.getElementById('ncon-desc').value.trim() || undefined,
    auto_invoice:  document.getElementById('ncon-autoinv').checked  ? 1 : 0,
    auto_renewal:  document.getElementById('ncon-autorenew').checked ? 1 : 0,
    status:        'actief',
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Aanmaken\u2026';
  try {
    const r = await apiFetchRaw(`${API}/contracts`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.contract || {};
      if (!DATA.contracten) DATA.contracten = [];
      DATA.contracten.unshift({ id: saved.id || Date.now(), ...payload, ...saved });
      renderContracten();
      window.closeModal('mo-new-contract');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Contract aanmaken';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Contract aanmaken';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   VLOOTBEHEER
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderFleet() {
  const fleet = DATA.fleet || [];
  document.getElementById('fleet-subtitle').textContent = t('fleet.subtitle', { count: fleet.length });

  document.getElementById('fleet-tbody').innerHTML = fleet.length ? fleet.map(f => `
    <tr>
      <td>${plateHTML(f.license_plate)}</td>
      <td>${vinHTML(f, { label: false, missing: true })}</td>
      <td class="u28">${esc(f.make||'')} ${esc(f.model||'')} ${f.year?esc(String(f.year)):''}</td>
      <td>${esc(f.customer_name||f.fleet_name||'\u2014')}</td>
      <td class="u79">${f.mileage ? parseInt(f.mileage).toLocaleString()+' km' : '\u2014'}</td>
      <td class="u304">${fmtEur((parseFloat(f.monthly_fuel||0)+parseFloat(f.monthly_maintenance||0)+parseFloat(f.monthly_insurance||0)+parseFloat(f.monthly_depreciation||0)).toFixed(2))}</td>
      <td><span class="badge ${f.status==='onderhoud' ? 'u34' : f.status==='inactief' ? 'u477' : 'u32'}">${esc(((f.status||'actief')+'').replace(/^./, ch => ch.toUpperCase()))}</span></td>
    </tr>`).join('') : `<tr><td colspan="7" class="u7">${esc(t('fleet.none'))}</td></tr>`;
}

export function openNewVlootvoertuig() {
  ['nvl-kenteken','nvl-merk','nvl-model','nvl-jaar','nvl-klant','nvl-km','nvl-vin'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  const errEl = document.getElementById('nvl-err'); if (errEl) errEl.style.display = 'none';
  const btn = document.getElementById('nvl-btn'); if (btn) { btn.disabled = false; btn.textContent = 'Toevoegen'; }
  window.openModal('mo-new-vlootvoertuig');
}

export async function saveNewVlootvoertuig() {
  const errEl = document.getElementById('nvl-err');
  const btn   = document.getElementById('nvl-btn');
  if (errEl) errEl.style.display = 'none';
  const plate = document.getElementById('nvl-kenteken').value.trim().toUpperCase();
  const yearRaw    = document.getElementById('nvl-jaar').value;
  const mileageRaw = document.getElementById('nvl-km').value;
  if (!plate) { if (errEl) { errEl.textContent = 'Kenteken is verplicht'; errEl.style.display = 'block'; } return; }
  const fleetVin = normalizeVin(document.getElementById('nvl-vin')?.value || '');
  if (!fleetVin) {
    if (errEl) { errEl.textContent = t('vin.required'); errEl.style.display = 'block'; }
    document.getElementById('nvl-vin')?.focus(); return;
  }
  if (!isValidVin(fleetVin)) {
    if (errEl) { errEl.textContent = t('vin.invalid'); errEl.style.display = 'block'; }
    document.getElementById('nvl-vin')?.focus(); return;
  }
  if (yearRaw) {
    const year = parseInt(yearRaw, 10);
    const thisYear = new Date().getFullYear() + 1;
    if (Number.isNaN(year) || year < 1900 || year > thisYear) {
      if (errEl) { errEl.textContent = `Bouwjaar moet tussen 1900 en ${thisYear} liggen`; errEl.style.display = 'block'; } return;
    }
  }
  if (mileageRaw && parseInt(mileageRaw, 10) < 0) {
    if (errEl) { errEl.textContent = 'Kilometerstand mag niet negatief zijn'; errEl.style.display = 'block'; } return;
  }
  const payload = {
    license_plate: plate,
    make:       document.getElementById('nvl-merk').value.trim()||undefined,
    model:      document.getElementById('nvl-model').value.trim()||undefined,
    year:       parseInt(document.getElementById('nvl-jaar').value)||undefined,
    customer_name: document.getElementById('nvl-klant').value.trim()||undefined,
    vin:        fleetVin,
    mileage:    parseInt(document.getElementById('nvl-km').value)||undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  if (btn) { btn.disabled = true; btn.textContent = 'Toevoegen\u2026'; }
  try {
    const r = await apiFetchRaw(`${API}/fleet`, {
      method:'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      if (!DATA.fleet) DATA.fleet = [];
      DATA.fleet.push(j.data || { ...payload, id: Date.now() });
      renderFleet();
      window.closeModal('mo-new-vlootvoertuig');
    } else {
      if (errEl) { errEl.textContent = vinServerError(r.status, j) || j.error?.message || j.message || 'Fout'; errEl.style.display = 'block'; }
      if (btn) { btn.disabled = false; btn.textContent = 'Toevoegen'; }
    }
  } catch(e) {
    if (errEl) { errEl.textContent = networkErrorMessage(e); errEl.style.display = 'block'; }
    if (btn) { btn.disabled = false; btn.textContent = 'Toevoegen'; }
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   CAR HOTEL
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderCarHotel() {
  const spots = DATA.carhotel || [];
  const grid = document.getElementById('ch-grid');
  const sub  = document.getElementById('ch-subtitle');
  const vrij  = spots.filter(s => s.status === 'vrij').length;
  const bezet = spots.filter(s => s.status !== 'vrij').length;
  if (sub) sub.textContent = t('carhotel.subtitleCount', { count: spots.length, free: vrij, occupied: bezet });
  if (!grid) return;
  if (spots.length === 0) {
    grid.innerHTML = `<div class="u193">${esc(t('carhotel.none'))}</div>`;
    return;
  }
  grid.innerHTML = spots.map(s => {
    const isVrij = s.status === 'vrij';
    const borderCls = isVrij ? 'u506' : 'u507';
    const badgeCls = isVrij ? 'u176' : 'u68';
    const typeIcon = s.type === 'binnen' ? '\ud83c\udfe0' : '\ud83c\udf27\ufe0f';
    return `<div class="card u22 ${borderCls}">
      <div class="u244">
        <div class="u353">${typeIcon} ${esc(s.number)}</div>
        <span class="badge ${badgeCls}">${esc(isVrij ? t('carhotel.free') : t('carhotel.occupied'))}</span>
      </div>
      <div class="u77">${esc(s.type==='binnen' ? t('carhotel.indoor') : t('carhotel.outdoor'))}</div>
      ${s.customer_name ? `<div class="u340">${esc(s.customer_name)}</div>` : ''}
      ${s.vehicle_info ? `<div class="u79">${esc(s.vehicle_info)}</div>` : ''}
      ${s.occupied_since ? `<div class="u272">${esc(t('carhotel.takenSince'))} ${fmtDate(s.occupied_since)}</div>` : ''}
      <div class="u367">
        <span class="u305">${fmtEur(s.price)}/seizoen</span>
        <button class="btn-g u78" data-action-click="openCarHotelSpot" data-args-click='[${Number(s.id)||0},${isVrij?1:0}]'>${isVrij ? 'Innemen' : 'Detail'}</button>
      </div>
    </div>`;
  }).join('');
}

let _editCarHotelId = null;
export function openNewCarHotel() {
  _editCarHotelId = null;
  ['nch-klant','nch-vrtg','nch-nr','nch-prijs'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nch-type').value   = 'binnen';
  document.getElementById('nch-status').value = 'bezet';
  document.getElementById('nch-datum').value  = todayISO();
  document.getElementById('nch-err').style.display = 'none';
  document.getElementById('nch-btn').disabled = false;
  document.getElementById('nch-btn').textContent = 'Inname registreren';
  window.openModal('mo-new-carhotel');
}

export async function saveNewCarHotel() {
  const errEl = document.getElementById('nch-err');
  const btn   = document.getElementById('nch-btn');
  errEl.style.display = 'none';
  const klant    = document.getElementById('nch-klant').value.trim();
  const prijsRaw = document.getElementById('nch-prijs').value;
  if (!klant) { errEl.textContent = 'Klantnaam is verplicht'; errEl.style.display = 'block'; return; }
  if (!document.getElementById('nch-nr').value.trim()) { errEl.textContent = 'Plaatsnummer is verplicht'; errEl.style.display = 'block'; return; }
  if (prijsRaw && parseFloat(prijsRaw) < 0) { errEl.textContent = 'Prijs mag niet negatief zijn'; errEl.style.display = 'block'; return; }

  const payload = {
    customer_name:  klant,
    vehicle_info:   document.getElementById('nch-vrtg').value.trim() || undefined,
    type:           document.getElementById('nch-type').value,
    status:         document.getElementById('nch-status').value,
    number:         document.getElementById('nch-nr').value.trim() || undefined,
    price:          parseFloat(document.getElementById('nch-prijs').value) || undefined,
    occupied_since: document.getElementById('nch-datum').value || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Registreren\u2026';
  try {
    const r = await apiFetchRaw(_editCarHotelId ? `${API}/car-hotel/${_editCarHotelId}` : `${API}/car-hotel`, {
      method: _editCarHotelId ? 'PUT' : 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (isApiSuccess(r, j)) {
      const saved = j.data || j.spot || {};
      if (!DATA.carhotel) DATA.carhotel = [];
      if (_editCarHotelId) {
        const idx = DATA.carhotel.findIndex(x => x.id == _editCarHotelId);
        if (idx >= 0) DATA.carhotel[idx] = { ...DATA.carhotel[idx], ...payload, ...saved };
      } else {
        DATA.carhotel.unshift({ id: saved.id || Date.now(), ...payload, ...saved });
      }
      renderCarHotel();
      window.closeModal('mo-new-carhotel');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij registreren');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Inname registreren';
    }
  } catch(e) {
    errEl.textContent = networkErrorMessage(e);
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Inname registreren';
  }
}

export function openCarHotelSpot(id, isVrij) {
  const s = (DATA.carhotel||[]).find(x => x.id == id);
  if (!s) return;
  if (isVrij) {
    openNewCarHotel();
    _editCarHotelId = s.id;
    document.getElementById('nch-nr').value = s.number || '';
    document.getElementById('nch-type').value = s.type || 'binnen';
    document.getElementById('nch-status').value = 'bezet';
    if (s.price) document.getElementById('nch-prijs').value = s.price;
  } else {
    const moEl = document.getElementById('mo-wo');
    document.getElementById('mo-wo-content').innerHTML = `
      <button data-action-click="closeModal" data-args-click='["mo-wo"]' class="u10">\u2715</button>
      <div class="u329">
        \ud83c\udd7f\ufe0f Plaats ${esc(s.number||'\u2014')}
        <span class="badge u180">Bezet</span>
      </div>
      <div class="u54">
        <div><div class="lbl">Type</div><div>${esc(s.type==='binnen' ? t('carhotel.indoor') : t('carhotel.outdoor'))}</div></div>
        <div><div class="lbl">Prijs</div><div class="u29">${fmtEur(s.price)}/seizoen</div></div>
        <div><div class="lbl">Klant</div><div class="u12">${esc(s.customer_name||'\u2014')}</div></div>
        <div><div class="lbl">Voertuig</div><div>${esc(s.vehicle_info||'\u2014')}</div></div>
        <div><div class="lbl">Ingenomen sinds</div><div>${fmtDate(s.occupied_since)}</div></div>
        <div><div class="lbl">Verwacht vrij</div><div>${fmtDate(s.expected_out||s.expected_until)}</div></div>
      </div>
      ${s.notes ? `<div class="card u380">${esc(s.notes)}</div>` : ''}
      <div class="u23">
        <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      </div>`;
    window.openModal('mo-wo');
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   GARAGEREGISTER
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderGarageregister() {
  const gr = DATA.garageregister || [];
  document.getElementById('gr-subtitle').textContent = t('register.subtitleCount', { count: gr.length });

  const regNr = (g, i) => pick(g, ['register_number', 'sequence_number', 'volgnummer', 'number']) ?? g.id ?? (i + 1);
  document.getElementById('gr-subtitle').textContent =
    t('register.subtitleCount', { count: gr.length }) + (gr.length > 100 ? t('register.first100') : '');
  document.getElementById('gr-tbody').innerHTML = gr.length ? gr.slice(0,100).map((g, i) => {
    const isOut = g.date_out || g.departure_date || g.returned_at || g.checkout_date;
    return `<tr>
      <td class="u29">${esc(regNr(g, i))}</td>
      <td class="u8">${fmtDate(g.date_in||g.entry_date||g.received_at||g.checkin_date||g.created_at)}</td>
      <td>${plateHTML(g.license_plate)}</td>
      <td class="u28">${vinOf(g) ? vinHTML(g, { label: false }) : esc(g.customer_name||'\u2014')}</td>
      <td class="u4">${esc(g.description||g.reason||g.workorder_number||'\u2014')}</td>
      <td class="u4">${esc(g.invoice_number||'\u2014')}</td>
      <td class="u4">${fmtDate(g.date_out||g.expected_completion||g.expected_ready)}</td>
      <td><span class="badge ${isOut ? 'u32' : 'u68'}">${esc(isOut ? t('register.delivered') : t('register.present'))}</span></td>
    </tr>`;
  }).join('') + truncatedRow(100, gr.length, 8) : `<tr><td colspan="8" class="u7">${esc(t('register.none'))}</td></tr>`;
}

/* Statistieken-rendering staat in modules/statistieken.js (updateStats);
   hier stond een tweede, uitgeklede kopie die window.updateStats kon
   overschrijven afhankelijk van laadvolgorde. */


export function exportRegisterCSV() {
  const gr = DATA.garageregister || [];
  const rows = [['Nr', 'Datum ontvangst', 'Kenteken', 'Chassis', 'Code', 'Factuur', 'Omschrijving', 'Datum uit', 'Status']];
  gr.forEach((g, i) => rows.push([
    pick(g, ['register_number', 'sequence_number', 'volgnummer', 'number']) ?? g.id ?? (i + 1),
    g.date_in || g.entry_date || g.created_at || '', g.license_plate || '',
    vinOf(g), g.code ?? '', g.invoice_number || '',
    g.description || g.reason || '',
    g.date_out || g.departure_date || g.returned_at || '',
    (g.date_out || g.departure_date || g.returned_at) ? 'Afgeleverd' : 'Aanwezig',
  ]));
  const csv = rows.map(r => r.map(csvCell).join(';')).join('\n');
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' }));
  a.download = 'garageregister.csv';
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 3000);
}

// Server-export van het registerboek (defensief):
// GET garage-register/export → bestand; 404 = nog niet beschikbaar,
// gebruik dan de CSV-export hierboven.
export async function exportRegisterServer(btn) {
  if (!guardStart('register-export')) return;
  if (btn) btn.disabled = true;
  try {
    const r = await apiFetchRaw(`${API}/garage-register/export`,
      {});
    if (!r.ok) {
      const j = await readJson(r);
      alert(beErrorMessage(r.status, j, 'Register-export mislukt.') +
        (r.status === 404 ? ' Gebruik voorlopig "Export CSV".' : ''));
      return;
    }
    const type = r.headers.get('content-type') || '';
    const ext = type.includes('pdf') ? 'pdf' : type.includes('zip') ? 'zip' : 'csv';
    await downloadResponseBlob(r, `garageregister-export.${ext}`);
  } catch (e) {
    alert(networkErrorMessage(e));
  } finally {
    guardEnd('register-export');
    if (btn) btn.disabled = false;
  }
}

export function nieuweOntvangst(prefill) {
  document.getElementById('ngr-kenteken').value = (prefill?.plate || '').toUpperCase();
  document.getElementById('ngr-chassis').value = normalizeVin(prefill?.chassis || prefill?.vin || '');
  document.getElementById('ngr-desc').value = prefill?.desc || '';
  document.getElementById('ngr-err').style.display = 'none';
  window.openModal('mo-new-register');
}

export async function saveOntvangst() {
  const plate = document.getElementById('ngr-kenteken').value.trim().toUpperCase();
  const chassis = normalizeVin(document.getElementById('ngr-chassis').value);
  document.getElementById('ngr-chassis').value = chassis;
  const desc = document.getElementById('ngr-desc').value.trim();
  const errEl = document.getElementById('ngr-err');
  if (!plate) { errEl.textContent = 'Kenteken is verplicht.'; errEl.style.display = 'block'; return; }
  if (!chassis) { errEl.textContent = t('vin.required'); errEl.style.display = 'block'; document.getElementById('ngr-chassis').focus(); return; }
  if (!isValidVin(chassis)) { errEl.textContent = t('vin.invalid'); errEl.style.display = 'block'; document.getElementById('ngr-chassis').focus(); return; }
  const btn = document.querySelector('#mo-new-register [data-action-click="saveOntvangst"]');
  if (btn?.disabled) return;
  if (btn) btn.disabled = true;
  const payload = { license_plate: plate, chassis_number: chassis, description: desc, date_in: todayISO(), code: 1 };
  try {
    const r = await apiFetchRaw(`${API}/garage-register`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await readJson(r);
    if (!isApiSuccess(r, j)) {
      errEl.textContent = vinServerError(r.status, j) || apiErrorMessage(j, 'Aanmaken mislukt');
      errEl.style.display = 'block';
      if (r.status === 422 || r.status === 409) document.getElementById('ngr-chassis').focus();
      return;
    }
    // POST-response bevat alleen {id, sequence_number}: de volledige
    // rij ophalen, anders toont de tabel een lege kenteken/chassis.
    // Valt de refetch uit, dan vult de payload de rij alsnog.
    let row = { ...payload, ...(j.data || {}) };
    if (j.data?.id) {
      try {
        const gr = await apiFetchRaw(`${API}/garage-register/${j.data.id}`,
          {});
        const gj = await readJson(gr);
        if (isApiSuccess(gr, gj) && gj.data) row = { ...row, ...gj.data };
      } catch (_) { /* payload-rij blijft staan */ }
    }
    if (!DATA.garageregister) DATA.garageregister = [];
    const existingIdx = DATA.garageregister.findIndex(x => x.id != null && x.id == row.id);
    if (existingIdx >= 0) DATA.garageregister[existingIdx] = row;
    else DATA.garageregister.unshift(row);
    renderGarageregister();
    window.closeModal('mo-new-register');
  } catch (e) { errEl.textContent = networkErrorMessage(e); errEl.style.display = 'block'; }
  finally { if (btn) btn.disabled = false; }
}

/* ──── Register all on window ──── */
window.renderKasboek        = renderKasboek;
window.saveKasboekEntry     = saveKasboekEntry;
window.exportKasboekCODA    = exportKasboekCODA;
window.renderVoorraad       = renderVoorraad;
window.filterVoorraad       = filterVoorraad;
window.filterVoorraadVin    = filterVoorraadVin;
window.openNewArtikel       = openNewArtikel;
window.saveNewArtikel       = saveNewArtikel;
window.renderLeveranciers   = renderLeveranciers;
window.showLeverancier      = showLeverancier;
window.saveSupplierCredentials = saveSupplierCredentials;
window.filterLeveranciers   = filterLeveranciers;
window.openNewLeverancier   = openNewLeverancier;
window.saveNewLeverancier   = saveNewLeverancier;
window.openEditLeverancier  = openEditLeverancier;
window.saveEditLeverancier  = saveEditLeverancier;
window.renderBestellingen   = renderBestellingen;
window.filterBestellingen   = filterBestellingen;
window.openNewBestelling    = openNewBestelling;
window.saveNewBestelling    = saveNewBestelling;
window.openBestelling       = openBestelling;
window.updateBestStatus     = updateBestStatus;
window.receiveBestelling    = receiveBestelling;
window.renderPersoneel      = renderPersoneel;
window.openNewMedewerker    = openNewMedewerker;
window.saveNewMedewerker    = saveNewMedewerker;
window.openPersDetail       = openPersDetail;
window.renderVervangwagens  = renderVervangwagens;
window.toggleVCStatus       = toggleVCStatus;
window.openNewReservering   = openNewReservering;
window.saveNewReservering   = saveNewReservering;
window.renderContracten     = renderContracten;
window.openNewContract      = openNewContract;
window.saveNewContract      = saveNewContract;
window.renderFleet          = renderFleet;
window.openNewVlootvoertuig = openNewVlootvoertuig;
window.saveNewVlootvoertuig = saveNewVlootvoertuig;
window.renderCarHotel       = renderCarHotel;
window.openNewCarHotel      = openNewCarHotel;
window.saveNewCarHotel      = saveNewCarHotel;
window.openCarHotelSpot     = openCarHotelSpot;
window.renderGarageregister = renderGarageregister;

window.exportRegisterCSV = exportRegisterCSV;
window.exportRegisterServer = exportRegisterServer;
window.nieuweOntvangst = nieuweOntvangst;
window.saveOntvangst = saveOntvangst;
