/**
 * GaragePro — QR-rendering (EPC-betaal-QR, 2FA otpauth-QR)
 *
 * Gebruikt de lokaal gevendorte qrcode-generator 1.4.4
 * (Kazuhiko Arase, MIT; js/vendor/qrcode-1.4.4.js incl. UTF8-addon),
 * lazy geladen zoals Chart.js zodat CSP script-src 'self' blijft en
 * het loginscherm er niet op wacht. Rendert naar <canvas> met
 * quiet zone; geen externe dienst, de payload verlaat de browser niet.
 *
 * @module qr
 */

let _qrPromise = null;

function vendorUrl() {
  // Werkt vanuit /app/ (index) én /app/payment.html / booking.html:
  // relatief t.o.v. dit modulebestand, niet t.o.v. de pagina-URL.
  return new URL('./vendor/qrcode-1.4.4.js', import.meta.url).href;
}

export function loadQrLib() {
  if (typeof window.qrcode !== 'undefined') return Promise.resolve(true);
  if (!_qrPromise) {
    _qrPromise = new Promise(resolve => {
      const s = document.createElement('script');
      s.src = vendorUrl();
      s.integrity = 'sha384-3fQtfWqGhzW0eqERszZG/5bGn/H3MvCAcu1yXpeZu1FTkMNutwx4LDSsuH0gwSEc';
      s.onload = () => resolve(typeof window.qrcode !== 'undefined');
      s.onerror = () => { _qrPromise = null; resolve(false); };
      document.head.appendChild(s);
    });
  }
  return _qrPromise;
}

/**
 * Teken een QR-code voor `text` op een canvas. Retourneert true bij
 * succes; false als de lib niet laadde of de tekst te lang is —
 * callers tonen dan de tekstuele fallback (OGM/secret), nooit een
 * kapotte afbeelding.
 */
export async function renderQr(canvas, text, { size = 220 } = {}) {
  if (!canvas || !text) return false;
  if (!(await loadQrLib())) return false;
  try {
    const qrcode = window.qrcode;
    if (qrcode.stringToBytesFuncs?.['UTF-8']) {
      qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
    }
    // typeNumber 0 = kleinste versie die past (auto); 'M' = ~15%
    // foutcorrectie, ruim voldoende voor scherm-scan.
    const qr = qrcode(0, 'M');
    qr.addData(String(text));
    qr.make();
    const count = qr.getModuleCount();
    const quiet = 4; // verplichte quiet zone (modules)
    const total = count + quiet * 2;
    const scale = Math.max(2, Math.floor(size / total));
    const px = total * scale;
    canvas.width = px;
    canvas.height = px;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, px, px);
    ctx.fillStyle = '#000000';
    for (let row = 0; row < count; row++) {
      for (let col = 0; col < count; col++) {
        if (qr.isDark(row, col)) {
          ctx.fillRect((col + quiet) * scale, (row + quiet) * scale, scale, scale);
        }
      }
    }
    canvas.dataset.qrModules = String(count);
    return true;
  } catch (_) {
    return false;
  }
}
