/**
 * GaragePro — Authentication Module
 * Handles login, logout, and token management.
 *
 * @module auth
 */

import { token, setToken } from './state.js';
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

export function doLogout() {
  localStorage.removeItem('auth_token');
  setToken(null);
  document.querySelectorAll('.modal-bg, [id^="mo-"]').forEach(el => el.classList.add('hidden'));
  document.getElementById('login-overlay').classList.remove('hidden');
}

// ── Register globals ──
window.doLogin = doLogin;
window.doLogout = doLogout;
window.checkAuth = checkAuth;
