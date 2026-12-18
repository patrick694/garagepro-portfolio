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
import { buildApiUrl, apiErrorMessage, networkErrorMessage } from './api.js';

export function checkAuth() {
  if (!token) {
    document.getElementById('login-overlay').classList.remove('hidden');
  } else {
    document.getElementById('login-overlay').classList.add('hidden');
    // initApp is called from app.js after all modules are loaded
    import('./app.js').then(m => m.initApp());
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
    err.textContent = 'Vul e-mailadres en wachtwoord in';
    err.style.display = 'block';
    (user ? passEl : userEl).focus();
    return;
  }
  if (btn.disabled) return;
  btn.innerHTML = '<div class="spin"></div> Aanmelden…';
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
    if (r.ok && j?.success && j.data?.token) {
      setToken(j.data.token);
      localStorage.setItem('auth_token', j.data.token);
      if (j.data.refresh_token) {
        setRefreshToken(j.data.refresh_token);
        localStorage.setItem('refresh_token', j.data.refresh_token);
      }
      passEl.value = '';
      document.getElementById('login-overlay').classList.add('hidden');
      import('./app.js').then(m => m.initApp());
    } else {
      passEl.value = '';
      // 401 altijd generiek (geen account-enumeratie via de melding),
      // 429/5xx via de NL-codemapping; nooit ruwe backendtekst.
      err.textContent = r.status === 401
        ? 'Ongeldige inloggegevens'
        : apiErrorMessage(j, r.status >= 500
          ? 'Er ging iets mis op de server — probeer het zo opnieuw.'
          : 'Ongeldige inloggegevens');
      err.style.display = 'block';
      passEl.focus();
    }
  } catch (e) {
    passEl.value = '';
    err.textContent = networkErrorMessage(e);
    err.style.display = 'block';
  } finally {
    btn.innerHTML = 'Aanmelden';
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
  localStorage.removeItem('auth_token');
  localStorage.removeItem('refresh_token');
  setToken(null);
  setRefreshToken(null);
  Object.keys(DATA).forEach(k => { delete DATA[k]; });
  setAllWO([]); setAllKlanten([]); setAllFacturen([]);
  setAllLeveranciers([]); setAllBestellingen([]);
  const pass = document.getElementById('login-pass');
  if (pass) pass.value = '';
  const gs = document.getElementById('gs-input');
  if (gs) gs.value = '';
  const drop = document.getElementById('gs-drop');
  if (drop) { drop.innerHTML = ''; drop.style.display = 'none'; }
  document.querySelectorAll('.modal-bg, [id^="mo-"]').forEach(el => {
    el.classList.add('hidden');
    el.classList.remove('open');
  });
  // Gerenderde bedrijfsdata ook uit de DOM halen, niet alleen uit
  // het geheugen: achter het login-overlay bleef anders alles
  // staan (zichtbaar via devtools/overlay weghalen op een gedeelde pc).
  // Alleen dynamische containers; statische formulieren blijven heel
  // zodat opnieuw inloggen zonder reload werkt.
  ['klanten-list', 'klant-detail', 'lev-list', 'lev-detail',
   'dash-wo-tbody', 'dash-facturen-list', 'fact-tbody', 'fd-content',
   'mo-wo-content', 'mbd-content', 'inst-content', 'kas-tbody',
   'kas-summary', 'vr-tbody', 'best-tbody', 'con-tbody', 'fleet-tbody',
   'gr-tbody', 'tijd-tbody', 'pers-grid', 'planning-cal',
   'brug-wo-banner', 'brug-wo-list', 'brug-emp-grid', 'vc-grid',
   'ch-grid', 'wo-kanban', 'wo-list', 'vt-tbody', 'planning-list',
   'stat-wo', 'stat-fact', 'stat-klanten', 'stat-lev',
  ].forEach(id => { const el = document.getElementById(id); if (el) el.innerHTML = ''; });
  document.querySelectorAll('[id^="kpi-"]').forEach(el => { el.textContent = ''; });
  const userName = document.getElementById('user-name');
  if (userName) userName.textContent = '';
  const userAvatar = document.getElementById('user-avatar');
  if (userAvatar) userAvatar.textContent = '';
  const keuring = document.getElementById('keuring-alert');
  if (keuring) keuring.style.display = 'none';
  document.getElementById('login-overlay')?.classList.remove('hidden');
  document.getElementById('login-user')?.focus();
}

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
window.doLogout = doLogout;
window.checkAuth = checkAuth;
