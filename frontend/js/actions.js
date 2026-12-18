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
  for (const [name, ...args] of steps) {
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
            console.error(`[actions] Ongeldige args voor ${name}: ${raw}`, e);
          }
        }
        runAction(name, args, el, event);
        if (event.cancelBubble) break;
      }
      el = el.parentElement;
    }
  }, type === 'focus' || type === 'blur');
}
