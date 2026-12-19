// ═══════════════════════════════════════════════════════════════
// GaragePro Klantenportaal — Standalone SPA
// ═══════════════════════════════════════════════════════════════

const API_BASE = '/api/v1/portal';

function timeoutSignal() {
    return typeof AbortSignal !== 'undefined' && AbortSignal.timeout
        ? AbortSignal.timeout(30_000) : undefined;
}

// Bekende codes -> NL, ongeacht status/ruwe backendtekst.
const ERROR_CODE_MESSAGES = {
    INVALID_TRANSITION: 'Deze statusovergang is niet toegestaan vanuit de huidige status.',
    AUTH_ERROR: 'Uw sessie is verlopen — log opnieuw in.',
    UNAUTHORIZED: 'Uw sessie is verlopen — log opnieuw in.',
    FORBIDDEN: 'U hebt geen toegang tot deze actie.',
    NOT_FOUND: 'Het gevraagde item bestaat niet (meer).',
    CONFLICT: 'Dit conflicteert met bestaande gegevens — vernieuw de pagina en probeer opnieuw.',
    RATE_LIMITED: 'Te veel verzoeken — wacht even en probeer opnieuw.',
    TOO_MANY_REQUESTS: 'Te veel verzoeken — wacht even en probeer opnieuw.',
    PAYLOAD_TOO_LARGE: 'De handtekening is te groot.',
    VALIDATION_ERROR: 'Controleer de ingevulde gegevens en probeer opnieuw.',
    INVALID_JSON: 'Het verzoek kon niet worden verwerkt — probeer opnieuw.',
    REAUTH_REQUIRED: 'Bevestig opnieuw met uw wachtwoord.',
    DEMO_MODE: 'Deze actie is uitgeschakeld in de demo-omgeving.',
    INTERNAL_ERROR: 'Er ging iets mis op de server — probeer het zo opnieuw.',
    SERVER_ERROR: 'Er ging iets mis op de server — probeer het zo opnieuw.',
};
function apiErrorMessage(json, fallback) {
    const code = json?.error?.code || json?.code;
    if (code && ERROR_CODE_MESSAGES[code]) return ERROR_CODE_MESSAGES[code];
    // Onbekende code: generiek, geen ruwe backendtekst naar de klant.
    if (code) return fallback;
    return json?.error?.message || json?.message || fallback;
}

// ── Chassisnummer (VIN) ────────────────────────────────────────
// Tolerant: voertuig kan op dashboard/profile/factuur/offerte
// meekomen als vin, chassis_number of genest vehicle-object.
function normalizeVin(v) {
    return String(v ?? '').toUpperCase().replace(/[\s-]/g, '');
}
function vinOf(obj) {
    if (!obj || typeof obj !== 'object') return normalizeVin(obj);
    const direct = obj.vin ?? obj.chassis_number ?? obj.chassis ?? obj.vehicle_vin;
    if (direct) return normalizeVin(direct);
    if (obj.vehicle && typeof obj.vehicle === 'object') return vinOf(obj.vehicle);
    return '';
}
function vinHTML(obj) {
    const vin = vinOf(obj);
    if (!vin) return '';
    const args = escHtml(JSON.stringify([vin, { $event: 1 }]));
    return `<span class="gp-portal-vin"><span class="text-xs font-medium text-gray-500 uppercase">VIN</span> `
        + `<code class="gp-portal-vin-code">${escHtml(vin)}</code> `
        + `<button type="button" class="text-xs text-blue-600 hover:text-blue-800 underline" `
        + `data-action-click="portalCopyVin" data-args-click='${args}' `
        + `aria-label="VIN kopiëren: ${escHtml(vin)}">Kopiëren</button></span>`;
}
function vehicleHTML(v) {
    if (!v || typeof v !== 'object') return '';
    const plate = v.license_plate || v.plate || '';
    const name = [v.make, v.model, v.year ? '(' + v.year + ')' : ''].filter(Boolean).join(' ');
    if (!plate && !name && !vinOf(v)) return '';
    return `<div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 border-b border-gray-100 last:border-0">
        ${plate ? `<span class="font-medium text-gray-900">${escHtml(plate)}</span>` : ''}
        ${name ? `<span class="text-sm text-gray-600">${escHtml(name)}</span>` : ''}
        ${vinHTML(v)}
    </div>`;
}
function vehiclesSectionHTML(source) {
    const list = Array.isArray(source?.vehicles) ? source.vehicles
        : (source?.vehicle ? [source.vehicle] : []);
    const rows = list.map(vehicleHTML).filter(Boolean).join('');
    if (!rows) return '';
    return `<div class="bg-white rounded-xl border border-gray-200 p-6 mt-6">
        <h3 class="font-semibold text-gray-900 mb-2">Mijn voertuig(en)</h3>${rows}</div>`;
}
async function portalCopyVin(vin, event) {
    if (event && typeof event.stopPropagation === 'function') event.stopPropagation();
    try {
        await navigator.clipboard.writeText(vin);
        alert('Chassisnummer (VIN) gekopieerd: ' + vin);
    } catch (_) {
        prompt('Chassisnummer (VIN) — kopieer handmatig:', vin);
    }
}
window.portalCopyVin = portalCopyVin;

// ── State ──────────────────────────────────────────────────────
// Niet persistent: klantgegevens en token alleen in sessionStorage
// (weg bij sluiten van de tab/browser), nooit in localStorage.
// Oude localStorage-waarden van eerdere versies worden gewist.
try {
    localStorage.removeItem('portal_customer');
    localStorage.removeItem('portal_token');
} catch (_) {}
function storedCustomer() {
    try { return JSON.parse(sessionStorage.getItem('portal_customer') || 'null'); }
    catch (_) { sessionStorage.removeItem('portal_customer'); return null; }
}

let state = {
    token: sessionStorage.getItem('portal_token') || null,
    customer: storedCustomer(),
    currentPage: 'dashboard',
    authView: 'login',  // 'login' | 'forgot' | 'reset'
    resetToken: null,
    loading: false,
    error: null,
    data: {}
};

// Check URL for reset token
(function() {
    const params = new URLSearchParams(window.location.search);
    const resetToken = params.get('reset');
    if (resetToken) {
        state.authView = 'reset';
        state.resetToken = resetToken;
        // Clean URL
        window.history.replaceState({}, '', window.location.pathname);
    }
})();

// ── API Helper ─────────────────────────────────────────────────
async function api(endpoint, options = {}) {
    const url = `${API_BASE}${endpoint}`;
    const headers = { 'Content-Type': 'application/json' };
    if (state.token) headers['Authorization'] = `Bearer ${state.token}`;

    try {
        const res = await fetch(url, {
            ...options, headers,
            signal: timeoutSignal(),
        });
        const json = await res.json().catch(() => null);

        if (res.status === 401) {
            state.error = 'Uw sessie is verlopen — log opnieuw in.';
            logout();
            return null;
        }

        if (!res.ok || json?.success === false) {
            throw new Error(apiErrorMessage(json, 'Er is een fout opgetreden'));
        }

        return json?.data ?? null;
    } catch (e) {
        state.error = (e?.name === 'TimeoutError' || e?.name === 'AbortError')
            ? 'De server reageert niet — probeer opnieuw.'
            : (e?.message || 'Er is een fout opgetreden');
        // Geen render() hier: dat herbouwde de pagina en wiste bv.
        // een net gezette handtekening of ingevuld formulier.
        // Loaders renderen zelf na afloop; acties tonen state.error.
        return null;
    }
}

// ── Auth ───────────────────────────────────────────────────────
async function login(email, password) {
    if (state.loading) return;
    state.loading = true;
    state.error = null;
    render();

    try {
        const res = await fetch(`${API_BASE}/auth/login`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email, password }),
            signal: timeoutSignal()
        });
        const json = await res.json().catch(() => null);

        if (!res.ok || json?.success === false || !json?.data?.token) {
            state.error = res.status === 401
                ? 'Ongeldige inloggegevens'
                : apiErrorMessage(json, 'Inloggen mislukt');
            state.loading = false;
            render();
            return;
        }

        state.token = json.data.token;
        state.customer = json.data.customer;
        state.currentPage = 'dashboard';
        state.error = null;
        sessionStorage.setItem('portal_token', state.token);
        sessionStorage.setItem('portal_customer', JSON.stringify(state.customer));
    } catch (e) {
        state.error = 'Kan geen verbinding maken met de server';
    }

    state.loading = false;
    render();
    if (state.token) loadDashboard();
}

function logout() {
    // Server-revoke (tolerant: endpoint mag ontbreken); lokaal altijd wissen.
    const tok = state.token;
    if (tok) {
        fetch(`${API_BASE}/auth/logout`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${tok}` },
            body: '{}', keepalive: true, signal: timeoutSignal(),
        }).catch(() => {});
    }
    state.token = null;
    state.customer = null;
    state.data = {};
    state.currentPage = 'dashboard';
    if (state.authView !== 'reset') state.authView = 'login';
    sessionStorage.removeItem('portal_token');
    sessionStorage.removeItem('portal_customer');
    localStorage.removeItem('portal_token');
    localStorage.removeItem('portal_customer');
    render();
}

// ── Forgot Password ───────────────────────────────────────────
async function forgotPassword(email) {
    if (state.loading) return;
    state.loading = true;
    state.error = null;
    render();

    try {
        const res = await fetch(`${API_BASE}/auth/forgot-password`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email }),
            signal: timeoutSignal()
        });
        await res.json().catch(() => null);
        // Altijd dezelfde uitkomst tonen, ook als het adres onbekend is:
        // anders verklapt de foutmelding welke e-mails een account hebben.
        // (Server moet dit ook generiek beantwoorden; zie contractnotitie.)
        state.authView = 'forgot-success';
    } catch (e) {
        state.error = 'Kan geen verbinding maken met de server';
    }

    state.loading = false;
    render();
}

async function resetPassword(token, password, confirmPassword) {
    if (state.loading) return;
    if (password !== confirmPassword) {
        state.error = 'Wachtwoorden komen niet overeen';
        render();
        return;
    }
    if (password.length < 8) {
        state.error = 'Wachtwoord moet minimaal 8 tekens bevatten';
        render();
        return;
    }

    state.loading = true;
    state.error = null;
    render();

    try {
        const res = await fetch(`${API_BASE}/auth/reset-password`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ token, password }),
            signal: timeoutSignal()
        });
        const json = await res.json().catch(() => null);

        if (!res.ok || json?.success === false) {
            state.error = apiErrorMessage(json, 'Er is een fout opgetreden');
        } else {
            state.authView = 'reset-success';
            state.resetToken = null;
        }
    } catch (e) {
        state.error = 'Kan geen verbinding maken met de server';
    }

    state.loading = false;
    render();
}

function showForgotPassword() {
    state.authView = 'forgot';
    state.error = null;
    render();
}

function showLogin() {
    state.authView = 'login';
    state.error = null;
    render();
}

// ── Data Loading ───────────────────────────────────────────────
// Volgnummer per loader-aanroep: een traag antwoord van een vorige
// pagina/detail mag de huidige niet overschrijven (bv. offerte A
// traag, intussen offerte B geopend -> B bleef A tonen).
let _loadSeq = 0;
async function loadDashboard() {
    const seq = ++_loadSeq;
    state.loading = true;
    render();
    const data = await api('/dashboard');
    if (seq !== _loadSeq) return;
    if (data) state.data.dashboard = data;
    state.loading = false;
    render();
}

async function loadInvoices() {
    const seq = ++_loadSeq;
    state.loading = true;
    render();
    const data = await api('/invoices');
    if (seq !== _loadSeq) return;
    if (data) state.data.invoices = data.invoices;
    state.loading = false;
    render();
}

async function loadInvoiceDetail(id) {
    const seq = ++_loadSeq;
    state.loading = true;
    render();
    const data = await api(`/invoices/${encodeURIComponent(id)}`);
    if (seq !== _loadSeq) return;
    if (data) state.data.currentInvoice = data.invoice;
    state.loading = false;
    render();
}

async function loadQuotes() {
    const seq = ++_loadSeq;
    state.loading = true;
    render();
    const data = await api('/quotes');
    if (seq !== _loadSeq) return;
    if (data) state.data.quotes = data.quotes;
    state.loading = false;
    render();
}

async function loadQuoteDetail(id) {
    const seq = ++_loadSeq;
    state.loading = true;
    render();
    const data = await api(`/quotes/${encodeURIComponent(id)}`);
    if (seq !== _loadSeq) return;
    if (data) state.data.currentQuote = data.quote;
    state.loading = false;
    render();
}

async function loadProfile() {
    const seq = ++_loadSeq;
    state.loading = true;
    render();
    const data = await api('/profile');
    if (seq !== _loadSeq) return;
    if (data) state.data.profile = data.profile;
    state.loading = false;
    render();
}

// ── Navigation ─────────────────────────────────────────────────
function navigate(page, param) {
    state.currentPage = page;
    state.error = null;
    state.data.currentInvoice = null;
    state.data.currentQuote = null;

    switch (page) {
        case 'dashboard': loadDashboard(); break;
        case 'invoices': loadInvoices(); break;
        case 'invoice-detail': loadInvoiceDetail(param); break;
        case 'quotes': loadQuotes(); break;
        case 'quote-detail': loadQuoteDetail(param); break;
        case 'profile': loadProfile(); break;
    }
    render();
}

// ═══════════════════════════════════════════════════════════════
// RENDER
// ═══════════════════════════════════════════════════════════════

function render() {
    const app = document.getElementById('app');
    if (!state.token) {
        if (state.authView === 'forgot') {
            app.innerHTML = renderForgotPassword();
        } else if (state.authView === 'forgot-success') {
            app.innerHTML = renderForgotSuccess();
        } else if (state.authView === 'reset') {
            app.innerHTML = renderResetPassword();
        } else if (state.authView === 'reset-success') {
            app.innerHTML = renderResetSuccess();
        } else {
            app.innerHTML = renderLogin();
        }
    } else {
        app.innerHTML = renderApp();
    }
    attachEvents();
}

// ── Login Page ─────────────────────────────────────────────────
function renderLogin() {
    return `
    <div class="min-h-screen flex items-center justify-center bg-gradient-to-br from-blue-50 to-blue-100 px-4">
        <div class="w-full max-w-md">
            <div class="bg-white rounded-2xl shadow-xl p-8">
                <div class="text-center mb-8">
                    <div class="inline-flex items-center justify-center w-16 h-16 bg-blue-600 rounded-xl mb-4">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <h1 class="text-2xl font-bold text-gray-900">Klantenportaal</h1>
                    <p class="text-gray-500 text-sm mt-1">GaragePro</p>
                </div>

                ${state.error ? `<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4 text-sm">${escHtml(state.error)}</div>` : ''}

                <form id="loginForm" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="loginEmail">E-mailadres</label>
                        <input type="email" id="loginEmail" required autocomplete="email"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                            placeholder="uw@email.be">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="loginPassword">Wachtwoord</label>
                        <input type="password" id="loginPassword" required autocomplete="current-password"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                            placeholder="••••••••">
                    </div>
                    <button type="submit" ${state.loading ? 'disabled' : ''}
                        class="w-full py-3 px-4 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition disabled:opacity-50 flex items-center justify-center gap-2">
                        ${state.loading ? '<div class="w-5 h-5 border-2 border-white border-t-transparent rounded-full spinner"></div> Bezig...' : 'Inloggen'}
                    </button>
                </form>

                <div class="mt-6 text-center">
                    <a href="#" data-action-click="showForgotPassword" data-prevent="1" class="text-sm text-blue-600 hover:text-blue-800">Wachtwoord vergeten?</a>
                </div>
                <div class="mt-3 text-center">
                    <a href="../booking.html" class="text-sm text-blue-600 hover:text-blue-800">Online een afspraak boeken</a>
                </div>
            </div>
            <p class="text-center text-gray-400 text-xs mt-6">&copy; ${new Date().getFullYear()} GaragePro — Klantenportaal</p>
        </div>
    </div>`;
}

// ── Forgot Password Page ───────────────────────────────────────
function renderForgotPassword() {
    return `
    <div class="min-h-screen flex items-center justify-center bg-gradient-to-br from-blue-50 to-blue-100 px-4">
        <div class="w-full max-w-md">
            <div class="bg-white rounded-2xl shadow-xl p-8 fade-in">
                <div class="text-center mb-8">
                    <div class="inline-flex items-center justify-center w-16 h-16 bg-amber-500 rounded-xl mb-4">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                        </svg>
                    </div>
                    <h1 class="text-2xl font-bold text-gray-900">Wachtwoord vergeten</h1>
                    <p class="text-gray-500 text-sm mt-1">Vul uw e-mailadres in om een reset-link te ontvangen</p>
                </div>

                ${state.error ? `<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4 text-sm">${escHtml(state.error)}</div>` : ''}

                <form id="forgotForm" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="forgotEmail">E-mailadres</label>
                        <input type="email" id="forgotEmail" required autocomplete="email"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                            placeholder="uw@email.be">
                    </div>
                    <button type="submit" ${state.loading ? 'disabled' : ''}
                        class="w-full py-3 px-4 bg-amber-500 hover:bg-amber-600 text-white font-medium rounded-lg transition disabled:opacity-50 flex items-center justify-center gap-2">
                        ${state.loading ? '<div class="w-5 h-5 border-2 border-white border-t-transparent rounded-full spinner"></div> Bezig...' : 'Reset-link versturen'}
                    </button>
                </form>

                <div class="mt-6 text-center">
                    <a href="#" data-action-click="showLogin" data-prevent="1" class="text-sm text-blue-600 hover:text-blue-800">&larr; Terug naar inloggen</a>
                </div>
            </div>
        </div>
    </div>`;
}

function renderForgotSuccess() {
    return `
    <div class="min-h-screen flex items-center justify-center bg-gradient-to-br from-blue-50 to-blue-100 px-4">
        <div class="w-full max-w-md">
            <div class="bg-white rounded-2xl shadow-xl p-8 fade-in">
                <div class="text-center mb-6">
                    <div class="inline-flex items-center justify-center w-16 h-16 bg-green-500 rounded-xl mb-4">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <h1 class="text-2xl font-bold text-gray-900">E-mail verstuurd!</h1>
                </div>
                <div class="bg-green-50 border border-green-200 text-green-800 px-5 py-4 rounded-lg mb-6 text-sm leading-relaxed">
                    <p class="font-medium mb-2">Controleer uw inbox</p>
                    <p>Als dit e-mailadres bij ons bekend is, ontvangt u binnen enkele minuten een e-mail met een link om uw wachtwoord opnieuw in te stellen.</p>
                    <p class="mt-2 text-green-600">Tip: Controleer ook uw spam/ongewenste e-mail map.</p>
                </div>
                <button data-action-click="showLogin" class="w-full py-3 px-4 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition">
                    Terug naar inloggen
                </button>
            </div>
        </div>
    </div>`;
}

// ── Reset Password Page ───────────────────────────────────────
function renderResetPassword() {
    return `
    <div class="min-h-screen flex items-center justify-center bg-gradient-to-br from-blue-50 to-blue-100 px-4">
        <div class="w-full max-w-md">
            <div class="bg-white rounded-2xl shadow-xl p-8 fade-in">
                <div class="text-center mb-8">
                    <div class="inline-flex items-center justify-center w-16 h-16 bg-blue-600 rounded-xl mb-4">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                    </div>
                    <h1 class="text-2xl font-bold text-gray-900">Nieuw wachtwoord instellen</h1>
                    <p class="text-gray-500 text-sm mt-1">Kies een nieuw wachtwoord (minimaal 8 tekens)</p>
                </div>

                ${state.error ? `<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4 text-sm">${escHtml(state.error)}</div>` : ''}

                <form id="resetForm" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="resetPassword">Nieuw wachtwoord</label>
                        <input type="password" id="resetPassword" required minlength="8" autocomplete="new-password"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                            placeholder="Minimaal 8 tekens">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="resetPasswordConfirm">Wachtwoord bevestigen</label>
                        <input type="password" id="resetPasswordConfirm" required minlength="8" autocomplete="new-password"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                            placeholder="Herhaal wachtwoord">
                    </div>
                    <button type="submit" ${state.loading ? 'disabled' : ''}
                        class="w-full py-3 px-4 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition disabled:opacity-50 flex items-center justify-center gap-2">
                        ${state.loading ? '<div class="w-5 h-5 border-2 border-white border-t-transparent rounded-full spinner"></div> Bezig...' : 'Wachtwoord opslaan'}
                    </button>
                </form>

                <div class="mt-6 text-center">
                    <a href="#" data-action-click="showLogin" data-prevent="1" class="text-sm text-blue-600 hover:text-blue-800">&larr; Terug naar inloggen</a>
                </div>
            </div>
        </div>
    </div>`;
}

function renderResetSuccess() {
    return `
    <div class="min-h-screen flex items-center justify-center bg-gradient-to-br from-blue-50 to-blue-100 px-4">
        <div class="w-full max-w-md">
            <div class="bg-white rounded-2xl shadow-xl p-8 fade-in">
                <div class="text-center mb-6">
                    <div class="inline-flex items-center justify-center w-16 h-16 bg-green-500 rounded-xl mb-4">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <h1 class="text-2xl font-bold text-gray-900">Wachtwoord gewijzigd!</h1>
                </div>
                <div class="bg-green-50 border border-green-200 text-green-800 px-5 py-4 rounded-lg mb-6 text-sm leading-relaxed">
                    <p>Uw wachtwoord is succesvol gewijzigd. U kunt nu inloggen met uw nieuwe wachtwoord.</p>
                </div>
                <button data-action-click="showLogin" class="w-full py-3 px-4 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition">
                    Inloggen
                </button>
            </div>
        </div>
    </div>`;
}

// ── App Layout ─────────────────────────────────────────────────
function renderApp() {
    const customerName = state.customer?.name || 'Klant';
    return `
    <div class="min-h-screen">
        <!-- Header -->
        <header class="bg-white border-b border-gray-200 sticky top-0 z-50">
            <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-blue-600 rounded-lg flex items-center justify-center">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-lg font-semibold text-gray-900">Klantenportaal</h1>
                        <p class="text-xs text-gray-500">GaragePro</p>
                    </div>
                </div>
                <div class="flex items-center gap-4">
                    <span class="text-sm text-gray-600 hidden sm:block">Welkom, <strong>${escHtml(customerName)}</strong></span>
                    <button data-action-click="logout" class="text-sm text-red-600 hover:text-red-800 font-medium">Uitloggen</button>
                </div>
            </div>
        </header>

        <div class="max-w-7xl mx-auto px-4 py-6 flex flex-col lg:flex-row gap-6">
            <!-- Sidebar -->
            <nav class="lg:w-56 flex-shrink-0">
                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                    ${renderNavItem('dashboard', 'Dashboard', '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>')}
                    ${renderNavItem('invoices', 'Facturen', '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>')}
                    ${renderNavItem('quotes', 'Offertes', '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>')}
                    ${renderNavItem('profile', 'Mijn gegevens', '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>')}
                </div>
            </nav>

            <!-- Content -->
            <main class="flex-1 min-w-0">
                ${state.error ? `<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4 text-sm fade-in">${escHtml(state.error)}</div>` : ''}
                ${state.loading ? renderSpinner() : renderPage()}
            </main>
        </div>
    </div>`;
}

function renderNavItem(page, label, svgPath) {
    const active = state.currentPage === page || (page === 'invoices' && state.currentPage === 'invoice-detail') || (page === 'quotes' && state.currentPage === 'quote-detail');
    return `<button data-action-click="navigate" data-args-click='[${escHtml(JSON.stringify(page))}]' class="w-full flex items-center gap-3 px-4 py-3 text-left text-sm transition ${active ? 'bg-blue-50 text-blue-700 font-medium border-l-3 border-blue-600' : 'text-gray-600 hover:bg-gray-50'}">
        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">${svgPath}</svg>
        ${label}
    </button>`;
}

function renderSpinner() {
    return `<div class="flex items-center justify-center py-20"><div class="w-10 h-10 border-4 border-blue-200 border-t-blue-600 rounded-full spinner"></div></div>`;
}

// ── Pages ──────────────────────────────────────────────────────
function renderPage() {
    switch (state.currentPage) {
        case 'dashboard': return renderDashboard();
        case 'invoices': return renderInvoices();
        case 'invoice-detail': return renderInvoiceDetail();
        case 'quotes': return renderQuotes();
        case 'quote-detail': return renderQuoteDetail();
        case 'profile': return renderProfile();
        default: return renderDashboard();
    }
}

function renderDashboard() {
    const d = state.data.dashboard;
    if (!d) return emptyState('Dashboard kon niet geladen worden.', 'dashboard');
    const inv = d.invoices || {};
    const q = d.quotes || {};
    return `<div class="fade-in">
        <h2 class="text-2xl font-bold text-gray-900 mb-6">Dashboard</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
            ${statCard('Facturen', inv.total_invoices || 0, 'bg-blue-50 text-blue-700')}
            ${statCard('Openstaand', '€ ' + fmt(inv.open_amount || 0), 'bg-orange-50 text-orange-700')}
            ${statCard('Offertes', q.total_quotes || 0, 'bg-purple-50 text-purple-700')}
            ${statCard('Te tekenen', q.awaiting_signature || 0, 'bg-red-50 text-red-700')}
        </div>

        ${parseInt(q.awaiting_signature) > 0 ? `
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6">
            <div class="flex items-center gap-3">
                <svg class="w-6 h-6 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                </svg>
                <div>
                    <p class="font-medium text-amber-800">U heeft offertes die wachten op uw handtekening</p>
                    <button data-action-click="navigate" data-args-click='["quotes"]' class="text-sm text-amber-700 underline mt-1">Bekijk offertes →</button>
                </div>
            </div>
        </div>` : ''}

        ${vehiclesSectionHTML(d)}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <h3 class="font-semibold text-gray-900 mb-4">Snelle links</h3>
                <div class="space-y-2">
                    <button data-action-click="navigate" data-args-click='["invoices"]' class="w-full text-left px-4 py-3 rounded-lg bg-gray-50 hover:bg-blue-50 transition text-sm">📄 Facturen bekijken</button>
                    <button data-action-click="navigate" data-args-click='["quotes"]' class="w-full text-left px-4 py-3 rounded-lg bg-gray-50 hover:bg-blue-50 transition text-sm">✍️ Offertes & Handtekeningen</button>
                    <button data-action-click="navigate" data-args-click='["profile"]' class="w-full text-left px-4 py-3 rounded-lg bg-gray-50 hover:bg-blue-50 transition text-sm">👤 Mijn gegevens</button>
                </div>
            </div>
        </div>
    </div>`;
}

function emptyState(message, page) {
    return `<div class="bg-white rounded-xl border border-gray-200 p-8 text-center fade-in">
        <p class="text-gray-600 mb-4">${escHtml(message)}</p>
        <button data-action-click="navigate" data-args-click='[${escHtml(JSON.stringify(page))}]'
            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-medium">Opnieuw proberen</button>
    </div>`;
}

function statCard(label, value, colorClass) {
    return `<div class="bg-white rounded-xl border border-gray-200 p-5">
        <p class="text-sm text-gray-500 mb-1">${label}</p>
        <p class="text-2xl font-bold ${colorClass}">${value}</p>
    </div>`;
}

function renderInvoices() {
    const invoices = state.data.invoices || [];
    return `<div class="fade-in">
        <h2 class="text-2xl font-bold text-gray-900 mb-6">Facturen</h2>
        ${invoices.length === 0 ? '<p class="text-gray-500">Geen facturen beschikbaar.</p>' : `
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nummer</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Datum</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Bedrag</th>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        ${invoices.map(inv => `
                        <tr class="hover:bg-gray-50 transition cursor-pointer" data-action-click="navigate" data-args-click='["invoice-detail",${Number(inv.id)||0}]'>
                            <td class="px-4 py-3 text-sm font-medium text-gray-900">${escHtml(inv.invoice_number)}</td>
                            <td class="px-4 py-3 text-sm text-gray-500">${fmtDate(inv.issue_date)}</td>
                            <td class="px-4 py-3 text-sm text-right font-medium">€ ${fmt(inv.total_amount)}</td>
                            <td class="px-4 py-3 text-center">${statusBadge(inv.payment_status)}</td>
                            <td class="px-4 py-3 text-right"><span class="text-blue-600 text-sm">Bekijk →</span></td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </div>
        </div>`}
    </div>`;
}

function renderInvoiceDetail() {
    const inv = state.data.currentInvoice;
    if (!inv) return emptyState('Factuur niet gevonden of kon niet geladen worden.', 'invoices');
    return `<div class="fade-in">
        <button data-action-click="navigate" data-args-click='["invoices"]' class="text-sm text-blue-600 hover:text-blue-800 mb-4 inline-flex items-center gap-1">← Terug naar facturen</button>
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h2 class="text-xl font-bold text-gray-900">Factuur ${escHtml(inv.invoice_number)}</h2>
                    <p class="text-sm text-gray-500 mt-1">${fmtDate(inv.issue_date)}</p>
                    ${vinOf(inv) ? `<p class="mt-1">${vinHTML(inv)}</p>` : ''}
                </div>
                ${statusBadge(inv.payment_status)}
            </div>

            ${inv.lines && inv.lines.length > 0 ? `
            <table class="min-w-full mb-6">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Omschrijving</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Aantal</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Prijs</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">BTW</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Totaal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    ${inv.lines.map(l => `
                    <tr>
                        <td class="px-4 py-2 text-sm">${escHtml(l.description)}</td>
                        <td class="px-4 py-2 text-sm text-right">${escHtml(l.quantity)}</td>
                        <td class="px-4 py-2 text-sm text-right">€ ${fmt(l.unit_price)}</td>
                        <td class="px-4 py-2 text-sm text-right">${escHtml(l.vat_rate)}%</td>
                        <td class="px-4 py-2 text-sm text-right font-medium">€ ${fmt(l.line_total)}</td>
                    </tr>`).join('')}
                </tbody>
            </table>` : ''}

            <div class="border-t border-gray-200 pt-4 flex justify-end">
                <div class="space-y-1 text-right">
                    <p class="text-sm text-gray-500">Subtotaal: € ${fmt(inv.subtotal)}</p>
                    <p class="text-sm text-gray-500">BTW: € ${fmt(inv.vat_amount)}</p>
                    <p class="text-lg font-bold text-gray-900">Totaal: € ${fmt(inv.total_amount)}</p>
                </div>
            </div>

            ${inv.notes ? `<div class="mt-4 p-3 bg-gray-50 rounded-lg text-sm text-gray-600">${escHtml(inv.notes)}</div>` : ''}
        </div>
    </div>`;
}

function renderQuotes() {
    const quotes = state.data.quotes || [];
    return `<div class="fade-in">
        <h2 class="text-2xl font-bold text-gray-900 mb-6">Offertes</h2>
        ${quotes.length === 0 ? '<p class="text-gray-500">Geen offertes beschikbaar.</p>' : `
        <div class="space-y-4">
            ${quotes.map(q => `
            <div class="bg-white rounded-xl border border-gray-200 p-5 hover:shadow-md transition cursor-pointer" data-action-click="navigate" data-args-click='["quote-detail",${Number(q.id)||0}]'>
                <div class="flex justify-between items-center">
                    <div>
                        <p class="font-medium text-gray-900">${escHtml(q.invoice_number)}</p>
                        <p class="text-sm text-gray-500">${fmtDate(q.issue_date)}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-lg font-bold text-gray-900">€ ${fmt(q.total_amount)}</p>
                        ${q.signature_received_at
                            ? '<span class="inline-flex items-center gap-1 text-xs bg-green-100 text-green-800 px-2 py-1 rounded-full">✅ Getekend</span>'
                            : q.signature_requested
                                ? '<span class="inline-flex items-center gap-1 text-xs bg-amber-100 text-amber-800 px-2 py-1 rounded-full animate-pulse">✍️ Handtekening gevraagd</span>'
                                : '<span class="inline-flex items-center gap-1 text-xs bg-gray-100 text-gray-600 px-2 py-1 rounded-full">Offerte</span>'
                        }
                    </div>
                </div>
            </div>`).join('')}
        </div>`}
    </div>`;
}

function renderQuoteDetail() {
    const q = state.data.currentQuote;
    if (!q) return emptyState('Offerte niet gevonden of kon niet geladen worden.', 'quotes');

    const needsSignature = q.signature_requested && !q.signature_received_at;
    const isSigned = !!q.signature?.signed_at;

    return `<div class="fade-in">
        <button data-action-click="navigate" data-args-click='["quotes"]' class="text-sm text-blue-600 hover:text-blue-800 mb-4 inline-flex items-center gap-1">← Terug naar offertes</button>

        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h2 class="text-xl font-bold text-gray-900">Offerte ${escHtml(q.invoice_number)}</h2>
                    <p class="text-sm text-gray-500 mt-1">${fmtDate(q.issue_date)}</p>
                    ${vinOf(q) ? `<p class="mt-1">${vinHTML(q)}</p>` : ''}
                </div>
                ${isSigned
                    ? '<span class="inline-flex items-center gap-1 bg-green-100 text-green-800 px-3 py-1 rounded-full text-sm font-medium">✅ Ondertekend</span>'
                    : needsSignature
                        ? '<span class="inline-flex items-center gap-1 bg-amber-100 text-amber-800 px-3 py-1 rounded-full text-sm font-medium">✍️ Handtekening gevraagd</span>'
                        : ''
                }
            </div>

            ${q.lines && q.lines.length > 0 ? `
            <table class="min-w-full mb-6">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Omschrijving</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Aantal</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Prijs</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">BTW</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Totaal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    ${q.lines.map(l => `
                    <tr>
                        <td class="px-4 py-2 text-sm">${escHtml(l.description)}</td>
                        <td class="px-4 py-2 text-sm text-right">${escHtml(l.quantity)}</td>
                        <td class="px-4 py-2 text-sm text-right">€ ${fmt(l.unit_price)}</td>
                        <td class="px-4 py-2 text-sm text-right">${escHtml(l.vat_rate)}%</td>
                        <td class="px-4 py-2 text-sm text-right font-medium">€ ${fmt(l.line_total)}</td>
                    </tr>`).join('')}
                </tbody>
            </table>` : ''}

            <div class="border-t border-gray-200 pt-4 flex justify-end">
                <div class="space-y-1 text-right">
                    <p class="text-sm text-gray-500">Subtotaal: € ${fmt(q.subtotal)}</p>
                    <p class="text-sm text-gray-500">BTW: € ${fmt(q.vat_amount)}</p>
                    <p class="text-lg font-bold text-gray-900">Totaal: € ${fmt(q.total_amount)}</p>
                </div>
            </div>

            ${q.notes ? `<div class="mt-4 p-3 bg-gray-50 rounded-lg text-sm text-gray-600">${escHtml(q.notes)}</div>` : ''}
        </div>

        ${isSigned ? `
        <div class="bg-green-50 border border-green-200 rounded-xl p-6">
            <h3 class="font-semibold text-green-800 mb-2">✅ Deze offerte is ondertekend</h3>
            <p class="text-sm text-green-700">Ondertekend door: <strong>${escHtml(q.signature.signer_name)}</strong></p>
            <p class="text-sm text-green-700">Op: <strong>${fmtDateTime(q.signature.signed_at)}</strong></p>
        </div>` : ''}

        ${needsSignature && !isSigned ? `
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-6" id="signatureSection">
            <h3 class="text-lg font-semibold text-amber-800 mb-4">✍️ Offerte ondertekenen</h3>
            <p class="text-sm text-gray-600 mb-4">Door deze offerte te ondertekenen gaat u akkoord met de bovenstaande werkzaamheden en prijzen. Uw digitale handtekening is juridisch bindend.</p>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="signerName">Uw volledige naam</label>
                <input type="text" id="signerName" required
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Volledige naam">
            </div>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Uw handtekening</label>
                <div class="border-2 border-dashed border-gray-300 rounded-lg bg-white p-1">
                    <canvas id="signatureCanvas" width="600" height="200" class="signature-pad w-full rounded" role="img" aria-label="Handtekeningveld — teken met muis of vinger"></canvas>
                </div>
                <div class="flex justify-between mt-2">
                    <p class="text-xs text-gray-400">Teken met uw muis of vinger</p>
                    <button data-action-click="clearSignature" class="text-xs text-red-600 hover:text-red-800">Wissen</button>
                </div>
            </div>

            <div class="flex items-start gap-2 mb-4">
                <input type="checkbox" id="agreeTerms" class="mt-1">
                <label for="agreeTerms" class="text-sm text-gray-600">Ik ga akkoord met de werkzaamheden en prijzen zoals vermeld in deze offerte.</label>
            </div>

            <button id="submitSignature" data-action-click="submitSignature" data-args-click='[${Number(q.id)||0}]'
                class="w-full py-3 px-4 bg-green-600 hover:bg-green-700 text-white font-medium rounded-lg transition flex items-center justify-center gap-2 disabled:opacity-50" disabled>
                ✅ Offerte ondertekenen
            </button>
        </div>` : ''}
    </div>`;
}

function renderProfile() {
    const p = state.data.profile;
    if (!p) return emptyState('Uw gegevens konden niet geladen worden.', 'profile');
    return `<div class="fade-in">
        <h2 class="text-2xl font-bold text-gray-900 mb-6">Mijn gegevens</h2>
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                ${profileField('Naam', [p.first_name, p.name].filter(Boolean).join(' '))}
                ${p.company_name ? profileField('Bedrijf', p.company_name) : ''}
                ${profileField('E-mail', p.email)}
                ${profileField('Telefoon', p.phone)}
                ${profileField('Adres', [p.address, p.postal_code, p.city].filter(Boolean).join(', '))}
                ${p.vat_number ? profileField('BTW-nummer', p.vat_number) : ''}
                ${profileField('Portaal e-mail', p.portal_email)}
                ${profileField('Laatste login', p.last_login ? fmtDateTime(p.last_login) : 'Nooit')}
            </div>
        </div>

        ${vehiclesSectionHTML(p)}
        <div class="bg-white rounded-xl border border-gray-200 p-6 mt-6">
            <h3 class="font-semibold text-gray-900 mb-4">Wachtwoord wijzigen</h3>
            <form id="changePasswordForm" class="space-y-4 max-w-md">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="currentPassword">Huidig wachtwoord</label>
                    <input type="password" id="currentPassword" required autocomplete="current-password" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="newPassword">Nieuw wachtwoord</label>
                    <input type="password" id="newPassword" required minlength="8" autocomplete="new-password" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-medium">Opslaan</button>
            </form>
        </div>
    </div>`;
}

function profileField(label, value) {
    return `<div>
        <p class="text-xs text-gray-500 uppercase tracking-wide">${label}</p>
        <p class="text-sm font-medium text-gray-900 mt-1">${escHtml(value || '-')}</p>
    </div>`;
}

// ── Helpers ─────────────────────────────────────────────────────
function escHtml(str) {
    // Ook quotes escapen (zoals esc() in de beheer-UI), zodat de
    // uitkomst veilig is in attributen én tekst.
    return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
function fmt(n) { const v = parseFloat(n); return (Number.isNaN(v) ? 0 : v).toFixed(2).replace('.', ','); }
function fmtDate(d) {
    if (!d) return '-';
    const m = String(d).match(/^(\d{4})-(\d{2})-(\d{2})/);
    // Alleen numerieke datumdelen ongescaped; al het andere escapen
    // (fmtDate-output gaat via innerHTML).
    return m ? `${m[3]}/${m[2]}/${m[1]}` : escHtml(String(d).slice(0, 10));
}
function fmtDateTime(d) {
    if (!d) return '-';
    const dt = new Date(d);
    return Number.isNaN(dt.getTime())
        ? escHtml(String(d).slice(0, 19))
        : escHtml(dt.toLocaleString('nl-BE'));
}

function statusBadge(status) {
    const map = {
        'concept': 'bg-gray-100 text-gray-700',
        'verstuurd': 'bg-blue-100 text-blue-700',
        'betaald': 'bg-green-100 text-green-700',
        'vervallen': 'bg-red-100 text-red-700'
    };
    const labels = { 'concept': 'Concept', 'verstuurd': 'Verstuurd', 'betaald': 'Betaald', 'vervallen': 'Vervallen' };
    return `<span class="inline-flex text-xs font-medium px-2.5 py-0.5 rounded-full ${map[status] || 'bg-gray-100 text-gray-700'}">${escHtml(labels[status] || status || '-')}</span>`;
}

// ═══════════════════════════════════════════════════════════════
// SIGNATURE PAD
// ═══════════════════════════════════════════════════════════════
let sigCanvas, sigCtx, isDrawing = false;

function initSignaturePad() {
    sigCanvas = document.getElementById('signatureCanvas');
    if (!sigCanvas) return;

    sigCtx = sigCanvas.getContext('2d');

    // Scale for high DPI
    const rect = sigCanvas.getBoundingClientRect();
    sigCanvas.width = rect.width * 2;
    sigCanvas.height = rect.height * 2;
    sigCtx.scale(2, 2);
    sigCtx.strokeStyle = '#1e3a5f';
    sigCtx.lineWidth = 2.5;
    sigCtx.lineCap = 'round';
    sigCtx.lineJoin = 'round';

    // Mouse events
    sigCanvas.addEventListener('mousedown', startDraw);
    sigCanvas.addEventListener('mousemove', draw);
    sigCanvas.addEventListener('mouseup', stopDraw);
    sigCanvas.addEventListener('mouseleave', stopDraw);

    // Touch events
    sigCanvas.addEventListener('touchstart', e => { e.preventDefault(); startDraw(getTouchPos(e)); });
    sigCanvas.addEventListener('touchmove', e => { e.preventDefault(); draw(getTouchPos(e)); });
    sigCanvas.addEventListener('touchend', stopDraw);
}

function getTouchPos(e) {
    const rect = sigCanvas.getBoundingClientRect();
    return { offsetX: e.touches[0].clientX - rect.left, offsetY: e.touches[0].clientY - rect.top };
}

function startDraw(e) { isDrawing = true; sigCtx.beginPath(); sigCtx.moveTo(e.offsetX, e.offsetY); updateSignButton(); }
function draw(e) { if (!isDrawing) return; sigCtx.lineTo(e.offsetX, e.offsetY); sigCtx.stroke(); }
function stopDraw() { isDrawing = false; updateSignButton(); }

function clearSignature() {
    if (!sigCtx) return;
    sigCtx.clearRect(0, 0, sigCanvas.width, sigCanvas.height);
    updateSignButton();
}

function updateSignButton() {
    const btn = document.getElementById('submitSignature');
    const name = document.getElementById('signerName');
    const agree = document.getElementById('agreeTerms');
    if (btn && name && agree) {
        btn.disabled = !(name.value.trim() && agree.checked && hasSignature());
    }
}

function hasSignature() {
    if (!sigCanvas) return false;
    const data = sigCtx.getImageData(0, 0, sigCanvas.width, sigCanvas.height).data;
    for (let i = 3; i < data.length; i += 4) { if (data[i] > 0) return true; }
    return false;
}

async function submitSignature(quoteId) {
    const signerName = document.getElementById('signerName').value.trim();
    const agree = document.getElementById('agreeTerms').checked;

    if (!signerName || !agree || !hasSignature()) {
        alert('Vul uw naam in, teken uw handtekening en ga akkoord met de voorwaarden.');
        return;
    }

    const signatureData = sigCanvas.toDataURL('image/png');

    const btn = document.getElementById('submitSignature');
    btn.disabled = true;
    btn.innerHTML = '<div class="w-5 h-5 border-2 border-white border-t-transparent rounded-full spinner"></div> Bezig...';

    const data = await api(`/quotes/${encodeURIComponent(quoteId)}/sign`, {
        method: 'POST',
        body: JSON.stringify({ signature_data: signatureData, signer_name: signerName })
    });

    if (data) {
        alert('✅ Offerte succesvol ondertekend! Dank u voor uw goedkeuring.');
        navigate('quote-detail', quoteId);
    } else {
        // Handtekening blijft staan (api() rendert niet meer opnieuw):
        // alleen de knop vrijgeven zodat opnieuw proberen kan.
        if (state.error) alert(state.error);
        const btn2 = document.getElementById('submitSignature') || btn;
        btn2.disabled = false;
        btn2.innerHTML = '✅ Offerte ondertekenen';
    }
}

// ── Event Bindings ─────────────────────────────────────────────
function attachEvents() {
    // Login form
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.onsubmit = e => {
            e.preventDefault();
            login(document.getElementById('loginEmail').value, document.getElementById('loginPassword').value);
        };
    }

    // Forgot password form
    const forgotForm = document.getElementById('forgotForm');
    if (forgotForm) {
        forgotForm.onsubmit = e => {
            e.preventDefault();
            forgotPassword(document.getElementById('forgotEmail').value);
        };
    }

    // Reset password form
    const resetForm = document.getElementById('resetForm');
    if (resetForm) {
        resetForm.onsubmit = e => {
            e.preventDefault();
            resetPassword(
                state.resetToken,
                document.getElementById('resetPassword').value,
                document.getElementById('resetPasswordConfirm').value
            );
        };
    }

    // Signature pad
    setTimeout(initSignaturePad, 100);

    // Signature form controls
    const signerName = document.getElementById('signerName');
    const agreeTerms = document.getElementById('agreeTerms');
    if (signerName) signerName.oninput = updateSignButton;
    if (agreeTerms) agreeTerms.onchange = updateSignButton;

    // Change password form
    const pwForm = document.getElementById('changePasswordForm');
    if (pwForm) {
        pwForm.onsubmit = async e => {
            e.preventDefault();
            const btn = pwForm.querySelector('button[type="submit"]');
            if (btn?.disabled) return;
            const newPw = document.getElementById('newPassword').value;
            if (newPw.length < 8) {
                state.error = 'Nieuw wachtwoord moet minimaal 8 tekens bevatten.';
                render();
                return;
            }
            if (btn) { btn.disabled = true; btn.textContent = 'Bezig...'; }
            const data = await api('/change-password', {
                method: 'POST',
                body: JSON.stringify({
                    current_password: document.getElementById('currentPassword').value,
                    new_password: document.getElementById('newPassword').value
                })
            });
            if (!data && state.error) alert(state.error);
            if (data) {
                alert('Wachtwoord succesvol gewijzigd.');
                const cur = document.getElementById('currentPassword');
                const nw = document.getElementById('newPassword');
                if (cur) cur.value = '';
                if (nw) nw.value = '';
            }
            const btn2 = document.querySelector('#changePasswordForm button[type="submit"]');
            if (btn2) { btn2.disabled = false; btn2.textContent = 'Opslaan'; }
        };
    }
}

// ── Init ───────────────────────────────────────────────────────
render();
if (state.token) loadDashboard();
