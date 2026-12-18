/**
 * Event delegation voor data-action-* attributen.
 *
 * Vervangt inline on*-handlers (data-action-click="fn" data-args-click='[1]') zodat de CSP geen
 * script-src 'unsafe-inline' meer nodig heeft:
 *
 *   <button data-action-click="openWO" data-args-click="[42]">…</button>
 *   <select data-action-change="filterWOStatus" data-args-change='[{"$value":1}]'>
 *
 * Argumenten zijn JSON; speciale objecten worden vervangen:
 *   {"$this":1}    → het element zelf
 *   {"$event":1}   → het event
 *   {"$value":1}   → element.value
 *   {"$checked":1} → element.checked
 *
 * De actie is een window-global (zoals de oude inline handlers) of een
 * ingebouwde/geregistreerde actie (naam begint met __). Bubbling wordt
 * nagebootst: acties op voorouders vuren ook, tenzij een actie
 * __stop uitvoert. data-prevent="1" doet preventDefault (oude
 * "return false"); submit-acties doen dat altijd.
 */

const registry = new Map();

// Allowlist van acties die via data-action-* aangeroepen mogen worden.
// Zonder deze lijst is elk window-global bereikbaar vanuit een
// data-attribuut (bv. de actie "eval" met args), wat een
// CSP-bypass gadget is zodra ergens HTML-injectie mogelijk is.
// Nieuwe knop met nieuwe actie? Voeg de naam hier toe (gesorteerd).
// Geregistreerde acties (registerAction, namen met __) mogen altijd.
const ALLOWED_ACTIONS = new Set([
  '__backdropClose', '__blurHide', '__focusScroll', '__hide', '__hoverStyle', '__print',
  '__removeReadonly', '__searchNav', '__seq', '__setValue', '__showEl', '__stop', '__uppercase',
  'bestelOnderdelenFromWO', 'brugChangeStatus', 'brugFilterWO', 'brugGoS0', 'brugGoS1', 'brugGoS2',
  'brugPause', 'brugSelectBrug', 'brugSelectEmp', 'brugSelectWO', 'brugStart', 'brugStop',
  'clearSignature', 'closeModal', 'connectGoogle', 'createInvoiceFromWO', 'deletePlanItem',
  'doLogin', 'doLogout', 'downloadBackup', 'downloadFactuurPdf', 'exportKasboekCODA',
  'exportRegisterCSV', 'exportTijdCSV', 'filterBestellingen', 'filterFacturen', 'filterKlanten',
  'filterLeveranciers', 'filterVoertuigen', 'filterVoertuigenBrandstof', 'filterVoorraad',
  'filterVoorraadVin', 'filterWO', 'filterWOStatus', 'globalSearch', 'logout', 'markUitEigenVoorraad', 'navigate',
  'nfactCalcTotal', 'nieuweOntvangst', 'nklToggleType', 'nwoLoadVoertuigen', 'nwoVehicleChange', 'openBestelling',
  'openCarHotelSpot', 'openCarpassSettings', 'openCodaSettings', 'openDivSettings',
  'openEditGebruiker', 'openEditKlant', 'openEditLeverancier', 'openFactuurDetail',
  'openNewAfspraak', 'openNewArtikel', 'openNewBestelling', 'openNewCarHotel', 'openNewContract',
  'openNewFactuur', 'openNewGebruiker', 'openNewKlant', 'openNewLeverancier', 'openNewMedewerker',
  'openNewReservering', 'openNewTijdregistratie', 'openNewVlootvoertuig', 'openNewVoertuig',
  'openNewWO', 'openPeppolSettings', 'openPersDetail', 'openPlanDetail', 'openSepaySettings',
  'openWO', 'planWeekOffset', 'receiveBestelling', 'registerFromWO', 'loadOnlineBookings', 'updateOnlineBooking', 'renderInstBooking', 'renderInstEmail', 'renderInstFacturatie', 'renderInstProfiel',
  'saveCarpassSettings', 'saveCodaSettings', 'saveDivSettings', 'saveGebruiker',
  'saveInstBooking', 'saveInstFacturatie', 'saveInstProfiel', 'saveKasboekEntry', 'saveKlant', 'saveNewAfspraak',
  'saveNewArtikel', 'saveNewBestelling', 'saveNewCarHotel', 'saveNewContract', 'saveNewFactuur',
  'saveNewLeverancier', 'saveNewMedewerker', 'saveNewReservering', 'saveNewTijdregistratie',
  'saveNewVlootvoertuig', 'saveNewVoertuig', 'saveNewWO', 'saveOntvangst', 'savePeppolSettings',
  'savePlanEdit', 'saveSepaySettings', 'saveWoLijn', 'sendFactuurEmail', 'sendInstTestEmail',
  'carpassRetry', 'carpassSave', 'copyText', 'createCreditnota', 'downloadPeppolUBL',
  'exportFacturenArchief', 'exportRegisterServer', 'gdprAnonimiseerKlant', 'gdprExportKlant',
  'importPeppolUBL', 'inspectieGoedkeuring', 'planFilterBrug', 'planFilterEmp', 'planGroupEmp',
  'plateIntakeAfspraak', 'plateIntakeInput', 'plateIntakeNewVehicle', 'plateIntakeSearch',
  'plateIntakeWO', 'portalCopyVin', 'sendPeppolFactuur', 'validatePeppolFactuur', 'vinInput', 'vinIntakeInput', 'wlStandaardTerm',
  'woAutoKlaar', 'woBetaallinkKopieer',
  'cancelTwoFactor', 'checkPeppolLookup', 'copyPaymentLink', 'doLoginTwoFactor',
  'generatePaymentLink', 'gpSetLanguage', 'renderInstBeveiliging', 'revokePaymentLink',
  'show', 'showForgotPassword', 'showInstTab', 'showKlant', 'showKlantTab', 'showLeverancier',
  'showLogin', 'submitSignature', 'swPause', 'swStart', 'swStop', 'testIntegration',
  'toggleVCStatus', 'toggleWOView', 'toggleWoLineForm', 'triggerAutomation', 'twoFactorCopyRecovery',
  'twoFactorCopySecret', 'twoFactorDisable', 'twoFactorDownloadRecovery', 'twoFactorEnable',
  'twoFactorRecoveryDone', 'twoFactorRecoverySaved', 'twoFactorSetup', 'updateBestStatus',
  'updateFactuurStatus', 'updateWOStatus', 'vtOpenDetail', 'wlStockInput', 'wlTypeChange'
]);

export function registerAction(name, fn) {
  registry.set(name, fn);
}

function resolveArg(arg, el, event) {
  if (arg && typeof arg === 'object' && !Array.isArray(arg)) {
    if (arg.$this) return el;
    if (arg.$event) return event;
    if (arg.$value) return el.value;
    if (arg.$checked) return el.checked;
  }
  return arg;
}

function runAction(name, args, el, event) {
  if (!registry.has(name) && !ALLOWED_ACTIONS.has(name)) {
    console.error(`[actions] Actie niet toegestaan: ${name}`);
    return;
  }
  if (!Array.isArray(args)) {
    console.error(`[actions] Args geen array voor ${name}`);
    return;
  }
  const resolved = args.map(a => resolveArg(a, el, event));
  const fn = registry.get(name) || window[name];
  if (typeof fn !== 'function') {
    console.error(`[actions] Onbekende actie: ${name}`);
    return;
  }
  fn.apply(el, resolved);
}

// Ingebouwde acties voor de oude niet-aanroep inline handlers.
registerAction('__seq', function (steps) {
  if (!Array.isArray(steps)) return;
  for (const step of steps) {
    if (!Array.isArray(step) || typeof step[0] !== 'string') continue;
    const [name, ...args] = step;
    runAction(name, name === '__stop' ? [window.event] : args, this, window.event);
    if (window.event && window.event.cancelBubble) break;
  }
});
registerAction('__stop', (event) => { if (event) event.stopPropagation(); });
registerAction('__hide', (id) => {
  const el = document.getElementById(id);
  if (el) el.style.display = 'none';
});
registerAction('__showEl', (id) => {
  const el = document.getElementById(id);
  if (el) el.style.display = 'block';
});
registerAction('__focusScroll', (id) => {
  const el = document.getElementById(id);
  if (el) { el.focus(); el.scrollIntoView({ behavior: 'smooth' }); }
});
registerAction('__print', () => window.print());
registerAction('__hoverStyle', function (background, borderColor) {
  if (background !== null && background !== undefined) this.style.background = background;
  if (borderColor !== null && borderColor !== undefined) this.style.borderColor = borderColor;
});
registerAction('__uppercase', function () { this.value = this.value.toUpperCase(); });
registerAction('__removeReadonly', function () { this.removeAttribute('readonly'); });
registerAction('__blurHide', (id, delay) => {
  setTimeout(() => {
    const el = document.getElementById(id);
    if (el) el.style.display = 'none';
  }, delay || 200);
});
registerAction('__backdropClose', function (id) {
  if (window.event && window.event.target === this) window.closeModal(id);
});
registerAction('__setValue', (id, value) => {
  const el = document.getElementById(id);
  if (el) el.value = value;
});

const EVENTS = ['click', 'change', 'submit', 'input', 'focus', 'blur',
  'mouseover', 'mouseout', 'mousedown'];

for (const type of EVENTS) {
  document.addEventListener(type, (event) => {
    window.event = event;
    let el = event.target;
    while (el && el !== document) {
      const name = el.dataset ? el.dataset[`action${type[0].toUpperCase()}${type.slice(1)}`] : null;
      if (name) {
        if (type === 'submit' || el.dataset.prevent === '1') event.preventDefault();
        let args = [];
        const raw = el.dataset[`args${type[0].toUpperCase()}${type.slice(1)}`];
        if (raw) {
          try { args = JSON.parse(raw); } catch (e) {
            // Niet alsnog uitvoeren met lege args: een actie als
            // deletePlanItem(undefined) of save*(undefined) is erger
            // dan een knop die zichtbaar niets doet + console-fout.
            console.error(`[actions] Ongeldige args voor ${name}: ${raw}`, e);
            el = el.parentElement;
            continue;
          }
        }
        runAction(name, args, el, event);
        if (event.cancelBubble) break;
      }
      el = el.parentElement;
    }
  }, type === 'focus' || type === 'blur');
}
