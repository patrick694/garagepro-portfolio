/**
 * GaragePro — Tweestapsverificatie (2FA/TOTP) instellingen
 *
 * Backend-contract:
 *   GET  auth/2fa/status  -> {enabled, recovery_codes_remaining}
 *   POST auth/2fa/setup   -> {secret, otpauth_url}
 *   POST auth/2fa/enable  {code} -> {enabled:true, recovery_codes:[...]}
 *   POST auth/2fa/disable {password, code}
 * Antwoorden mogen in {success,data:{...}} verpakt zitten of kaal zijn.
 * Defensief: endpoint nog niet live (404) of fout -> nette NL-melding,
 * nooit een vals "ingeschakeld".
 *
 * Secret en herstelcodes leven alleen in het geheugen van deze pagina:
 * niet in localStorage, niet in de DOM nadat de stap klaar is.
 *
 * @module modules/twofactor
 */

import { API, token } from '../state.js';
import { apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc } from '../utils.js';
import { renderQr } from '../qr.js';
import { beErrorMessage, guardStart, guardEnd } from './wetgeving.js';

let _setupSecret = null;      // alleen tijdens de setup-stap
let _recoveryCodes = null;    // alleen tot de gebruiker bevestigt

function unwrap(j) { return j?.data ?? j ?? {}; }

async function twoFactorCall(path, method = 'GET', body = null) {
  const r = await apiFetchRaw(`${API}/${path}`, {
    method,
    headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
    ...(body !== null ? { body: JSON.stringify(body) } : {}),
  });
  const j = await readJson(r);
  return { r, j, data: unwrap(j), ok: isApiSuccess(r, j) };
}

function msg(html, cls = 'gp-err') {
  const el = document.getElementById('tfa-msg');
  if (el) el.innerHTML = html ? `<div class="${cls}" role="status">${esc(html)}</div>` : '';
}

function shell(inner) {
  return `
    <div class="sec u48">Beveiliging — tweestapsverificatie (2FA)</div>
    <div class="gp-plate-hint">Met 2FA heb je naast je wachtwoord een code uit een
      authenticator-app (bv. Google Authenticator, Aegis of 1Password) nodig om in te loggen.</div>
    <div id="tfa-msg" aria-live="polite"></div>
    <div id="tfa-body">${inner}</div>`;
}

export async function renderInstBeveiliging() {
  const el = document.getElementById('inst-content');
  if (!el) return;
  _setupSecret = null;
  _recoveryCodes = null;
  el.innerHTML = shell('<div class="u42"><div class="spin u30"></div>Status laden…</div>');
  try {
    const { r, j, data, ok } = await twoFactorCall('auth/2fa/status');
    if (!ok) {
      el.innerHTML = shell('');
      msg(beErrorMessage(r.status, j, 'De 2FA-status kon niet geladen worden.'));
      return;
    }
    if (data.enabled) renderEnabled(data);
    else renderDisabled();
  } catch (e) {
    el.innerHTML = shell('');
    msg(networkErrorMessage(e));
  }
}

function renderDisabled() {
  const body = document.getElementById('tfa-body');
  if (!body) return;
  body.innerHTML = `
    <div class="gp-section">
      <div class="gp-section-title">Status: <span class="badge u34">2FA staat uit</span></div>
      <div class="gp-plate-hint">Je account is alleen met een wachtwoord beveiligd.
        Schakel 2FA in voor een extra beveiligingslaag.</div>
      <div class="gp-actions">
        <button class="btn-p gp-touch" id="tfa-setup-btn" data-action-click="twoFactorSetup" data-args-click='[{"$this":1}]'>2FA inschakelen</button>
      </div>
    </div>`;
}

function renderEnabled(data) {
  const body = document.getElementById('tfa-body');
  if (!body) return;
  const remaining = data.recovery_codes_remaining;
  body.innerHTML = `
    <div class="gp-section">
      <div class="gp-section-title">Status: <span class="badge u32">2FA staat aan</span></div>
      ${remaining !== undefined && remaining !== null
        ? `<div class="gp-plate-hint">Herstelcodes over: <strong>${esc(remaining)}</strong>.
             ${Number(remaining) <= 2 ? 'Dat is weinig — schakel 2FA opnieuw in om nieuwe codes te krijgen als je er bijna doorheen bent.' : ''}</div>`
        : ''}
    </div>
    <div class="gp-section">
      <div class="gp-section-title">2FA uitschakelen</div>
      <div class="gp-plate-hint">Bevestig met je wachtwoord én een code uit je authenticator-app
        (of een herstelcode).</div>
      <div class="gp-form-grid">
        <div>
          <label class="lbl" for="tfa-disable-pass">Wachtwoord</label>
          <input class="inp" id="tfa-disable-pass" type="password" autocomplete="current-password">
        </div>
        <div>
          <label class="lbl" for="tfa-disable-code">Code</label>
          <input class="inp gp-code-input" id="tfa-disable-code" type="text"
            autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="32">
        </div>
      </div>
      <div class="gp-actions">
        <button class="btn-g gp-touch" id="tfa-disable-btn" data-action-click="twoFactorDisable" data-args-click='[{"$this":1}]'>2FA uitschakelen</button>
      </div>
    </div>`;
}

export async function twoFactorSetup(btn) {
  if (!guardStart('tfa-setup')) return;
  msg('');
  if (btn) { btn.disabled = true; btn.textContent = 'Voorbereiden…'; }
  try {
    const { r, j, data, ok } = await twoFactorCall('auth/2fa/setup', 'POST', {});
    if (!ok || !data.secret) {
      msg(beErrorMessage(r.status, j, '2FA-setup starten mislukt.'));
      if (btn) { btn.disabled = false; btn.textContent = '2FA inschakelen'; }
      return;
    }
    _setupSecret = String(data.secret);
    // Alleen otpauth:// als href/QR: een onverwachte scheme
    // (javascript:, https-phishing) uit een foute/compromised
    // backend-response mag geen klikbare link worden.
    const otpauthRaw = data.otpauth_url ? String(data.otpauth_url) : '';
    const otpauth = otpauthRaw.startsWith('otpauth://') ? otpauthRaw : '';
    const grouped = _setupSecret.replace(/(.{4})/g, '$1 ').trim();
    const body = document.getElementById('tfa-body');
    body.innerHTML = `
      <div class="gp-section">
        <div class="gp-section-title">Stap 1 — Scan of typ de sleutel in je authenticator-app</div>
        <div class="gp-qr-wrap">
          <canvas id="tfa-qr" class="gp-qr-canvas" width="220" height="220" role="img"
            aria-label="QR-code om 2FA in te stellen in je authenticator-app"></canvas>
          <div>
            <div class="lbl">Sleutel (handmatig invoeren)</div>
            <div class="gp-mono gp-secret">${esc(grouped)}</div>
            <div class="gp-actions">
              <button class="btn-g gp-touch" data-action-click="twoFactorCopySecret">Sleutel kopiëren</button>
              ${otpauth ? `<a class="btn-g gp-touch" href="${esc(otpauth)}">Openen in authenticator-app</a>` : ''}
            </div>
            <div class="gp-plate-hint">Deel deze sleutel met niemand. Ze wordt alleen nu getoond.</div>
          </div>
        </div>
      </div>
      <div class="gp-section">
        <div class="gp-section-title">Stap 2 — Bevestig met een code uit de app</div>
        <div class="gp-form-grid">
          <div>
            <label class="lbl" for="tfa-enable-code">6-cijferige code</label>
            <input class="inp gp-code-input" id="tfa-enable-code" type="text" inputmode="numeric"
              autocomplete="one-time-code" spellcheck="false" maxlength="6" placeholder="123456">
          </div>
        </div>
        <div class="gp-actions">
          <button class="btn-p gp-touch" id="tfa-enable-btn" data-action-click="twoFactorEnable" data-args-click='[{"$this":1}]'>Bevestigen en inschakelen</button>
          <button class="btn-g gp-touch" data-action-click="renderInstBeveiliging">Annuleren</button>
        </div>
      </div>`;
    if (otpauth) {
      const okQr = await renderQr(document.getElementById('tfa-qr'), otpauth);
      if (!okQr) document.getElementById('tfa-qr')?.classList.add('hidden');
    } else {
      document.getElementById('tfa-qr')?.classList.add('hidden');
    }
    document.getElementById('tfa-enable-code')?.focus();
  } catch (e) {
    msg(networkErrorMessage(e));
    if (btn) { btn.disabled = false; btn.textContent = '2FA inschakelen'; }
  } finally { guardEnd('tfa-setup'); }
}

export async function twoFactorCopySecret() {
  if (!_setupSecret) return;
  try {
    await navigator.clipboard.writeText(_setupSecret);
    msg('Sleutel gekopieerd.', 'gp-ok');
  } catch (_) {
    msg('Kopiëren lukte niet — typ de sleutel handmatig over.', 'gp-warn');
  }
}

export async function twoFactorEnable(btn) {
  if (!guardStart('tfa-enable')) return;
  const codeEl = document.getElementById('tfa-enable-code');
  const code = (codeEl?.value || '').trim();
  msg('');
  if (!/^\d{6}$/.test(code)) {
    msg('Geef de 6-cijferige code uit je authenticator-app in.', 'gp-warn');
    codeEl?.focus();
    guardEnd('tfa-enable');
    return;
  }
  if (btn) { btn.disabled = true; btn.textContent = 'Controleren…'; }
  try {
    const { r, j, data, ok } = await twoFactorCall('auth/2fa/enable', 'POST', { code });
    if (!ok) {
      msg(r.status === 422 || r.status === 401
        ? 'Ongeldige code — controleer de tijd op je telefoon en probeer opnieuw.'
        : beErrorMessage(r.status, j, '2FA inschakelen mislukt.'));
      if (btn) { btn.disabled = false; btn.textContent = 'Bevestigen en inschakelen'; }
      codeEl?.focus();
      return;
    }
    _setupSecret = null;
    _recoveryCodes = Array.isArray(data.recovery_codes)
      ? data.recovery_codes.map(String) : [];
    renderRecoveryCodes();
  } catch (e) {
    msg(networkErrorMessage(e));
    if (btn) { btn.disabled = false; btn.textContent = 'Bevestigen en inschakelen'; }
  } finally { guardEnd('tfa-enable'); }
}

function renderRecoveryCodes() {
  const body = document.getElementById('tfa-body');
  if (!body) return;
  msg('2FA is ingeschakeld.', 'gp-ok');
  if (!_recoveryCodes.length) {
    body.innerHTML = `
      <div class="gp-section">
        <div class="gp-section-title">2FA staat aan</div>
        <div class="gp-plate-hint">Er werden geen herstelcodes teruggegeven door de server.
          Bewaar je authenticator-app goed; zonder code kun je niet meer inloggen.</div>
        <div class="gp-actions">
          <button class="btn-p gp-touch" data-action-click="renderInstBeveiliging">Klaar</button>
        </div>
      </div>`;
    return;
  }
  body.innerHTML = `
    <div class="gp-section">
      <div class="gp-section-title">Bewaar je herstelcodes — ze worden maar één keer getoond</div>
      <div class="gp-warn" role="alert">Met een herstelcode kun je één keer inloggen als je je
        telefoon kwijt bent. Bewaar ze op een veilige plek (bv. je wachtwoordmanager of op papier),
        niet in een screenshot op dezelfde telefoon.</div>
      <ul class="gp-recovery-list" aria-label="Herstelcodes">
        ${_recoveryCodes.map(c => `<li class="gp-mono">${esc(c)}</li>`).join('')}
      </ul>
      <div class="gp-actions">
        <button class="btn-g gp-touch" data-action-click="twoFactorCopyRecovery">Codes kopiëren</button>
        <button class="btn-g gp-touch" data-action-click="twoFactorDownloadRecovery">Downloaden (.txt)</button>
      </div>
      <label class="gp-check-label">
        <input type="checkbox" id="tfa-recovery-saved" data-action-change="twoFactorRecoverySaved" data-args-change='[{"$checked":1}]'>
        Ik heb de herstelcodes veilig bewaard
      </label>
      <div class="gp-actions">
        <button class="btn-p gp-touch" id="tfa-recovery-done" disabled
          data-action-click="twoFactorRecoveryDone">Klaar</button>
      </div>
    </div>`;
}

export async function twoFactorCopyRecovery() {
  if (!_recoveryCodes?.length) return;
  try {
    await navigator.clipboard.writeText(_recoveryCodes.join('\n'));
    msg('Herstelcodes gekopieerd.', 'gp-ok');
  } catch (_) {
    msg('Kopiëren lukte niet — download de codes of schrijf ze over.', 'gp-warn');
  }
}

export function twoFactorDownloadRecovery() {
  if (!_recoveryCodes?.length) return;
  const text = [
    'GaragePro — herstelcodes voor tweestapsverificatie (2FA)',
    'Elke code werkt één keer. Bewaar dit bestand op een veilige plek.',
    '',
    ..._recoveryCodes,
    '',
  ].join('\n');
  const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
  const a = document.createElement('a');
  a.href = url;
  a.download = 'garagepro-herstelcodes.txt';
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}

export function twoFactorRecoverySaved(checked) {
  const btn = document.getElementById('tfa-recovery-done');
  if (btn) btn.disabled = !checked;
}

export function twoFactorRecoveryDone() {
  // Codes uit geheugen én DOM wissen zodra de gebruiker bevestigt.
  _recoveryCodes = null;
  renderInstBeveiliging();
}

export async function twoFactorDisable(btn) {
  if (!guardStart('tfa-disable')) return;
  const passEl = document.getElementById('tfa-disable-pass');
  const codeEl = document.getElementById('tfa-disable-code');
  const password = passEl?.value || '';
  const code = (codeEl?.value || '').trim();
  msg('');
  if (!password || !code) {
    msg('Geef je wachtwoord én een code in om 2FA uit te schakelen.', 'gp-warn');
    (password ? codeEl : passEl)?.focus();
    guardEnd('tfa-disable');
    return;
  }
  if (!confirm('2FA uitschakelen? Je account is daarna alleen met een wachtwoord beveiligd.')) {
    guardEnd('tfa-disable');
    return;
  }
  if (btn) { btn.disabled = true; btn.textContent = 'Uitschakelen…'; }
  try {
    const { r, j, ok } = await twoFactorCall('auth/2fa/disable', 'POST', { password, code });
    if (passEl) passEl.value = '';
    if (codeEl) codeEl.value = '';
    if (!ok) {
      msg(r.status === 401 || r.status === 422
        ? 'Wachtwoord of code onjuist — 2FA blijft aan staan.'
        : beErrorMessage(r.status, j, '2FA uitschakelen mislukt.'));
      if (btn) { btn.disabled = false; btn.textContent = '2FA uitschakelen'; }
      return;
    }
    await renderInstBeveiliging();
    msg('2FA is uitgeschakeld.', 'gp-warn');
  } catch (e) {
    if (passEl) passEl.value = '';
    msg(networkErrorMessage(e));
    if (btn) { btn.disabled = false; btn.textContent = '2FA uitschakelen'; }
  } finally { guardEnd('tfa-disable'); }
}

// Register globals (data-action-* allowlist in actions.js)
window.renderInstBeveiliging = renderInstBeveiliging;
window.twoFactorSetup = twoFactorSetup;
window.twoFactorCopySecret = twoFactorCopySecret;
window.twoFactorEnable = twoFactorEnable;
window.twoFactorCopyRecovery = twoFactorCopyRecovery;
window.twoFactorDownloadRecovery = twoFactorDownloadRecovery;
window.twoFactorRecoverySaved = twoFactorRecoverySaved;
window.twoFactorRecoveryDone = twoFactorRecoveryDone;
window.twoFactorDisable = twoFactorDisable;
