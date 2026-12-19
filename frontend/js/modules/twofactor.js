/**
 * GaragePro — Tweestapsverificatie (2FA/TOTP) instellingen
 *
 * Backend-contract:
 *   GET  auth/2fa/status  -> {enabled, recovery_codes_remaining}
 *   POST auth/2fa/setup   {password} -> {secret, otpauth_url}
 *   POST auth/2fa/enable  {password, code}
 *        -> {enabled:true, recovery_codes:[...], token, refresh_token}
 *   POST auth/2fa/disable {password, code}
 *        -> {enabled:false, token, refresh_token}
 * Enable/disable maken de oude tokens dood: verse tokens uit de
 * response altijd overnemen (adoptFreshTokens).
 * Antwoorden mogen in {success,data:{...}} verpakt zitten of kaal zijn.
 * Defensief: endpoint nog niet live (404) of fout -> nette NL-melding,
 * nooit een vals "ingeschakeld".
 *
 * Secret en herstelcodes leven alleen in het geheugen van deze pagina:
 * niet in localStorage, niet in de DOM nadat de stap klaar is.
 *
 * @module modules/twofactor
 */

import { API } from '../state.js';
import { apiFetchRaw, readJson, isApiSuccess, networkErrorMessage } from '../api.js';
import { esc } from '../utils.js';
import { renderQr } from '../qr.js';
import { beErrorMessage, guardStart, guardEnd } from './wetgeving.js';
import { t } from '../i18n.js';
import { adoptFreshTokens } from '../auth.js';

let _setupSecret = null;      // alleen tijdens de setup-stap
let _recoveryCodes = null;    // alleen tot de gebruiker bevestigt
window.addEventListener('gp:logout', () => {
  _setupSecret = null;
  _recoveryCodes = null;
});

function unwrap(j) { return j?.data ?? j ?? {}; }

async function twoFactorCall(path, method = 'GET', body = null) {
  const r = await apiFetchRaw(`${API}/${path}`, {
    method,
    headers: { 'Content-Type': 'application/json' },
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
    <div class="sec u48">${esc(t('tfa.title'))}</div>
    <div class="gp-plate-hint">${esc(t('tfa.intro'))}</div>
    <div id="tfa-msg" aria-live="polite"></div>
    <div id="tfa-body">${inner}</div>`;
}

export async function renderInstBeveiliging() {
  const el = document.getElementById('inst-content');
  if (!el) return;
  _setupSecret = null;
  _recoveryCodes = null;
  el.innerHTML = shell(`<div class="u42"><div class="spin u30"></div>${esc(t('tfa.loadingStatus'))}</div>`);
  try {
    const { r, j, data, ok } = await twoFactorCall('auth/2fa/status');
    if (!ok) {
      el.innerHTML = shell('');
      msg(beErrorMessage(r.status, j, t('tfa.statusLoadFailed')));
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
      <div class="gp-section-title">${esc(t('tfa.status'))} <span class="badge u34">${esc(t('tfa.off'))}</span></div>
      <div class="gp-plate-hint">${esc(t('tfa.offHint'))}</div>
      <div class="gp-form-grid">
        <div>
          <label class="lbl" for="tfa-setup-pass">${esc(t('tfa.password'))}</label>
          <input class="inp" id="tfa-setup-pass" type="password" autocomplete="current-password">
        </div>
      </div>
      <div class="gp-actions">
        <button class="btn-p gp-touch" id="tfa-setup-btn" data-action-click="twoFactorSetup" data-args-click='[{"$this":1}]'>${esc(t('tfa.enable'))}</button>
      </div>
    </div>`;
}

function renderEnabled(data) {
  const body = document.getElementById('tfa-body');
  if (!body) return;
  const remaining = data.recovery_codes_remaining;
  body.innerHTML = `
    <div class="gp-section">
      <div class="gp-section-title">${esc(t('tfa.status'))} <span class="badge u32">${esc(t('tfa.on'))}</span></div>
      ${remaining !== undefined && remaining !== null
        ? `<div class="gp-plate-hint">${esc(t('tfa.recoveryLeft'))} <strong>${esc(remaining)}</strong>.
             ${Number(remaining) <= 2 ? t('tfa.recoveryLow') : ''}</div>`
        : ''}
    </div>
    <div class="gp-section">
      <div class="gp-section-title">${esc(t('tfa.disableTitle'))}</div>
      <div class="gp-plate-hint">${esc(t('tfa.disableHint'))}</div>
      <div class="gp-form-grid">
        <div>
          <label class="lbl" for="tfa-disable-pass">${esc(t('tfa.password'))}</label>
          <input class="inp" id="tfa-disable-pass" type="password" autocomplete="current-password">
        </div>
        <div>
          <label class="lbl" for="tfa-disable-code">${esc(t('tfa.code'))}</label>
          <input class="inp gp-code-input" id="tfa-disable-code" type="text"
            autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="32">
        </div>
      </div>
      <div class="gp-actions">
        <button class="btn-g gp-touch" id="tfa-disable-btn" data-action-click="twoFactorDisable" data-args-click='[{"$this":1}]'>${esc(t('tfa.disableTitle'))}</button>
      </div>
    </div>`;
}

export async function twoFactorSetup(btn) {
  if (!guardStart('tfa-setup')) return;
  const passEl = document.getElementById('tfa-setup-pass');
  const password = passEl?.value || '';
  msg('');
  if (!password) {
    msg(t('tfa.enterPassword'), 'gp-warn');
    passEl?.focus();
    guardEnd('tfa-setup');
    return;
  }
  if (btn) { btn.disabled = true; btn.textContent = t('tfa.preparing'); }
  try {
    const { r, j, data, ok } = await twoFactorCall('auth/2fa/setup', 'POST', { password });
    if (passEl) passEl.value = '';
    if (!ok || !data.secret) {
      msg(r.status === 401 ? t('tfa.reauthFailed')
        : beErrorMessage(r.status, j, t('tfa.setupFailed')));
      if (btn) { btn.disabled = false; btn.textContent = t('tfa.enable'); }
      return;
    }
    _setupSecret = String(data.secret);
    // Alleen otpauth:// als href/QR: een onverwachte scheme
    // (javascript:, https-phishing) uit een foute/compromised
    // backend-response mag geen klikbare link worden.
    const otpauthRaw = data.otpauth_url ? String(data.otpauth_url).trim() : '';
    // Streng: alleen otpauth://totp|hotp met secret-parameter, geen
    // whitespace/control-chars of andere schemes (javascript:, https:).
    let otpauth = '';
    try {
      const u = new URL(otpauthRaw);
      if (u.protocol === 'otpauth:' && /^(totp|hotp)$/i.test(u.hostname)
          && u.searchParams.get('secret') && !/[\s\u0000-\u001f]/.test(otpauthRaw)) {
        otpauth = otpauthRaw;
      }
    } catch (_) { otpauth = ''; }
    const grouped = _setupSecret.replace(/(.{4})/g, '$1 ').trim();
    const body = document.getElementById('tfa-body');
    body.innerHTML = `
      <div class="gp-section">
        <div class="gp-section-title">${esc(t('tfa.step1'))}</div>
        <div class="gp-qr-wrap">
          <canvas id="tfa-qr" class="gp-qr-canvas" width="220" height="220" role="img"
            aria-label="${esc(t('tfa.qrAlt'))}"></canvas>
          <div>
            <div class="lbl">${esc(t('tfa.secretLabel'))}</div>
            <div class="gp-mono gp-secret">${esc(grouped)}</div>
            <div class="gp-actions">
              <button class="btn-g gp-touch" data-action-click="twoFactorCopySecret">${esc(t('tfa.copySecret'))}</button>
              ${otpauth ? `<a class="btn-g gp-touch" href="${esc(otpauth)}">${esc(t('tfa.openApp'))}</a>` : ''}
            </div>
            <div class="gp-plate-hint">${esc(t('tfa.secretWarning'))}</div>
          </div>
        </div>
      </div>
      <div class="gp-section">
        <div class="gp-section-title">${esc(t('tfa.step2'))}</div>
        <div class="gp-form-grid">
          <div>
            <label class="lbl" for="tfa-enable-code">${esc(t('tfa.sixDigit'))}</label>
            <input class="inp gp-code-input" id="tfa-enable-code" type="text" inputmode="numeric"
              autocomplete="one-time-code" spellcheck="false" maxlength="6" placeholder="123456">
          </div>
          <div>
            <label class="lbl" for="tfa-enable-pass">${esc(t('tfa.password'))}</label>
            <input class="inp" id="tfa-enable-pass" type="password" autocomplete="current-password">
          </div>
        </div>
        <div class="gp-actions">
          <button class="btn-p gp-touch" id="tfa-enable-btn" data-action-click="twoFactorEnable" data-args-click='[{"$this":1}]'>${esc(t('tfa.confirmEnable'))}</button>
          <button class="btn-g gp-touch" data-action-click="renderInstBeveiliging">${esc(t('common.cancel'))}</button>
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
    if (btn) { btn.disabled = false; btn.textContent = t('tfa.enable'); }
  } finally { guardEnd('tfa-setup'); }
}

export async function twoFactorCopySecret() {
  if (!_setupSecret) return;
  try {
    await navigator.clipboard.writeText(_setupSecret);
    msg(t('tfa.secretCopied'), 'gp-ok');
  } catch (_) {
    msg(t('tfa.copyFailed'), 'gp-warn');
  }
}

export async function twoFactorEnable(btn) {
  if (!guardStart('tfa-enable')) return;
  const codeEl = document.getElementById('tfa-enable-code');
  const passEl = document.getElementById('tfa-enable-pass');
  const code = (codeEl?.value || '').trim();
  const password = passEl?.value || '';
  msg('');
  if (!password) {
    msg(t('tfa.enterPassword'), 'gp-warn');
    passEl?.focus();
    guardEnd('tfa-enable');
    return;
  }
  if (!/^\d{6}$/.test(code)) {
    msg(t('tfa.enterCode'), 'gp-warn');
    codeEl?.focus();
    guardEnd('tfa-enable');
    return;
  }
  if (btn) { btn.disabled = true; btn.textContent = t('tfa.checking'); }
  try {
    const { r, j, data, ok } = await twoFactorCall('auth/2fa/enable', 'POST', { password, code });
    if (passEl) passEl.value = '';
    if (!ok) {
      msg((j?.error?.code || j?.code) === 'REAUTH_REQUIRED'
        ? t('tfa.reauthFailed')
        : r.status === 422 || r.status === 401
          ? t('tfa.invalidCode')
          : beErrorMessage(r.status, j, t('tfa.enableFailed')));
      if (btn) { btn.disabled = false; btn.textContent = t('tfa.confirmEnable'); }
      codeEl?.focus();
      return;
    }
    adoptFreshTokens(data);
    _setupSecret = null;
    _recoveryCodes = Array.isArray(data.recovery_codes)
      ? data.recovery_codes.map(String) : [];
    renderRecoveryCodes();
  } catch (e) {
    msg(networkErrorMessage(e));
    if (btn) { btn.disabled = false; btn.textContent = t('tfa.confirmEnable'); }
  } finally { guardEnd('tfa-enable'); }
}

function renderRecoveryCodes() {
  const body = document.getElementById('tfa-body');
  if (!body) return;
  msg(t('tfa.enabledMsg'), 'gp-ok');
  if (!_recoveryCodes.length) {
    body.innerHTML = `
      <div class="gp-section">
        <div class="gp-section-title">${esc(t('tfa.on'))}</div>
        <div class="gp-plate-hint">${esc(t('tfa.noRecovery'))}</div>
        <div class="gp-actions">
          <button class="btn-p gp-touch" data-action-click="renderInstBeveiliging">${esc(t('tfa.done'))}</button>
        </div>
      </div>`;
    return;
  }
  body.innerHTML = `
    <div class="gp-section">
      <div class="gp-section-title">${esc(t('tfa.saveRecovery'))}</div>
      <div class="gp-warn" role="alert">${esc(t('tfa.recoveryWarning'))}</div>
      <ul class="gp-recovery-list" aria-label="${esc(t('tfa.recoveryCodes'))}">
        ${_recoveryCodes.map(c => `<li class="gp-mono">${esc(c)}</li>`).join('')}
      </ul>
      <div class="gp-actions">
        <button class="btn-g gp-touch" data-action-click="twoFactorCopyRecovery">${esc(t('tfa.copyCodes'))}</button>
        <button class="btn-g gp-touch" data-action-click="twoFactorDownloadRecovery">${esc(t('tfa.downloadCodes'))}</button>
      </div>
      <label class="gp-check-label">
        <input type="checkbox" id="tfa-recovery-saved" data-action-change="twoFactorRecoverySaved" data-args-change='[{"$checked":1}]'>
        ${esc(t('tfa.savedCodes'))}
      </label>
      <div class="gp-actions">
        <button class="btn-p gp-touch" id="tfa-recovery-done" disabled
          data-action-click="twoFactorRecoveryDone">${esc(t('tfa.done'))}</button>
      </div>
    </div>`;
}

export async function twoFactorCopyRecovery() {
  if (!_recoveryCodes?.length) return;
  try {
    await navigator.clipboard.writeText(_recoveryCodes.join('\n'));
    msg(t('tfa.codesCopied'), 'gp-ok');
  } catch (_) {
    msg(t('tfa.copyCodesFailed'), 'gp-warn');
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
    msg(t('tfa.enterPassCode'), 'gp-warn');
    (password ? codeEl : passEl)?.focus();
    guardEnd('tfa-disable');
    return;
  }
  if (!confirm(t('tfa.disableConfirm'))) {
    guardEnd('tfa-disable');
    return;
  }
  if (btn) { btn.disabled = true; btn.textContent = t('tfa.disabling'); }
  try {
    const { r, j, data, ok } = await twoFactorCall('auth/2fa/disable', 'POST', { password, code });
    if (passEl) passEl.value = '';
    if (codeEl) codeEl.value = '';
    if (!ok) {
      msg(r.status === 401 || r.status === 422
        ? t('tfa.wrongPassCode')
        : beErrorMessage(r.status, j, t('tfa.disableFailed')));
      if (btn) { btn.disabled = false; btn.textContent = t('tfa.disableTitle'); }
      return;
    }
    adoptFreshTokens(data);
    await renderInstBeveiliging();
    msg(t('tfa.disabledMsg'), 'gp-warn');
  } catch (e) {
    if (passEl) passEl.value = '';
    msg(networkErrorMessage(e));
    if (btn) { btn.disabled = false; btn.textContent = t('tfa.disableTitle'); }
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
