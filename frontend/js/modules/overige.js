/**
 * GaragePro — Overige Module
 * Catch-all for smaller domain screens:
 *   Kasboek, Voorraad, Leveranciers, Bestellingen, Personeel,
 *   Vervangwagens, Contracten, Vlootbeheer, Car Hotel,
 *   Garageregister, Statistieken.
 *
 * @module modules/overige
 */

import {
  API, token, DATA,
  allWO, allKlanten, allFacturen,
  allLeveranciers, allBestellingen,
} from '../state.js';
import { apiFetch, apiErrorMessage, apiFetchRaw } from '../api.js';
import {
  esc, fmtDate, fmtEur, plateHTML,
  initials, avatarColor, isValidEmailAddress, invStatusBadge,
} from '../utils.js';

/* ──── local state ──── */
let _editLevId = null;

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   KASBOEK
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderKasboek() {
  const kd = document.getElementById('kas-datum');
  if (kd && !kd.value) kd.value = new Date().toISOString().slice(0, 10);
  const kas = DATA.kas || [];
  const inkomsten = kas.filter(k => ['in','income','ontvangst','credit'].includes((k.transaction_type||k.type||'').toLowerCase()));
  const uitgaven  = kas.filter(k => ['out','uit','expense','uitgave','debit'].includes((k.transaction_type||k.type||'').toLowerCase()));
  const totIn  = inkomsten.reduce((s,k) => s + parseFloat(k.amount||k.credit||0), 0);
  const totUit = uitgaven.reduce((s,k) => s + parseFloat(k.amount||k.debit||0), 0);

  document.getElementById('kas-subtitle').textContent = `${kas.length} boekingen · Netto: ${fmtEur(totIn-totUit)}`;

  document.getElementById('kas-tbody').innerHTML = kas.length ? kas.slice(0,50).map(k => {
    const isIn = ['in','income','ontvangst','credit'].includes((k.transaction_type||k.type||'').toLowerCase());
    const amt = parseFloat(k.amount||k.credit||k.debit||0);
    return `<tr>
      <td style="font-size:12px;color:#777">${fmtDate(k.date||k.transaction_date||k.created_at)}</td>
      <td style="font-weight:500">${esc(k.description||k.memo||'\u2014')}</td>
      <td>${isIn ? '<span class="badge" style="background:#f0fdf4;color:#14532d">Ontvangst</span>' : '<span class="badge" style="background:#fef2f2;color:#991b1b">Uitgave</span>'}</td>
      <td style="font-weight:700;color:${isIn?'#16a34a':'#ef4444'}">${isIn?'+':'-'}${fmtEur(amt)}</td>
      <td style="font-size:12px;color:#777">${esc(k.reference||k.invoice_number||'\u2014')}</td>
    </tr>`;
  }).join('') : '<tr><td colspan="5" style="text-align:center;color:#555;padding:20px">Geen boekingen</td></tr>';

  document.getElementById('kas-summary').innerHTML = `
    <div class="sec" style="font-size:13px;margin-bottom:10px">Samenvatting</div>
    <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #2e2e2e"><span style="font-size:12px;color:#777">Ontvangsten</span><span style="font-weight:700;color:#16a34a">${fmtEur(totIn)}</span></div>
    <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #2e2e2e"><span style="font-size:12px;color:#777">Uitgaven</span><span style="font-weight:700;color:#ef4444">${fmtEur(totUit)}</span></div>
    <div style="display:flex;justify-content:space-between;padding:8px 0"><span style="font-size:12px;font-weight:700">Netto</span><span style="font-weight:800;font-size:15px">${fmtEur(totIn-totUit)}</span></div>`;
}

export async function saveKasboekEntry() {
  const errEl = document.getElementById('kas-err');
  const btn   = document.getElementById('kas-btn');
  errEl.style.display = 'none';

  const bedrag = parseFloat(document.getElementById('kas-bedrag').value);
  const omschr = document.getElementById('kas-omschr').value.trim();
  if (!bedrag || bedrag <= 0) { errEl.textContent = 'Voer een geldig bedrag in'; errEl.style.display = 'block'; return; }
  if (!omschr) { errEl.textContent = 'Omschrijving is verplicht'; errEl.style.display = 'block'; return; }

  const datum = document.getElementById('kas-datum').value || new Date().toISOString().slice(0,10);
  const payload = {
    date:        datum,
    type:        document.getElementById('kas-type').value,
    amount:      bedrag,
    description: omschr,
    category:    document.getElementById('kas-cat').value.trim() || undefined,
    reference:   document.getElementById('kas-ref').value.trim() || undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true; btn.textContent = 'Boeken\u2026';
  try {
    const r = await apiFetchRaw(`${API}/cashbook`, {
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block';
  }
  btn.disabled = false; btn.textContent = 'Boeken';
}

export async function exportKasboekCODA() {
  try {
    const r = await apiFetchRaw(`${API}/coda/export`, {headers:{'Authorization':`Bearer ${token}`}});
    if (r.ok) {
      const blob = await r.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = 'kasboek_export.csv'; a.click();
      URL.revokeObjectURL(url);
    } else {
      alert('CODA export niet beschikbaar. Controleer integratie-instellingen.');
    }
  } catch(e) { alert('CODA export mislukt: ' + e.message); }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   VOORRAAD
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderVoorraad(list) {
  const vr = list || DATA.voorraad || [];
  const low = vr.filter(a => parseFloat(a.quantity||a.stock_quantity||0) < parseFloat(a.min_quantity||a.minimum_quantity||0));
  document.getElementById('vr-subtitle').textContent = `${vr.length} artikelen \u00b7 ${low.length} onder minimumdrempel`;

  document.getElementById('vr-tbody').innerHTML = vr.length ? vr.map(a => {
    const qty = parseFloat(a.quantity||a.stock_quantity||0);
    const min = parseFloat(a.min_quantity||a.minimum_quantity||0);
    const isLow = qty < min;
    const status = isLow ? '<span class="badge" style="background:#fef3c7;color:#92400e">Laag</span>' : '<span class="badge" style="background:#f0fdf4;color:#14532d">OK</span>';
    return `<tr>
      <td style="font-weight:700;font-size:12px;color:#2563eb">${esc(a.part_code||a.article_number||a.sku||a.id)}</td>
      <td style="font-weight:500">${esc(a.part_name||a.description||a.name||'\u2014')}</td>
      <td style="font-size:12px">${esc((a.category||'\u2014').replace(/_/g,' '))}</td>
      <td style="font-weight:600">${qty} ${esc(a.unit||'st')}</td>
      <td style="font-size:12px;color:#777">${min} ${esc(a.unit||'st')}</td>
      <td style="font-size:12px;color:#777">${esc(a.location||a.storage_location||'\u2014')}</td>
      <td>${fmtEur(a.purchase_price||a.cost_price)}</td>
      <td style="font-weight:600">${fmtEur(a.sell_price||a.sale_price||a.selling_price)}</td>
      <td>${status}</td>
    </tr>`;
  }).join('') : '<tr><td colspan="9" style="text-align:center;color:#555;padding:20px">Geen artikelen</td></tr>';
}

export function filterVoorraad(q) {
  const filtered = (DATA.voorraad || []).filter(a =>
    JSON.stringify(a).toLowerCase().includes(q.toLowerCase())
  );
  renderVoorraad(filtered);
}

export function openNewArtikel() {
  document.getElementById('nar-lev').innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allLeveranciers.map(l => `<option value="${l.id}">${esc(l.name)}</option>`).join('');
  ['nar-naam','nar-code','nar-cat','nar-qty','nar-min','nar-inkoop','nar-verkoop','nar-loc'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nar-btw').value = '21';
  document.getElementById('nar-err').style.display = 'none';
  document.getElementById('nar-btn').disabled = false;
  document.getElementById('nar-btn').textContent = 'Artikel aanmaken';
  document.getElementById('mo-new-artikel').classList.remove('hidden');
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
  if (!naam) { errEl.textContent = 'Omschrijving is verplicht'; errEl.style.display = 'block'; return; }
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
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Artikel aanmaken';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   LEVERANCIERS
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderLeveranciers(list) {
  const levs = list || allLeveranciers;
  document.getElementById('lev-subtitle').textContent = `${levs.length} leveranciers`;
  document.getElementById('lev-list-header').textContent = `Leveranciers (${levs.length})`;

  document.getElementById('lev-list').innerHTML = levs.slice(0,100).map((l,i) => `
    <div class="kl-item ${i===0&&!list?'active':''}" data-action-click="showLeverancier" data-args-click='[${l.id}]'>
      <div style="font-weight:600;font-size:13px;color:#e8e0cc">${esc(l.name)}</div>
      ${l.category ? `<div style="font-size:11px;color:#666">${esc(l.category.replace(/_/g,' '))}</div>` : ''}
      ${l.city ? `<div style="font-size:11px;color:#555">${esc(l.city)}</div>` : ''}
    </div>`).join('');

  if (levs.length > 0 && !list) showLeverancier(levs[0].id);
}

export function showLeverancier(id) {
  const l = allLeveranciers.find(x => x.id == id);
  if (!l) return;
  document.getElementById('lev-detail').innerHTML = `
    <div style="padding:18px">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px">
        <div><div style="font-size:17px;font-weight:800;color:#e8e0cc">${esc(l.name)}</div><div style="font-size:12px;color:#777">${esc((l.category||'').replace(/_/g,' '))}${l.supplier_number?' \u00b7 '+esc(l.supplier_number):''}</div></div>
        <button class="btn-g" data-action-click="openEditLeverancier" data-args-click='[${l.id}]'>Bewerken</button>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px">
        <div><div class="lbl">Contactpersoon</div><div style="font-size:13px">${esc(l.contact_person||'\u2014')}</div></div>
        <div><div class="lbl">Email</div><div style="font-size:13px">${esc(l.email||'\u2014')}</div></div>
        <div><div class="lbl">Telefoon</div><div style="font-size:13px">${esc(l.phone||'\u2014')}</div></div>
        <div><div class="lbl">BTW</div><div style="font-size:13px">${esc(l.vat_number||'\u2014')}</div></div>
        <div><div class="lbl">Stad</div><div style="font-size:13px">${esc([l.city, l.country].filter(Boolean).join(', ')||'\u2014')}</div></div>
        <div><div class="lbl">Betaaltermijn</div><div style="font-size:13px">${l.payment_terms ? esc(l.payment_terms)+' dagen' : '\u2014'}</div></div>
      </div>
    </div>`;
}

export function filterLeveranciers(q) {
  renderLeveranciers(q ? allLeveranciers.filter(l => JSON.stringify(l).toLowerCase().includes(q.toLowerCase())) : null);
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
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success || r.ok) {
      const saved = j.data || j.supplier || {};
      allLeveranciers.unshift({ id: saved.id || Date.now(), ...payload, ...saved });
      renderLeveranciers();
      window.closeModal('mo-new-leverancier');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij toevoegen');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Leverancier toevoegen';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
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
      method:'PUT', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success || r.ok) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Opslaan';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   BESTELLINGEN
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderBestellingen(list) {
  const best = list || allBestellingen;
  const open = best.filter(b => !['DELIVERED','CANCELLED','AFGEHANDELD','COMPLETED','GEANNULEERD','received','cancelled'].includes(b.status));
  document.getElementById('best-subtitle').textContent = `${best.length} bestellingen \u00b7 ${open.length} openstaand`;

  const statusMap = {CONCEPT:'Aangevraagd',ORDERED:'Besteld',PARTIALLY_DELIVERED:'Gedeeltelijk',PARTIALLY_DELIVERED:'Gedeeltelijk',DELIVERED:'Ontvangen',GELEVERD:'Ontvangen',CANCELLED:'Geannuleerd',GEANNULEERD:'Geannuleerd',AFGEHANDELD:'Afgehandeld',COMPLETED:'Afgehandeld',draft:'Aangevraagd',ordered:'Besteld',partial:'Gedeeltelijk',received:'Ontvangen',cancelled:'Geannuleerd'};
  const statusStyle = {CONCEPT:'background:#fef9e7;color:#92400e',ORDERED:'background:#ede9fe;color:#4c1d95',PARTIALLY_DELIVERED:'background:#fef3c7;color:#78350f',PARTIALLY_DELIVERED:'background:#fef3c7;color:#78350f',DELIVERED:'background:#f0fdf4;color:#14532d',GELEVERD:'background:#f0fdf4;color:#14532d',CANCELLED:'background:#fef2f2;color:#991b1b',GEANNULEERD:'background:#fef2f2;color:#991b1b',AFGEHANDELD:'background:#e0f2fe;color:#0369a1',COMPLETED:'background:#e0f2fe;color:#0369a1',draft:'background:#fef9e7;color:#92400e',ordered:'background:#ede9fe;color:#4c1d95',partial:'background:#fef3c7;color:#78350f',received:'background:#f0fdf4;color:#14532d',cancelled:'background:#fef2f2;color:#991b1b'};

  document.getElementById('best-tbody').innerHTML = best.length ? best.map(b => {
    const st = b.status || 'draft';
    return `<tr>
      <td style="font-weight:700;color:#c18e1f">${esc(b.order_number||b.id)}</td>
      <td style="font-weight:500">${esc(b.supplier_name||b.supplier_id||'\u2014')}</td>
      <td style="font-size:12px;color:#777">${fmtDate(b.ordered_at||b.date||b.order_date||b.created_at)}</td>
      <td style="font-size:12px">${fmtDate(b.expected_delivery||b.delivery_date)}</td>
      <td style="font-weight:600">${fmtEur(b.total_price||b.total||b.total_amount)}</td>
      <td><span class="badge" style="${statusStyle[st]||''}">${statusMap[st]||st}</span></td>
      <td><button class="btn-g" style="font-size:11px;padding:4px 8px" data-action-click="openBestelling" data-args-click='[${b.id}]'>Detail</button></td>
    </tr>`;
  }).join('') : '<tr><td colspan="7" style="text-align:center;color:#555;padding:20px">Geen bestellingen</td></tr>';
}

export function filterBestellingen(s) {
  renderBestellingen(s ? allBestellingen.filter(b => b.status === s) : allBestellingen);
}

export function openNewBestelling() {
  document.getElementById('nbes-lev').innerHTML = '<option value="">\u2014 Selecteer \u2014</option>' +
    allLeveranciers.map(l => `<option value="${l.id}">${esc(l.name)}</option>`).join('');
  document.getElementById('nbes-wo').innerHTML = '<option value="">\u2014 Optioneel \u2014</option>' +
    allWO.slice(0,100).map(w => `<option value="${w.id}">#${w.id} ${esc((w.description||'').substring(0,30))}</option>`).join('');
  document.getElementById('nbes-datum').value  = '';
  document.getElementById('nbes-note').value   = '';
  document.getElementById('nbes-err').style.display = 'none';
  document.getElementById('nbes-btn').disabled = false;
  document.getElementById('nbes-btn').textContent = 'Bestelling aanmaken';
  document.getElementById('mo-new-bestelling').classList.remove('hidden');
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
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
      const saved = j.data || j.order || {};
      allBestellingen.unshift({
        id: saved.id || Date.now(), order_number: saved.order_number || ('#' + (saved.id || '')),
        supplier_name: lev ? lev.name : '', supplier_id: levId, status: payload.status,
        expected_delivery: payload.expected_delivery, ordered_at: new Date().toISOString().slice(0,10), ...saved,
      });
      renderBestellingen();
      window.closeModal('mo-new-bestelling');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij aanmaken');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Bestelling aanmaken';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Bestelling aanmaken';
  }
}

export function openBestelling(id) {
  const b = (allBestellingen||[]).find(x => x.id == id);
  if (!b) return;
  const statusMap = {CONCEPT:'Aangevraagd',ORDERED:'Besteld',PARTIALLY_DELIVERED:'Gedeeltelijk',DELIVERED:'Ontvangen',CANCELLED:'Geannuleerd'};
  const statusStyle = {CONCEPT:'background:#fef9e7;color:#92400e',ORDERED:'background:#ede9fe;color:#4c1d95',PARTIALLY_DELIVERED:'background:#fef3c7;color:#78350f',DELIVERED:'background:#f0fdf4;color:#14532d',CANCELLED:'background:#fef2f2;color:#991b1b'};
  const mo = document.getElementById('mo-bestelling-detail');
  document.getElementById('mbd-content').innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px">
      <div>
        <div style="font-size:17px;font-weight:800;color:#e8e0cc">Bestelling ${esc(b.order_number||'#'+b.id)}</div>
        <div style="font-size:12px;color:#777;margin-top:3px">${esc(b.supplier_name||'\u2014')}</div>
      </div>
      <span class="badge" style="${statusStyle[b.status]||'background:#f1f5f9;color:#475569'}">${statusMap[b.status]||b.status||'\u2014'}</span>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;font-size:13px">
      <div><div class="lbl">Besteldatum</div>${fmtDate(b.ordered_at||b.order_date||b.date)}</div>
      <div><div class="lbl">Verwachte levering</div>${fmtDate(b.expected_delivery)}</div>
      <div><div class="lbl">Totaal</div><strong>${fmtEur(b.total_price||b.total||b.total_amount)}</strong></div>
      <div><div class="lbl">Referentie</div>${esc(b.supplier_reference||b.reference||'\u2014')}</div>
      ${b.notes ? `<div style="grid-column:span 2"><div class="lbl">Notities</div>${esc(b.notes)}</div>` : ''}
    </div>
    <div class="lbl" style="margin-bottom:8px">Status wijzigen</div>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      ${Object.entries(statusMap).map(([code,label]) =>
        `<button class="btn-g" style="font-size:12px;padding:5px 12px;${b.status===code?'border-color:#D4AF37;color:#D4AF37':''}"
           data-action-click="updateBestStatus" data-args-click='[${b.id},"${code}",{"$this":1}]'>${label}</button>`
      ).join('')}
    </div>
    <div id="mbd-err" style="color:#ef4444;font-size:12px;margin-top:8px;display:none"></div>`;
  mo.classList.remove('hidden');
}

export async function updateBestStatus(id, newStatus, btn) {
  const errEl = document.getElementById('mbd-err');
  errEl.style.display = 'none';
  const origText = btn.textContent;
  btn.disabled = true; btn.textContent = '\u2026';
  try {
    const r = await apiFetchRaw(`${API}/orders/${id}/status`, {
      method:'PATCH', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify({ status: newStatus }),
    });
    const j = await r.json();
    if (j.success || r.ok) {
      const idx = (allBestellingen||[]).findIndex(x => x.id == id);
      if (idx >= 0) allBestellingen[idx].status = newStatus;
      renderBestellingen();
      openBestelling(id);
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = origText;
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = origText;
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   PERSONEEL
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderPersoneel() {
  const pers = DATA.personeel || [];
  document.getElementById('pers-subtitle').textContent = `${pers.length} medewerkers`;

  document.getElementById('pers-grid').innerHTML = pers.length ? pers.map((p,i) => `
    <div class="card" style="padding:16px">
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
        <div style="width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px;${avatarColor(i)}">${initials(p.name||p.first_name)}</div>
        <div><div style="font-weight:700;font-size:13px;color:#e8e0cc">${esc([p.first_name, p.name].filter(Boolean).join(' ') || p.name || '')}</div><div style="font-size:11px;color:#666">${esc(p.role||p.job_title||'Medewerker')}</div></div>
      </div>
      ${p.email ? `<div style="font-size:11px;color:#777;margin-bottom:4px">${esc(p.email)}</div>` : ''}
      ${p.phone ? `<div style="font-size:11px;color:#777;margin-bottom:4px">${esc(p.phone)}</div>` : ''}
      <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px">
        <span class="badge" style="background:#f0fdf4;color:#14532d">Actief</span>
        <button class="btn-g" style="font-size:11px;padding:4px 8px" data-action-click="openPersDetail" data-args-click='[${p.id}]'>Profiel</button>
      </div>
    </div>`).join('') : '<div style="text-align:center;color:#555;padding:40px;grid-column:span 3">Geen medewerkers gevonden</div>';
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
  document.getElementById('mo-new-medewerker').classList.remove('hidden');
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
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
      if (!DATA.personeel) DATA.personeel = [];
      DATA.personeel.push({ ...payload, ...(j.data || {}), id: j.data?.id || Date.now() });
      renderPersoneel();
      window.closeModal('mo-new-medewerker');
    } else {
      errEl.textContent = j.error?.message || j.message || 'Fout bij aanmaken';
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Medewerker aanmaken';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Medewerker aanmaken';
  }
}

export function openPersDetail(id) {
  const p = (DATA.personeel||[]).find(x => x.id == id);
  if (!p) return;
  const name = [p.first_name, p.name].filter(Boolean).join(' ') || '#' + id;
  document.getElementById('mo-wo-content').innerHTML = `
    <button data-action-click="closeModal" data-args-click='["mo-wo"]' style="position:absolute;top:14px;right:14px;background:none;border:none;color:#777;font-size:22px;cursor:pointer;line-height:1">\u2715</button>
    <div style="display:flex;align-items:center;gap:14px;margin-bottom:20px;padding-right:30px">
      <div style="width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#D4AF37,#9a6f10);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:18px;color:white">${initials(name)}</div>
      <div>
        <div style="font-size:20px;font-weight:800;color:#e8e0cc">${esc(name)}</div>
        <div style="font-size:12px;color:#777">${esc(p.role||p.job_title||'Medewerker')}</div>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px">
      <div><div class="lbl">E-mail</div><div style="font-size:13px">${esc(p.email||'\u2014')}</div></div>
      <div><div class="lbl">Telefoon</div><div style="font-size:13px">${esc(p.phone||'\u2014')}</div></div>
      <div><div class="lbl">Uurtarief</div><div style="font-size:13px;font-weight:700;color:#c18e1f">${fmtEur(p.hourly_rate||0)}/u</div></div>
      <div><div class="lbl">Status</div><div>${p.is_active !== false ? '<span class="badge" style="background:#f0fdf4;color:#14532d">Actief</span>' : '<span class="badge" style="background:#fef2f2;color:#991b1b">Inactief</span>'}</div></div>
    </div>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
    </div>`;
  document.getElementById('mo-wo').classList.remove('hidden');
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   VERVANGWAGENS
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderVervangwagens() {
  const vcs = DATA.vervangwagens || [];
  document.getElementById('vc-subtitle').textContent = `${vcs.length} vervangwagens`;

  const gridEl = document.getElementById('vc-grid');
  if (vcs.length === 0) {
    gridEl.innerHTML = '<div style="text-align:center;color:#555;padding:40px;grid-column:span 4">Geen vervangwagens gevonden</div>';
    return;
  }
  gridEl.innerHTML = vcs.map(v => {
    const avail = v.status === 'available' || v.status === 'beschikbaar' || v.is_available;
    const statusBadge = avail
      ? '<span class="badge" style="background:#f0fdf4;color:#14532d">Beschikbaar</span>'
      : v.status === 'onderhoud'
        ? '<span class="badge" style="background:#fef2f2;color:#991b1b">Onderhoud</span>'
        : '<span class="badge" style="background:#fef3c7;color:#92400e">In gebruik</span>';
    return `<div class="card" style="padding:14px">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px">
        <div style="font-weight:700;font-size:14px;color:#e8e0cc">${esc(v.make||'')} ${esc(v.model||v.name||'')}</div>
        ${statusBadge}
      </div>
      ${v.license_plate ? plateHTML(v.license_plate) : ''}
      ${v.mileage ? `<div style="font-size:11px;color:#777;margin-top:8px">${parseInt(v.mileage).toLocaleString()} km</div>` : ''}
      <div style="margin-top:10px;display:flex;gap:6px">
        <button class="btn-p" style="font-size:11px;padding:4px 10px" data-action-click="openNewReservering" data-args-click='[${v.id}]'>Reserveer</button>
        <button class="btn-g" style="font-size:11px;padding:4px 8px" data-action-click="toggleVCStatus" data-args-click='[${v.id},{"$event":1}]'>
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
      method:'PUT', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify({ status: newStatus }),
    });
    const j = await r.json();
    if (j.success || r.ok) {
      vc.status = newStatus; vc.is_available = !isAvail;
      renderVervangwagens();
    } else {
      alert(apiErrorMessage(j, 'Fout bij statuswissel'));
      if (btn) { btn.disabled = false; btn.textContent = isAvail ? '\u2192 In gebruik' : '\u2192 Beschikbaar'; }
    }
  } catch(e) {
    alert('Verbindingsfout: ' + e.message);
    if (btn) { btn.disabled = false; btn.textContent = isAvail ? '\u2192 In gebruik' : '\u2192 Beschikbaar'; }
  }
}

export function openNewReservering(vehicleId) {
  const sel = document.getElementById('nrv-vehicle');
  sel.innerHTML = '<option value="">\u2014 Selecteer voertuig \u2014</option>';
  (DATA.vervangwagens || []).filter(v => v.status === 'beschikbaar').forEach(v => {
    const opt = document.createElement('option');
    opt.value = v.id;
    opt.textContent = `${v.make||''} ${v.model||''} \u2014 ${v.license_plate||''}`.trim();
    sel.appendChild(opt);
  });
  if (vehicleId) sel.value = vehicleId;
  document.getElementById('nrv-start').value    = new Date().toISOString().split('T')[0];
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
      method:'PUT', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success || r.ok) {
      const v = (DATA.vervangwagens || []).find(x => x.id == vehicleId);
      if (v) Object.assign(v, payload);
      renderVervangwagens();
      window.closeModal('mo-new-reservering');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij registreren');
      errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Uitleen registreren';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Uitleen registreren';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   CONTRACTEN
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderContracten() {
  const cons = DATA.contracten || [];
  document.getElementById('con-subtitle').textContent = `${cons.length} contracten`;

  document.getElementById('con-tbody').innerHTML = cons.length ? cons.map(c => {
    const active = ['active','actief'].includes((c.status||'').toLowerCase()) || c.is_active == 1;
    return `<tr>
      <td style="font-weight:700;color:#c18e1f">${esc(c.contract_number||c.id)}</td>
      <td style="font-weight:500">${esc(c.customer_name||c.customer_id||'\u2014')}</td>
      <td style="font-size:12px">${esc(((c.type||c.contract_type||'\u2014')+'').replace(/^./, ch => ch.toUpperCase()))}</td>
      <td style="font-size:12px;text-transform:capitalize">${esc(c.frequency||'\u2014')}</td>
      <td style="font-size:12px;color:#777">${fmtDate(c.start_date)}</td>
      <td style="font-size:12px">${fmtDate(c.end_date)}</td>
      <td style="font-weight:600">${fmtEur(c.amount||c.annual_value||c.yearly_value||c.value)}</td>
      <td>${active ? '<span class="badge" style="background:#f0fdf4;color:#14532d">Actief</span>' : '<span class="badge" style="background:#fef2f2;color:#991b1b">Vervallen</span>'}</td>
    </tr>`;
  }).join('') : '<tr><td colspan="8" style="text-align:center;color:#555;padding:20px">Geen contracten</td></tr>';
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
  document.getElementById('ncon-start').value = new Date().toISOString().split('T')[0];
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
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success || r.ok) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Contract aanmaken';
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   VLOOTBEHEER
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderFleet() {
  const fleet = DATA.fleet || [];
  document.getElementById('fleet-subtitle').textContent = `${fleet.length} vlootvoertuigen`;

  document.getElementById('fleet-tbody').innerHTML = fleet.length ? fleet.map(f => `
    <tr>
      <td>${plateHTML(f.license_plate)}</td>
      <td style="font-weight:500">${esc(f.make||'')} ${esc(f.model||'')} ${f.year?esc(String(f.year)):''}</td>
      <td>${esc(f.customer_name||f.fleet_name||'\u2014')}</td>
      <td style="font-size:12px;color:#9a9a9a">${f.mileage ? parseInt(f.mileage).toLocaleString()+' km' : '\u2014'}</td>
      <td style="font-size:12px;font-weight:600">${fmtEur((parseFloat(f.monthly_fuel||0)+parseFloat(f.monthly_maintenance||0)+parseFloat(f.monthly_insurance||0)+parseFloat(f.monthly_depreciation||0)).toFixed(2))}</td>
      <td><span class="badge" style="${f.status==='onderhoud' ? 'background:#fef2f2;color:#991b1b' : f.status==='inactief' ? 'background:#f1f5f9;color:#475569' : 'background:#f0fdf4;color:#14532d'}">${esc(((f.status||'actief')+'').replace(/^./, ch => ch.toUpperCase()))}</span></td>
    </tr>`).join('') : '<tr><td colspan="6" style="text-align:center;color:#555;padding:20px">Geen vlootvoertuigen</td></tr>';
}

export function openNewVlootvoertuig() {
  ['nvl-kenteken','nvl-merk','nvl-model','nvl-jaar','nvl-klant','nvl-km'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  const errEl = document.getElementById('nvl-err'); if (errEl) errEl.style.display = 'none';
  const btn = document.getElementById('nvl-btn'); if (btn) { btn.disabled = false; btn.textContent = 'Toevoegen'; }
  document.getElementById('mo-new-vlootvoertuig').classList.remove('hidden');
}

export async function saveNewVlootvoertuig() {
  const errEl = document.getElementById('nvl-err');
  const btn   = document.getElementById('nvl-btn');
  if (errEl) errEl.style.display = 'none';
  const plate = document.getElementById('nvl-kenteken').value.trim().toUpperCase();
  const yearRaw    = document.getElementById('nvl-jaar').value;
  const mileageRaw = document.getElementById('nvl-km').value;
  if (!plate) { if (errEl) { errEl.textContent = 'Kenteken is verplicht'; errEl.style.display = 'block'; } return; }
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
    mileage:    parseInt(document.getElementById('nvl-km').value)||undefined,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);
  if (btn) { btn.disabled = true; btn.textContent = 'Toevoegen\u2026'; }
  try {
    const r = await apiFetchRaw(`${API}/fleet`, {
      method:'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
      if (!DATA.fleet) DATA.fleet = [];
      DATA.fleet.push(j.data || { ...payload, id: Date.now() });
      renderFleet();
      window.closeModal('mo-new-vlootvoertuig');
    } else {
      if (errEl) { errEl.textContent = j.error?.message || j.message || 'Fout'; errEl.style.display = 'block'; }
      if (btn) { btn.disabled = false; btn.textContent = 'Toevoegen'; }
    }
  } catch(e) {
    if (errEl) { errEl.textContent = 'Verbindingsfout: ' + e.message; errEl.style.display = 'block'; }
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
  if (sub) sub.textContent = `${spots.length} plaatsen \u00b7 ${vrij} vrij \u00b7 ${bezet} bezet`;
  if (!grid) return;
  if (spots.length === 0) {
    grid.innerHTML = '<div style="color:#555;padding:20px;grid-column:span 4;text-align:center">Geen Car Hotel plaatsen gevonden</div>';
    return;
  }
  grid.innerHTML = spots.map(s => {
    const isVrij = s.status === 'vrij';
    const borderColor = isVrij ? '#16a34a' : '#f59e0b';
    const badgeBg = isVrij ? '#dcfce7' : '#fef3c7';
    const badgeFg = isVrij ? '#14532d' : '#92400e';
    const typeIcon = s.type === 'binnen' ? '\ud83c\udfe0' : '\ud83c\udf27\ufe0f';
    return `<div class="card" style="padding:14px;border-top:3px solid ${borderColor}">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px">
        <div style="font-weight:800;font-size:16px;color:#e8e0cc">${typeIcon} ${esc(s.number)}</div>
        <span class="badge" style="background:${badgeBg};color:${badgeFg}">${isVrij ? 'Vrij' : 'Bezet'}</span>
      </div>
      <div style="font-size:11px;color:#777;margin-bottom:4px">${esc(s.type==='binnen'?'Binnenopslag':'Buitenopslag')}</div>
      ${s.customer_name ? `<div style="font-weight:600;font-size:13px;color:#e8e0cc;margin-bottom:2px">${esc(s.customer_name)}</div>` : ''}
      ${s.vehicle_info ? `<div style="font-size:12px;color:#9a9a9a">${esc(s.vehicle_info)}</div>` : ''}
      ${s.occupied_since ? `<div style="font-size:10px;color:#555;margin-top:4px">Ingenomen: ${fmtDate(s.occupied_since)}</div>` : ''}
      <div style="margin-top:8px;display:flex;justify-content:space-between;align-items:center">
        <span style="font-size:12px;font-weight:600;color:#c18e1f">${fmtEur(s.price)}/seizoen</span>
        <button class="btn-g" style="font-size:11px;padding:3px 8px" data-action-click="openCarHotelSpot" data-args-click='[${s.id},${isVrij?1:0}]'>${isVrij ? 'Innemen' : 'Detail'}</button>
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
  document.getElementById('nch-datum').value  = new Date().toISOString().slice(0,10);
  document.getElementById('nch-err').style.display = 'none';
  document.getElementById('nch-btn').disabled = false;
  document.getElementById('nch-btn').textContent = 'Inname registreren';
  document.getElementById('mo-new-carhotel').classList.remove('hidden');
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
      method: _editCarHotelId ? 'PUT' : 'POST', headers:{'Authorization':`Bearer ${token}`,'Content-Type':'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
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
    errEl.textContent = 'Verbindingsfout: ' + e.message;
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
      <button data-action-click="closeModal" data-args-click='["mo-wo"]' style="position:absolute;top:14px;right:14px;background:none;border:none;color:#777;font-size:22px;cursor:pointer;line-height:1">\u2715</button>
      <div style="font-size:20px;font-weight:800;color:#e8e0cc;margin-bottom:16px;padding-right:30px">
        \ud83c\udd7f\ufe0f Plaats ${esc(s.number||'\u2014')}
        <span class="badge" style="background:#fef3c7;color:#92400e;font-size:13px;margin-left:8px">Bezet</span>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px">
        <div><div class="lbl">Type</div><div>${esc(s.type==='binnen'?'Binnenopslag':'Buitenopslag')}</div></div>
        <div><div class="lbl">Prijs</div><div style="font-weight:700;color:#c18e1f">${fmtEur(s.price)}/seizoen</div></div>
        <div><div class="lbl">Klant</div><div style="font-weight:600">${esc(s.customer_name||'\u2014')}</div></div>
        <div><div class="lbl">Voertuig</div><div>${esc(s.vehicle_info||'\u2014')}</div></div>
        <div><div class="lbl">Ingenomen sinds</div><div>${fmtDate(s.occupied_since)}</div></div>
        <div><div class="lbl">Verwacht vrij</div><div>${fmtDate(s.expected_out||s.expected_until)}</div></div>
      </div>
      ${s.notes ? `<div class="card" style="padding:10px;font-size:12px;color:#aaa;margin-bottom:14px">${esc(s.notes)}</div>` : ''}
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn-g" data-action-click="closeModal" data-args-click='["mo-wo"]'>Sluiten</button>
      </div>`;
    moEl.classList.remove('hidden');
  }
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   GARAGEREGISTER
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function renderGarageregister() {
  const gr = DATA.garageregister || [];
  document.getElementById('gr-subtitle').textContent = `Officieel register \u2014 ${gr.length} items`;

  document.getElementById('gr-tbody').innerHTML = gr.length ? gr.slice(0,50).map(g => {
    const isOut = g.date_out || g.departure_date || g.returned_at || g.checkout_date;
    return `<tr>
      <td style="font-size:12px;color:#777">${fmtDate(g.date_in||g.entry_date||g.received_at||g.checkin_date||g.created_at)}</td>
      <td>${plateHTML(g.license_plate)}</td>
      <td style="font-weight:500">${esc(g.chassis_number||g.customer_name||'\u2014')}</td>
      <td style="font-size:12px">${esc(g.description||g.reason||g.workorder_number||'\u2014')}</td>
      <td style="font-size:12px">${esc(g.invoice_number||'\u2014')}</td>
      <td style="font-size:12px">${fmtDate(g.date_out||g.expected_completion||g.expected_ready)}</td>
      <td><span class="badge" style="${isOut ? 'background:#f0fdf4;color:#14532d' : 'background:#fef3c7;color:#92400e'}">${isOut ? 'Afgeleverd \u2705' : 'Aanwezig'}</span></td>
    </tr>`;
  }).join('') : '<tr><td colspan="7" style="text-align:center;color:#555;padding:20px">Geen garageregister items</td></tr>';
}

/* ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
   STATISTIEKEN
   ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ */
export function updateStats() {
  document.getElementById('stat-wo').textContent       = allWO.length;
  document.getElementById('stat-klanten').textContent   = allKlanten.length;
  document.getElementById('stat-fact').textContent      = allFacturen.length;
  document.getElementById('stat-lev').textContent       = allLeveranciers.length;
}


export function exportRegisterCSV() {
  const gr = DATA.garageregister || [];
  const rows = [['Datum', 'Kenteken', 'Chassis', 'Code', 'Factuur', 'Omschrijving']];
  gr.forEach(g => rows.push([g.date_in || g.created_at || '', g.license_plate || '', g.chassis_number || '', g.code ?? '', g.invoice_number || '', (g.description || '').replace(/;/g, ',')]));
  const csv = rows.map(r => r.join(';')).join('\n');
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
  a.download = 'garageregister.csv';
  a.click();
  URL.revokeObjectURL(a.href);
}

export function nieuweOntvangst() {
  ['ngr-kenteken','ngr-chassis','ngr-desc'].forEach(id => { document.getElementById(id).value = ''; });
  document.getElementById('ngr-err').style.display = 'none';
  window.openModal('mo-new-register');
}

export async function saveOntvangst() {
  const plate = document.getElementById('ngr-kenteken').value.trim().toUpperCase();
  const chassis = document.getElementById('ngr-chassis').value.trim().toUpperCase();
  const desc = document.getElementById('ngr-desc').value.trim();
  const errEl = document.getElementById('ngr-err');
  if (!plate || !chassis) { errEl.textContent = 'Kenteken en chassisnummer zijn verplicht.'; errEl.style.display = 'block'; return; }
  try {
    const r = await apiFetchRaw(`${API}/garage-register`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
      body: JSON.stringify({ license_plate: plate, chassis_number: chassis, description: desc, date_in: new Date().toISOString().slice(0, 10), code: 1 }),
    });
    const j = await r.json();
    if (!j.success) throw new Error(j.error?.message || 'Aanmaken mislukt');
    if (!DATA.garageregister) DATA.garageregister = [];
    DATA.garageregister.unshift(j.data || { license_plate: plate, chassis_number: chassis, description: desc, date_in: new Date().toISOString().slice(0, 10) });
    renderGarageregister();
    window.closeModal('mo-new-register');
  } catch (e) { errEl.textContent = 'Fout: ' + e.message; errEl.style.display = 'block'; }
}

/* ──── Register all on window ──── */
window.renderKasboek        = renderKasboek;
window.saveKasboekEntry     = saveKasboekEntry;
window.exportKasboekCODA    = exportKasboekCODA;
window.renderVoorraad       = renderVoorraad;
window.filterVoorraad       = filterVoorraad;
window.openNewArtikel       = openNewArtikel;
window.saveNewArtikel       = saveNewArtikel;
window.renderLeveranciers   = renderLeveranciers;
window.showLeverancier      = showLeverancier;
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
window.updateStats          = updateStats;

window.exportRegisterCSV = exportRegisterCSV;
window.nieuweOntvangst = nieuweOntvangst;
window.saveOntvangst = saveOntvangst;
