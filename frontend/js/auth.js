/**
 * GaragePro — Authentication Module
 * Handles login, logout, and token management.
 *
 * @module auth
 */

import { token, setToken, refreshToken, setRefreshToken } from './state.js';
import { buildApiUrl } from './api.js';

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
  const user = document.getElementById('login-user').value.trim();
  const pass = document.getElementById('login-pass').value;
  err.style.display = 'none';
  btn.innerHTML = '<div class="spin"></div> Aanmelden…';
  btn.disabled = true;
  try {
    const r = await fetch(buildApiUrl('auth/login'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: user, password: pass })
    });
    const j = await r.json();
    if (r.ok && j.success && j.data && j.data.token) {
      setToken(j.data.token);
      localStorage.setItem('auth_token', j.data.token);
      if (j.data.refresh_token) {
        setRefreshToken(j.data.refresh_token);
        localStorage.setItem('refresh_token', j.data.refresh_token);
      }
      document.getElementById('login-overlay').classList.add('hidden');
      import('./app.js').then(m => m.initApp());
    } else {
      err.textContent = j?.error?.message || j?.message || 'Ongeldige inloggegevens';
      err.style.display = 'block';
    }
  } catch (e) {
    err.textContent = 'Verbindingsfout — probeer opnieuw';
    err.style.display = 'block';
  } finally {
    btn.innerHTML = 'Aanmelden';
    btn.disabled = false;
  }
}

let refreshPromise = null;

/** Vernieuw access token via refresh-rotatie. Retourneert true bij succes. */
export function tryRefresh() {
  if (!refreshToken) return Promise.resolve(false);
  if (!refreshPromise) {
    refreshPromise = (async () => {
      try {
        const r = await fetch(buildApiUrl('auth/refresh'), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ refresh_token: refreshToken })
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
        return false;
      } catch (_) {
        return false;
      } finally {
        refreshPromise = null;
      }
    })();
  }
  return refreshPromise;
}

export function doLogout() {
  const rt = refreshToken;
  localStorage.removeItem('auth_token');
  localStorage.removeItem('refresh_token');
  setToken(null);
  setRefreshToken(null);
  if (rt) {
    fetch(buildApiUrl('auth/logout'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: rt })
    }).catch(() => {});
  }
  document.querySelectorAll('.modal-bg, [id^="mo-"]').forEach(el => el.classList.add('hidden'));
  document.getElementById('login-overlay').classList.remove('hidden');
}

// ── Register globals ──
window.doLogin = doLogin;
window.doLogout = doLogout;
window.checkAuth = checkAuth;
