# Security decisions

Living record of the deliberate security trade-offs in GaragePro.
The audits themselves live in `SECURITY_AUDIT.md` (root) and
`docs/SECURITY_AUDIT_PHASE2.md`; this file records the decisions
that remain true after those audits.

## Token storage: localStorage (accepted trade-off)

The SPA keeps the access token (1 hour) and the rotating refresh
token in `localStorage` (`auth_token` / `refresh_token`). The
customer portal keeps its token and customer profile only in
`sessionStorage` (gone when the tab/browser closes; older
`localStorage` copies are wiped on load). Keeping the staff access
token only in memory was evaluated and rejected for now: a reload
would lose the session unless the refresh token stays readable
from JS anyway, so it would not remove the XSS-exfiltration risk
while breaking reload/multi-tab behaviour. This is a conscious
choice, not an oversight:

- The frontend is a static vanilla-JS SPA served from the same
  origin as the API; there is no server-side session layer to hang
  an `HttpOnly` cookie on without adding CSRF machinery.
- The XSS surface that would make localStorage dangerous is kept
  small on purpose: strict CSP (`script-src 'self'; style-src
  'self'`, no `unsafe-inline`, no CDN — Chart.js/Tailwind vendored),
  systematic output escaping, and an action allowlist for
  `data-action-*` handlers.
- Refresh tokens rotate on every use with reuse detection: a stolen
  refresh token that is replayed after the legitimate client
  refreshed revokes the whole token family. Password/role/active
  changes revoke all refresh tokens for that user.
- Rate limiting on login/refresh/2FA/portal is fail-closed: if the
  limiter's storage is unavailable, auth refuses instead of allowing
  unbounded brute force.

Revisit if a server-rendered session or a BFF layer is ever added;
until then, do not "fix" this by moving tokens to cookies without
also adding CSRF protection.

## Public payment links: token in the fragment

Payment links are `/betaal#token=…`. The fragment is never sent to
the server, so the token stays out of access logs, proxies and
`Referer` headers. The payment page still accepts the older query
and path forms so previously sent links keep working. The public
payment endpoint returns only what is needed to pay (amount,
structured communication, EPC payload, company name) — no customer
PII — and links can be revoked; a fully paid invoice reports
`amount_due: 0`.

## Demo mode (`DEMO_MODE`)

The public demo login is known, so the demo stack runs with
`DEMO_MODE=true` (`docker-compose.demo.yml`). Enforcement is
server-side in the router: sensitive mutations return `403` with
code `DEMO_MODE` regardless of what the UI shows — user management,
2FA changes, backup/restore (including the GET export), migrations,
credential/IBAN settings and outgoing mail. The normal garage flow
(customers, work orders, invoices, planning, …) stays fully
playable, and the demo database resets daily. The frontend shows a
demo banner and disables irreversible actions, driven by
`demo_mode: bool` on `GET /auth/me` / `GET /health/ping` (and
settings), but that is presentation only.

Never enable `DEMO_MODE` on a real deployment, and never run the
public demo without it.

## Retention

One explicit map (`AutomationService::RETENTION`) drives cleanup;
audit trails are deliberately exempt from the generic 12-month
log cleanup:

| Data | Retention |
|---|---|
| Garage-register audit, Peppol log, invoice e-mails | 120 months (10 years, Belgian accounting/archive duty) |
| Security audit log | 24 months |
| Notifications log, portal log, backup log | 12 months |

Issued invoices are immutable and carry a 10-year archive export
(`retain_until`, hash, `issued_at`). GDPR erasure anonymises the
customer while keeping the legally required invoice/register chain
intact.

## Headers

Apache (`docker/000-default.conf`) and PHP both set framing
protection (`X-Frame-Options: DENY` and CSP
`frame-ancestors 'none'` — nothing should ever frame the app).
The SPA CSP also sets `object-src 'none'`, `worker-src 'none'`,
`base-uri 'none'` and `media-src 'none'`; `Permissions-Policy`
disables geolocation, microphone, camera, payment, USB, Bluetooth,
MIDI and motion sensors in both layers (kept identical, guarded by
`SecurityHardeningTest`).

## Secrets

No secrets in the repo: gitleaks runs in CI over the full history,
`.env*` is gitignored except `.env.example` (demo values only), and
the demo stack generates its own secrets. Composer dependencies are
audited in CI (`composer audit`) and CI actions are pinned to full
commit SHAs with least-privilege `permissions: contents: read`.
