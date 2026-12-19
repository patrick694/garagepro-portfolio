/**
 * GaragePro — Authentication Module
 * Handles login, logout, and token management.
 *
 * @module auth
 */

import {
  token, setToken, refreshToken, setRefreshToken, DATA,
  setAllWO, setAllKlanten, setAllFacturen, setAllLeveranciers, setAllBestellingen,
} from './state.js';
import { buildApiUrl, apiErrorMessage } from './api.js';
import { t } from './i18n.js';

// ── Idle-lock ────────────────────────────────────────────────────
// Gedeelde werkplaats-pc: na 20 min zonder activiteit automatisch
// uitloggen (tokens + DOM wissen via doLogout), zodat een vergeten
// sessie geen klant-/factuurdata open laat staan.
const IDLE_LOCK_MS = 20 * 60 * 1000;
let _idleTimer = null;
let _lastActivity = Date.now();
function armIdleLock() {
  clearTimeout(_idleTimer);
  if (!token) return;
  _lastActivity = Date.now();
  _idleTimer = setTimeout(() => {
    if (!token) return;
    doLogout();
    const err = document.getElementById('login-err');
    if (err) { err.textContent = t('login.idleLocked'); err.style.display = 'block'; }
  }, IDLE_LOCK_MS);
}
function noteActivity() {
  if (!token) return;
  // Throttle: hoogstens 1x per 30s de timer opnieuw zetten.
  if (Date.now() - _lastActivity < 30_000) return;
  armIdleLock();
}
['pointerdown', 'keydown', 'touchstart'].forEach(ev =>
  document.addEventListener(ev, noteActivity, { passive: true }));

export function checkAuth() {
  if (!token) {
    document.getElementById('login-overlay').classList.remove('hidden');
    return;
  }
  document.getElementById('login-overlay').classList.add('hidden');
  armIdleLock();
  // Herladen met een restricted must-change-token: auth/me is dan
  // een van de twee toegestane endpoints en zegt
  // password_change_required. Alleen bij expliciet true blokkeren;
  // elke andere uitkomst (ook een fout) volgt het bestaande pad,
  // zodat dev/demo en gewone sessies nooit extra geblokkeerd raken.
  (async () => {
    let me = null;
    try {
      const r = await fetch(buildApiUrl('auth/me'), {
        headers: { Authorization: `Bearer ${token}` },
        signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
          ? AbortSignal.timeout(10_000) : undefined,
      });
      const j = await r.json().catch(() => null);
      if (r.ok && j?.success) me = j.data ?? j;
    } catch (_) { /* tolerant: bestaand pad hieronder */ }
    if (me?.password_change_required === true) {
      showPasswordChange();
      return;
    }
    if (me?.must_change_password === true) showPasswordChangeAdvised(true);
    // initApp is called from app.js after all modules are loaded
    import('./app.js').then(m => m.initApp());
  })();
}

// ── Verplicht wachtwoord wijzigen (must-change) ──────────────────
// Backend-contract: login/me geven must_change_password (vlag) en
// password_change_required (alleen true in echte productie, met
// restricted token zonder refresh). Alleen dat laatste blokkeert;
// in dev/demo is de vlag informatief (banner, niet blokkeren).
export function showPasswordChange() {
  cancelTwoFactor();
  document.getElementById('login-form-wrap')?.classList.add('hidden');
  document.getElementById('login-pwdchange-wrap')?.classList.remove('hidden');
  document.getElementById('login-overlay')?.classList.remove('hidden');
  const err = document.getElementById('login-err');
  if (err) err.style.display = 'none';
  document.getElementById('login-ok')?.classList.add('hidden');
  document.getElementById('pwdchange-current')?.focus();
}

function hidePasswordChange() {
  document.getElementById('login-pwdchange-wrap')?.classList.add('hidden');
  document.getElementById('login-form-wrap')?.classList.remove('hidden');
  ['pwdchange-current', 'pwdchange-new', 'pwdchange-confirm'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.value = '';
  });
}

export function showPasswordChangeAdvised(on) {
  const banner = document.getElementById('gp-pwdchange-banner');
  if (!banner) return;
  banner.textContent = on ? t('login.passwordChangeAdvised') : '';
  banner.classList.toggle('hidden', !on);
}

export function cancelPasswordChange() {
  hidePasswordChange();
  doLogout();
}

export async function doChangePassword() {
  const btn = document.getElementById('pwdchange-btn');
  const err = document.getElementById('login-err');
  const current = document.getElementById('pwdchange-current').value;
  const next = document.getElementById('pwdchange-new').value;
  const confirmNew = document.getElementById('pwdchange-confirm').value;
  const fail = msg => {
    err.textContent = msg;
    err.style.display = 'block';
  };
  err.style.display = 'none';
  if (!current || !next || !confirmNew) return fail(t('login.passwordChangeFillAll'));
  if (next !== confirmNew) return fail(t('login.passwordChangeMismatch'));
  if (next === current) return fail(t('login.passwordChangeSame'));
  // Zelfde eisen als de backend, zodat de gebruiker niet pas na een
  // 422 hoort wat er mis is.
  if (next.length < 8 || !/[A-Z]/.test(next) || !/[0-9]/.test(next)) {
    return fail(t('login.passwordChangeWeak'));
  }
  if (btn.disabled) return;
  btn.textContent = t('login.passwordChangeSubmitting');
  btn.disabled = true;
  try {
    const r = await fetch(buildApiUrl('auth/change-password'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: JSON.stringify({ current_password: current, new_password: next }),
      signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(30_000) : undefined,
    });
    const j = await r.json().catch(() => null);
    if (r.ok && j?.success) {
      // Backend bumpt token_version + trekt refresh-tokens in:
      // opnieuw inloggen met het nieuwe wachtwoord is verplicht.
      hidePasswordChange();
      doLogout();
      const ok = document.getElementById('login-ok');
      if (ok) {
        ok.textContent = t('login.passwordChanged');
        ok.classList.remove('hidden');
      }
      document.getElementById('login-pass')?.focus();
    } else if (r.status === 401) {
      fail(t('login.passwordChangeCurrentWrong'));
      document.getElementById('pwdchange-current')?.focus();
    } else if (r.status === 429) {
      fail(t('login.passwordChangeRateLimited'));
    } else {
      fail(apiErrorMessage(j, t('login.serverError')));
    }
  } catch (e) {
    fail(e?.name === 'TimeoutError' || e?.name === 'AbortError'
      ? t('login.serverError') : t('common.networkError'));
  } finally {
    btn.textContent = t('login.passwordChangeSubmit');
    btn.disabled = false;
  }
}

// 403 PASSWORD_CHANGE_REQUIRED ergens in de app (api.js-event):
// restricted sessie -> verplicht scherm, geen leeg dashboard.
window.addEventListener('gp:password-change-required', () => {
  if (token) showPasswordChange();
});
window.addEventListener('gp:lang-change', () => {
  const banner = document.getElementById('gp-pwdchange-banner');
  if (banner && !banner.classList.contains('hidden')) {
    banner.textContent = t('login.passwordChangeAdvised');
  }
});

/**
 * Neem verse tokens over uit een response die de oude sessie dood
 * maakt (2FA enable/disable: token_version bump). Zonder dit blijft
 * de UI met dode tokens werken tot de eerste 401-refresh faalt.
 */
export function adoptFreshTokens(data) {
  if (!data?.token) return false;
  setToken(data.token);
  try { localStorage.setItem('auth_token', data.token); } catch (_) {}
  if (data.refresh_token) {
    setRefreshToken(data.refresh_token);
    try { localStorage.setItem('refresh_token', data.refresh_token); } catch (_) {}
  }
  armIdleLock();
  return true;
}

function finishLogin(data) {
  setToken(data.token);
  localStorage.setItem('auth_token', data.token);
  if (data.refresh_token) {
    setRefreshToken(data.refresh_token);
    localStorage.setItem('refresh_token', data.refresh_token);
  } else {
    // Restricted must-change-login geeft bewust geen refresh-token.
    setRefreshToken(null);
    localStorage.removeItem('refresh_token');
  }
  document.getElementById('login-pass').value = '';
  cancelTwoFactor();
  document.getElementById('login-ok')?.classList.add('hidden');
  armIdleLock();
  if (data.password_change_required === true) {
    // Alleen echte productie: eerst wachtwoord wijzigen, geen app.
    showPasswordChange();
    return;
  }
  hidePasswordChange();
  // Dev/demo: must_change_password is informatief, niet blokkerend.
  showPasswordChangeAdvised(
    data.must_change_password === true || data.user?.must_change_password === true);
  document.getElementById('login-overlay').classList.add('hidden');
  import('./app.js').then(m => m.initApp());
}

// ── Login-tussenstap: tweestapsverificatie (2FA) ──────────────────
// POST auth/login kan {two_factor_required:true, challenge_token,
// expires_in} geven in plaats van tokens; dan volgt POST
// auth/2fa/verify {challenge_token, code} (TOTP of herstelcode).
// De challenge leeft alleen in het geheugen, nooit in localStorage.
let _twoFactorChallenge = null;
let _twoFactorTimer = null;

function showTwoFactorStep(challengeToken, expiresIn) {
  _twoFactorChallenge = challengeToken;
  document.getElementById('login-form-wrap')?.classList.add('hidden');
  const step = document.getElementById('login-2fa-wrap');
  step?.classList.remove('hidden');
  const err = document.getElementById('login-err');
  err.style.display = 'none';
  const codeEl = document.getElementById('login-2fa-code');
  if (codeEl) { codeEl.value = ''; codeEl.focus(); }
  const expiresEl = document.getElementById('login-2fa-expires');
  clearInterval(_twoFactorTimer);
  const seconds = Number(expiresIn);
  if (expiresEl && Number.isFinite(seconds) && seconds > 0) {
    let left = Math.floor(seconds);
    const tick = () => {
      if (left <= 0) {
        cancelTwoFactor();
        err.textContent = t('login.twoFactorExpired');
        err.style.display = 'block';
        return;
      }
      const mm = String(Math.floor(left / 60)).padStart(2, '0');
      const ss = String(left % 60).padStart(2, '0');
      expiresEl.textContent = t('login.twoFactorExpiresIn', { time: `${mm}:${ss}` });
      left -= 1;
    };
    tick();
    _twoFactorTimer = setInterval(tick, 1000);
  } else if (expiresEl) {
    expiresEl.textContent = '';
  }
}

export function cancelTwoFactor() {
  _twoFactorChallenge = null;
  clearInterval(_twoFactorTimer);
  _twoFactorTimer = null;
  const codeEl = document.getElementById('login-2fa-code');
  if (codeEl) codeEl.value = '';
  document.getElementById('login-2fa-wrap')?.classList.add('hidden');
  document.getElementById('login-form-wrap')?.classList.remove('hidden');
}

export async function doLoginTwoFactor() {
  const btn = document.getElementById('login-2fa-btn');
  const err = document.getElementById('login-err');
  const codeEl = document.getElementById('login-2fa-code');
  const code = codeEl.value.trim();
  err.style.display = 'none';
  if (!_twoFactorChallenge) {
    cancelTwoFactor();
    err.textContent = t('login.twoFactorExpired');
    err.style.display = 'block';
    return;
  }
  if (!code) {
    err.textContent = t('login.twoFactorFillCode');
    err.style.display = 'block';
    codeEl.focus();
    return;
  }
  if (btn.disabled) return;
  btn.textContent = t('login.twoFactorVerifying');
  btn.disabled = true;
  try {
    const r = await fetch(buildApiUrl('auth/2fa/verify'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ challenge_token: _twoFactorChallenge, code }),
      signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(30_000) : undefined,
    });
    const j = await r.json().catch(() => null);
    if (r.ok && j?.success && j.data?.token) {
      finishLogin(j.data);
    } else {
      codeEl.value = '';
      if (r.status === 410) {
        cancelTwoFactor();
        err.textContent = t('login.twoFactorExpired');
      } else {
        // 401/422 generiek: geen hint of code of challenge fout was.
        err.textContent = (r.status === 401 || r.status === 422)
          ? t('login.twoFactorInvalid')
          : apiErrorMessage(j, t('login.serverError'));
      }
      err.style.display = 'block';
      codeEl.focus();
    }
  } catch (e) {
    err.textContent = e?.name === 'TimeoutError' || e?.name === 'AbortError' ? t('login.serverError') : t('common.networkError');
    err.style.display = 'block';
  } finally {
    btn.textContent = t('login.twoFactorSubmit');
    btn.disabled = false;
  }
}

export async function doLogin() {
  const btn = document.getElementById('login-btn');
  const err = document.getElementById('login-err');
  const userEl = document.getElementById('login-user');
  const passEl = document.getElementById('login-pass');
  const user = userEl.value.trim();
  const pass = passEl.value;
  err.style.display = 'none';
  if (!user || !pass) {
    err.textContent = t('login.fillBoth');
    err.style.display = 'block';
    (user ? passEl : userEl).focus();
    return;
  }
  if (btn.disabled) return;
  btn.innerHTML = `<div class="spin"></div> ${t('login.signingIn')}`;
  btn.disabled = true;
  try {
    const r = await fetch(buildApiUrl('auth/login'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: user, password: pass }),
      signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(30_000) : undefined,
    });
    const j = await r.json().catch(() => null);
    const loginData = j?.data ?? j ?? {};
    if (r.ok && j?.success && loginData.two_factor_required && loginData.challenge_token) {
      // Wachtwoord klopt, maar er is nog een 2FA-code nodig.
      passEl.value = '';
      showTwoFactorStep(loginData.challenge_token, loginData.expires_in);
    } else if (r.ok && j?.success && j.data?.token) {
      finishLogin(j.data);
    } else {
      passEl.value = '';
      // 401 altijd generiek (geen account-enumeratie via de melding),
      // 429/5xx via de NL-codemapping; nooit ruwe backendtekst.
      err.textContent = r.status === 401
        ? t('login.invalid')
        : apiErrorMessage(j, r.status >= 500
          ? t('login.serverError')
          : t('login.invalid'));
      err.style.display = 'block';
      passEl.focus();
    }
  } catch (e) {
    passEl.value = '';
    err.textContent = e?.name === 'TimeoutError' || e?.name === 'AbortError' ? t('login.serverError') : t('common.networkError');
    err.style.display = 'block';
  } finally {
    btn.textContent = t('login.submit');
    btn.disabled = false;
  }
}

let refreshPromise = null;

/**
 * Neem tokens over die een ander tabblad in localStorage heeft gezet.
 * Retourneert true als er een (nieuw) refresh token is overgenomen.
 * Dit voorkomt multi-tab reuse: tab A roteert, tab B gebruikt daarna het
 * verse token in plaats van het oude (dat de server als reuse ziet en de
 * hele tokenfamilie intrekt → iedereen uitgelogd).
 */
function adoptStoredTokens() {
  const storedRefresh = localStorage.getItem('refresh_token');
  const storedToken = localStorage.getItem('auth_token');
  if (storedRefresh && storedRefresh !== refreshToken) {
    setRefreshToken(storedRefresh);
    if (storedToken) setToken(storedToken);
    return true;
  }
  return false;
}

async function refreshOnce() {
  try {
    const r = await fetch(buildApiUrl('auth/refresh'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: refreshToken }),
      signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(15_000) : undefined,
    });
    const j = await r.json().catch(() => null);
    if (r.ok && j?.success && j.data?.token) {
      setToken(j.data.token);
      localStorage.setItem('auth_token', j.data.token);
      if (j.data.refresh_token) {
        setRefreshToken(j.data.refresh_token);
        localStorage.setItem('refresh_token', j.data.refresh_token);
      }
      return true;
    }
    // Mislukt: misschien heeft een ander tabblad intussen geroteerd.
    return adoptStoredTokens() && !!token;
  } catch (_) {
    return adoptStoredTokens() && !!token;
  }
}

/**
 * Vernieuw access token via refresh-rotatie. Retourneert true bij succes.
 * Geserialiseerd over tabbladen met de Web Locks API (waar beschikbaar):
 * binnen de lock wordt eerst localStorage herlezen, zodat maar één tab
 * echt roteert en de rest het resultaat overneemt.
 */
export function tryRefresh() {
  adoptStoredTokens();
  if (!refreshToken) return Promise.resolve(false);
  if (!refreshPromise) {
    const tokenAtStart = refreshToken;
    refreshPromise = (async () => {
      try {
        if (navigator.locks?.request) {
          return await navigator.locks.request('garagepro-refresh', async () => {
            // Ander tabblad was ons voor: tokens overnemen, niet opnieuw roteren.
            if (adoptStoredTokens() && refreshToken !== tokenAtStart) return !!token;
            return refreshOnce();
          });
        }
        return await refreshOnce();
      } finally {
        refreshPromise = null;
      }
    })();
  }
  return refreshPromise;
}

// Tokens synchroniseren tussen tabbladen: inloggen/uitloggen/roteren in
// één tab geldt meteen voor de andere (geen stale token → geen reuse).
window.addEventListener('storage', e => {
  if (e.key !== 'auth_token' && e.key !== 'refresh_token') return;
  if (!localStorage.getItem('auth_token') && !localStorage.getItem('refresh_token')) {
    clearLocalSession();
    return;
  }
  adoptStoredTokens();
});

// Wis alle lokale sessiedata (tokens + geladen bedrijfsdata + zoekveld),
// zodat na uitloggen geen klant/factuurdata in geheugen of DOM achterblijft
// op een gedeelde werkplaats-pc.
function clearLocalSession() {
  // Modules eerst hun eigen caches/timers laten wissen (betaallinks,
  // Peppol-lookup, 2FA-secret, timers, chart) terwijl de token er
  // nog is, zodat per-gebruiker sleutels kloppen.
  try { window.dispatchEvent(new CustomEvent('gp:logout')); } catch (_) {}
  clearTimeout(_idleTimer);
  if (window._gpRefreshTimer) {
    clearInterval(window._gpRefreshTimer);
    window._gpRefreshTimer = null;
  }
  localStorage.removeItem('auth_token');
  localStorage.removeItem('refresh_token');
  // Timer-state van alle gebruikers op deze pc wissen.
  try {
    Object.keys(localStorage)
      .filter(k => k.startsWith('gp_timer_'))
      .forEach(k => localStorage.removeItem(k));
    localStorage.removeItem('portal_token');
    localStorage.removeItem('portal_customer');
    sessionStorage.removeItem('portal_token');
    sessionStorage.removeItem('portal_customer');
  } catch (_) { /* storage geblokkeerd */ }
  setToken(null);
  setRefreshToken(null);
  Object.keys(DATA).forEach(k => { delete DATA[k]; });
  setAllWO([]); setAllKlanten([]); setAllFacturen([]);
  setAllLeveranciers([]); setAllBestellingen([]);
  // Alle formulierwaarden wissen (incl. wachtwoorden en verborgen
  // formulieren in modals); alleen de taalkeuze blijft staan.
  document.querySelectorAll('input, textarea').forEach(el => {
    if (el.type === 'checkbox' || el.type === 'radio') el.checked = false;
    else el.value = '';
  });
  document.querySelectorAll('select').forEach(el => {
    if (el.id !== 'login-lang' && el.id !== 'topbar-lang') el.selectedIndex = 0;
  });
  const drop = document.getElementById('gs-drop');
  if (drop) { drop.innerHTML = ''; drop.style.display = 'none'; }
  document.querySelectorAll('.modal-bg, [id^="mo-"]').forEach(el => {
    el.classList.add('hidden');
    el.classList.remove('open');
  });
  // Gerenderde bedrijfsdata ook uit de DOM halen, niet alleen uit
  // het geheugen: achter het login-overlay bleef anders alles
  // staan (zichtbaar via devtools/overlay weghalen op een gedeelde pc).
  ['klanten-list', 'klant-detail', 'lev-list', 'lev-detail',
   'dash-wo-tbody', 'dash-facturen-list', 'fact-tbody', 'fd-content',
   'mo-wo-content', 'mbd-content', 'inst-content', 'kas-tbody',
   'kas-summary', 'vr-tbody', 'best-tbody', 'con-tbody', 'fleet-tbody',
   'gr-tbody', 'tijd-tbody', 'pers-grid', 'planning-cal',
   'brug-wo-banner', 'brug-wo-list', 'brug-emp-grid', 'brug-nr-grid',
   'brug-status-grid', 'vc-grid', 'ch-grid', 'wo-kanban', 'wo-list',
   'vt-tbody', 'planning-list', 'stat-wo', 'stat-fact', 'stat-klanten',
   'stat-lev', 'stat-tables', 'sw-pause-log', 'brug-pause-info',
   'betaallink-state', 'peppol-lookup-status', 'tfa-body', 'tfa-msg',
   'keuring-alert', 'gp-toast',
  ].forEach(id => { const el = document.getElementById(id); if (el) el.innerHTML = ''; });
  // Subtitels, KPI's en statistieken: aantallen/bedragen zijn ook data.
  document.querySelectorAll('[id$="-subtitle"], [id^="kpi-"], [id^="stat-"]')
    .forEach(el => { el.textContent = ''; });
  document.querySelectorAll('canvas').forEach(c => {
    try { c.getContext('2d')?.clearRect(0, 0, c.width, c.height); } catch (_) {}
  });
  const badge = document.getElementById('nav-wo-badge');
  if (badge) { badge.textContent = '0'; badge.style.display = 'none'; }
  ['user-name', 'user-avatar', 'user-role', 'topbar-date', 'dash-subtitle']
    .forEach(id => { const el = document.getElementById(id); if (el) el.textContent = ''; });
  const keuring = document.getElementById('keuring-alert');
  if (keuring) keuring.style.display = 'none';
  cancelTwoFactor();
  hidePasswordChange();
  showPasswordChangeAdvised(false);
  document.getElementById('login-ok')?.classList.add('hidden');
  document.getElementById('login-overlay')?.classList.remove('hidden');
  document.getElementById('login-user')?.focus();
}

// bfcache: terug-knop na uitloggen mag geen gerenderde data uit de
// cache terugbrengen; opnieuw opruimen en login tonen.
window.addEventListener('pageshow', e => {
  if (e.persisted && !token) clearLocalSession();
});

export function doLogout() {
  const rt = refreshToken;
  clearLocalSession();
  if (rt) {
    fetch(buildApiUrl('auth/logout'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: rt }),
      keepalive: true,
    }).catch(() => {});
  }
}

// ── Register globals ──
window.doLogin = doLogin;
window.doChangePassword = doChangePassword;
window.cancelPasswordChange = cancelPasswordChange;
window.doLoginTwoFactor = doLoginTwoFactor;
window.cancelTwoFactor = cancelTwoFactor;
window.doLogout = doLogout;
window.checkAuth = checkAuth;
