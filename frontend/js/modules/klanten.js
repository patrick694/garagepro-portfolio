/**
 * GaragePro — Klanten Module
 * Customer list, detail view with tabs, filter, create/edit.
 *
 * @module modules/klanten
 */

import { API, token, allWO, allKlanten, allFacturen, DATA } from '../state.js';
import { apiFetch, apiErrorMessage, apiFetchRaw } from '../api.js';
import { esc, fmtDate, fmtEur, plateHTML, initials, woStatusBadge, invStatusBadge, isValidEmailAddress } from '../utils.js';

export function renderKlanten(list) {
  const klanten = list || allKlanten;
  document.getElementById('klanten-subtitle').textContent = `${klanten.length} ${klanten.length === 1 ? 'klant' : 'klanten'}`;
  document.getElementById('klanten-list-header').textContent = `Klanten (${klanten.length})`;

  document.getElementById('klanten-list').innerHTML = klanten.slice(0,100).map((k,i) => `
    <div class="kl-item ${i===0 && !list ? 'active' : ''}" data-action-click="showKlant" data-args-click='[${k.id}]'>
      <div style="font-weight:600;font-size:13px;color:#e8e0cc">${esc(k.name)}</div>
      ${k.email ? `<div style="font-size:11px;color:#666">${esc(k.email)}</div>` : ''}
      ${k.phone ? `<div style="font-size:11px;color:#555">${esc(k.phone)}</div>` : ''}
    </div>`).join('');

  if (klanten.length > 0 && !list) showKlant(klanten[0].id);
}

export function showKlant(id) {
  const k = allKlanten.find(x => x.id == id);
  if (!k) return;
  document.querySelectorAll('.kl-item').forEach(el => el.classList.remove('active'));
  document.querySelectorAll('.kl-item').forEach(el => {
    if (el.onclick && el.onclick.toString().includes(String(id))) el.classList.add('active');
  });

  const ini = initials(k.name);
  const klantVtg   = (DATA.voertuigen||[]).filter(v => v.customer_id == id);
  const klantWO    = allWO.filter(w => w.customer_id == id);
  const klantFact  = allFacturen.filter(f => f.customer_id == id);
  const openAmt    = klantFact.filter(f => ['concept','open','verstuurd','deels_betaald','vervallen'].includes(f.payment_status)).reduce((s,f)=>s+parseFloat(f.total_amount||f.total||0),0);

  const tabStyle = (t, active) => `style="padding:7px 14px;font-size:12px;font-weight:${active?700:400};border:none;background:${active?'#D4AF37':'transparent'};color:${active?'#1a1a1a':'#aaa'};border-radius:6px;cursor:pointer"`;

  document.getElementById('klant-detail').innerHTML = `
    <div style="padding:14px 18px;border-bottom:1px solid #2e2e2e">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px">
        <div style="display:flex;gap:12px;align-items:center">
          <div style="width:44px;height:44px;border-radius:50%;background:linear-gradient(135deg,#D4AF37,#9a6f10);display:flex;align-items:center;justify-content:center;font-weight:800;color:white;font-size:15px">${ini}</div>
          <div>
            <div style="font-size:17px;font-weight:800;color:#e8e0cc">${esc(k.name)}</div>
            <div style="font-size:12px;color:#777">Klant #${k.id}${k.customer_number ? ' \xb7 '+esc(k.customer_number) : ''}</div>
          </div>
        </div>
        <div style="display:flex;gap:8px"><button class="btn-g" data-action-click="openEditKlant" data-args-click='[${k.id}]'>Bewerken</button><button class="btn-g" data-action-click="openNewVoertuig" data-args-click='[${k.id}]'>+ Voertuig</button><button class="btn-p" data-action-click="__seq" data-args-click='[[["openNewWO"],["__setValue","nwo-klant",${k.id}],["nwoLoadVoertuigen"]]]'>+ Werkorder</button></div>
      </div>
      <div style="display:flex;gap:4px">
        <button data-action-click="showKlantTab" data-args-click='["info"]'        id="ktab-info"        ${tabStyle('info', true)}>Info</button>
        <button data-action-click="showKlantTab" data-args-click='["voertuigen"]'  id="ktab-voertuigen"  ${tabStyle('voertuigen', false)}>Voertuigen (${klantVtg.length})</button>
        <button data-action-click="showKlantTab" data-args-click='["werkorders"]'  id="ktab-werkorders"  ${tabStyle('werkorders', false)}>Werkorders (${klantWO.length})</button>
        <button data-action-click="showKlantTab" data-args-click='["facturen"]'    id="ktab-facturen"    ${tabStyle('facturen', false)}>Facturen (${klantFact.length})</button>
      </div>
    </div>
    <div id="klant-tab-content">
      <div style="padding:16px 18px;display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <div><div class="lbl">Email</div><div style="font-size:13px">${esc(k.email||'\u2014')}</div></div>
        <div><div class="lbl">Telefoon</div><div style="font-size:13px">${esc(k.phone||'\u2014')}</div></div>
        <div><div class="lbl">Adres</div><div style="font-size:13px">${esc([k.address,k.postal_code,k.city].filter(Boolean).join(', ')||'\u2014')}</div></div>
        <div><div class="lbl">BTW-nummer</div><div style="font-size:13px">${esc(k.vat_number||'\u2014')}</div></div>
        <div><div class="lbl">Land</div><div style="font-size:13px">${esc(k.country||'Belgi\xeb')}</div></div>
        <div><div class="lbl">Status</div><div style="font-size:13px">${k.is_active ? '<span class="badge" style="background:#f0fdf4;color:#14532d">Actief</span>' : '<span class="badge" style="background:#fef2f2;color:#991b1b">Inactief</span>'}</div></div>
        ${openAmt > 0 ? `<div style="grid-column:span 2"><div class="lbl">Openstaand saldo</div><div style="font-size:16px;font-weight:800;color:#f87171">${fmtEur(openAmt)}</div></div>` : ''}
        ${k.notes ? `<div style="grid-column:span 2"><div class="lbl">Notities</div><div style="font-size:12px;color:#aaa;line-height:1.5">${esc(k.notes)}</div></div>` : ''}
      </div>
    </div>`;

  document.getElementById('klant-detail')._klantData = {k, klantVtg, klantWO, klantFact};
}

export function showKlantTab(tab) {
  const el = document.getElementById('klant-detail');
  const data = el._klantData;
  if (!data) return;
  const {k, klantVtg, klantWO, klantFact} = data;

  ['info','voertuigen','werkorders','facturen'].forEach(t => {
    const btn = document.getElementById(`ktab-${t}`);
    if (!btn) return;
    const active = t === tab;
    btn.style.fontWeight  = active ? 700 : 400;
    btn.style.background  = active ? '#D4AF37' : 'transparent';
    btn.style.color       = active ? '#1a1a1a' : '#aaa';
  });

  const tc = document.getElementById('klant-tab-content');
  if (tab === 'info') {
    const openAmt = klantFact.filter(f => ['concept','open','verstuurd','deels_betaald','vervallen'].includes(f.payment_status)).reduce((s,f)=>s+parseFloat(f.total_amount||f.total||0),0);
    tc.innerHTML = `<div style="padding:16px 18px;display:grid;grid-template-columns:1fr 1fr;gap:12px">
      <div><div class="lbl">Email</div><div style="font-size:13px">${esc(k.email||'\u2014')}</div></div>
      <div><div class="lbl">Telefoon</div><div style="font-size:13px">${esc(k.phone||'\u2014')}</div></div>
      <div><div class="lbl">Adres</div><div style="font-size:13px">${esc([k.address,k.postal_code,k.city].filter(Boolean).join(', ')||'\u2014')}</div></div>
      <div><div class="lbl">BTW-nummer</div><div style="font-size:13px">${esc(k.vat_number||'\u2014')}</div></div>
      ${openAmt > 0 ? `<div style="grid-column:span 2"><div class="lbl">Openstaand saldo</div><div style="font-size:16px;font-weight:800;color:#f87171">${fmtEur(openAmt)}</div></div>` : ''}
      ${k.notes ? `<div style="grid-column:span 2"><div class="lbl">Notities</div><div style="font-size:12px;color:#aaa;line-height:1.5">${esc(k.notes)}</div></div>` : ''}
    </div>`;
  } else if (tab === 'voertuigen') {
    tc.innerHTML = `<div style="padding:14px 18px">` + (klantVtg.length
      ? klantVtg.map(v => `<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid #2e2e2e;cursor:pointer" data-action-click="vtOpenDetail" data-args-click='[${v.id}]'>
          <div>
            <div style="font-weight:700;color:#c18e1f">${esc(v.license_plate||'\u2014')}</div>
            <div style="font-size:12px;color:#aaa">${esc(v.make||'')} ${esc(v.model||'')}${v.year?' ('+v.year+')':''}</div>
          </div>
          <div style="text-align:right;font-size:12px;color:#777">
            ${v.fuel_type ? `<div style="text-transform:capitalize">${esc(v.fuel_type)}</div>` : ''}
            ${v.mileage   ? `<div>${parseInt(v.mileage).toLocaleString()} km</div>` : ''}
          </div>
        </div>`).join('')
      : '<div style="color:#555;padding:20px;text-align:center">Geen voertuigen geregistreerd</div>') + `</div>`;
  } else if (tab === 'werkorders') {
    tc.innerHTML = klantWO.length
      ? `<table class="tbl"><thead><tr><th>WO#</th><th>Status</th><th>Omschrijving</th><th>Datum</th><th>Kostprijs</th></tr></thead><tbody>
          ${klantWO.map(w => `<tr style="cursor:pointer" data-action-click="openWO" data-args-click='[${w.id}]'>
            <td style="font-weight:700;color:#c18e1f">${esc(w.workorder_number||'#'+w.id)}</td>
            <td>${woStatusBadge(w.status)}</td>
            <td style="font-size:12px">${esc((w.description||'\u2014').substring(0,40))}</td>
            <td style="font-size:12px;color:#777">${fmtDate(w.created_at)}</td>
            <td style="font-weight:600">${fmtEur(w.total_cost||w.actual_cost)}</td>
          </tr>`).join('')}
        </tbody></table>`
      : '<div style="color:#555;padding:20px;text-align:center">Geen werkorders gevonden</div>';
  } else if (tab === 'facturen') {
    tc.innerHTML = klantFact.length
      ? `<table class="tbl"><thead><tr><th>Factuur#</th><th>Datum</th><th>Totaal</th><th>Status</th></tr></thead><tbody>
          ${klantFact.map(f => `<tr style="cursor:pointer" data-action-click="openFactuurDetail" data-args-click='[${f.id}]'>
            <td style="font-weight:700;color:#c18e1f">${esc(f.invoice_number||'#'+f.id)}</td>
            <td style="font-size:12px;color:#777">${fmtDate(f.issue_date)}</td>
            <td style="font-weight:600">${fmtEur(f.total_amount||f.total)}</td>
            <td>${invStatusBadge(f.payment_status)}</td>
          </tr>`).join('')}
        </tbody></table>`
      : '<div style="color:#555;padding:20px;text-align:center">Geen facturen gevonden</div>';
  }
}

export function filterKlanten(q) {
  if (!q) { renderKlanten(); return; }
  const filtered = allKlanten.filter(k => JSON.stringify(k).toLowerCase().includes(q.toLowerCase()));
  renderKlanten(filtered);
}

export function openNewKlant() {
  document.getElementById('nkl-id').value = '';
  document.getElementById('nkl-title').textContent = 'Nieuwe Klant';
  document.getElementById('nkl-save-btn').textContent = 'Klant aanmaken';
  document.getElementById('nkl-type').value = 'particulier';
  ['nkl-naam','nkl-voornaam','nkl-bedrijf','nkl-email','nkl-phone','nkl-adres','nkl-postcode','nkl-gemeente','nkl-vat','nkl-note'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('nkl-land').value = 'Belgi\xeb';
  document.getElementById('nkl-gdpr').checked = false;
  document.getElementById('nkl-err').style.display = 'none';
  nklToggleType();
  document.getElementById('mo-new-klant').classList.remove('hidden');
}

export function openEditKlant(id) {
  const k = allKlanten.find(x => x.id == id);
  if (!k) return;
  document.getElementById('nkl-id').value = k.id;
  document.getElementById('nkl-title').textContent = 'Klant bewerken';
  document.getElementById('nkl-save-btn').textContent = 'Wijzigingen opslaan';
  document.getElementById('nkl-type').value = k.type || 'particulier';
  document.getElementById('nkl-naam').value = k.name || '';
  document.getElementById('nkl-voornaam').value = k.first_name || '';
  document.getElementById('nkl-bedrijf').value = k.company_name || '';
  document.getElementById('nkl-email').value = k.email || '';
  document.getElementById('nkl-phone').value = k.phone || '';
  document.getElementById('nkl-adres').value = k.address || '';
  document.getElementById('nkl-postcode').value = k.postal_code || '';
  document.getElementById('nkl-gemeente').value = k.city || '';
  document.getElementById('nkl-land').value = k.country || 'Belgi\xeb';
  document.getElementById('nkl-vat').value = k.vat_number || '';
  document.getElementById('nkl-note').value = k.notes || '';
  document.getElementById('nkl-gdpr').checked = !!k.gdpr_consent;
  document.getElementById('nkl-err').style.display = 'none';
  nklToggleType();
  document.getElementById('mo-new-klant').classList.remove('hidden');
}

export function nklToggleType() {
  const isBedrijf = document.getElementById('nkl-type').value === 'zakelijk';
  document.getElementById('nkl-row-vat').style.display = isBedrijf ? '' : 'none';
}

export async function saveKlant() {
  const id = document.getElementById('nkl-id').value;
  const naam = document.getElementById('nkl-naam').value.trim();
  const email = document.getElementById('nkl-email').value.trim();
  const errEl = document.getElementById('nkl-err');
  const btn = document.getElementById('nkl-save-btn');
  errEl.style.display = 'none';
  if (!naam) { errEl.textContent = 'Naam is verplicht'; errEl.style.display = 'block'; return; }
  if (email && !isValidEmailAddress(email)) { errEl.textContent = 'Geef een geldig e-mailadres in'; errEl.style.display = 'block'; return; }

  const payload = {
    name: naam,
    type: document.getElementById('nkl-type').value,
    first_name: document.getElementById('nkl-voornaam').value.trim() || undefined,
    company_name: document.getElementById('nkl-bedrijf').value.trim() || undefined,
    email: document.getElementById('nkl-email').value.trim() || undefined,
    phone: document.getElementById('nkl-phone').value.trim() || undefined,
    address: document.getElementById('nkl-adres').value.trim() || undefined,
    postal_code: document.getElementById('nkl-postcode').value.trim() || undefined,
    city: document.getElementById('nkl-gemeente').value.trim() || undefined,
    country: document.getElementById('nkl-land').value.trim() || 'Belgi\xeb',
    vat_number: document.getElementById('nkl-vat').value.trim() || undefined,
    notes: document.getElementById('nkl-note').value.trim() || undefined,
    gdpr_consent: document.getElementById('nkl-gdpr').checked ? 1 : 0,
  };
  Object.keys(payload).forEach(k => payload[k] === undefined && delete payload[k]);

  btn.disabled = true;
  btn.textContent = 'Opslaan\u2026';
  try {
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${API}/customers/${id}` : `${API}/customers`;
    const r = await apiFetchRaw(url, {
      method,
      headers: {'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json'},
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (j.success) {
      const saved = j.data || j.customer || j;
      if (id) {
        const idx = allKlanten.findIndex(x => x.id == id);
        if (idx >= 0) allKlanten[idx] = { ...allKlanten[idx], ...saved, ...payload };
      } else {
        const newKl = { id: saved.id || saved.customer_id || Date.now(), is_active: 1, ...payload, ...saved };
        allKlanten.unshift(newKl);
      }
      renderKlanten();
      window.closeModal('mo-new-klant');
    } else {
      errEl.textContent = apiErrorMessage(j, 'Fout bij opslaan');
      errEl.style.display = 'block';
      btn.disabled = false; btn.textContent = id ? 'Wijzigingen opslaan' : 'Klant aanmaken';
    }
  } catch(e) {
    errEl.textContent = 'Verbindingsfout: ' + e.message;
    errEl.style.display = 'block';
    btn.disabled = false; btn.textContent = id ? 'Wijzigingen opslaan' : 'Klant aanmaken';
  }
}

// Register globals
window.renderKlanten = renderKlanten;
window.showKlant = showKlant;
window.showKlantTab = showKlantTab;
window.filterKlanten = filterKlanten;
window.openNewKlant = openNewKlant;
window.openEditKlant = openEditKlant;
window.nklToggleType = nklToggleType;
window.saveKlant = saveKlant;
