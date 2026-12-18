# GaragePro Phase 2 — Production Hardening + Feature Enhancement + Launch

> **⚠️ CONTEXT:** Dit plan betreft de WordPress plugin (`garage-system`). Standalone is uitgeschakeld.

> **Solo + AI Development** — Patrick + Copilot workflow
> **Timeline:** 4 weken (3 maart – 28 maart 2026)
> **Baseline:** 16/16 pagina's operationeel, 100 tests passing, 390KB bundle deployed

---

## EXECUTIVE SUMMARY

### Huidige Staat (23 feb 2026)

```
✅ COMPLEET:
- 16 admin pagina's (Dashboard → Settings)
- 44 React componenten (DataTable, FormBuilder, TimeTracker, etc.)
- 100 tests (7 suites, all passing)
- 390 KB bundle (112 KB gzip) deployed to production
- WordPress plugin actief, RBAC systeem werkend
- Database gevalideerd (56 tabellen, 0 orphans)

⚠️ RISICO'S:
- Geen error boundaries (crashes → white screen)
- Geen accessibility audit (WCAG compliance onbekend)
- Geen performance baseline (Lighthouse score ongemeten)
- Geen gebruikersdocumentatie (training onmogelijk)
- Server-side RBAC niet geverifieerd (security risk)
- Beperkte test coverage (pages/interactions untested)
```

### Doelstellingen Phase 2

1. **Production-Ready** — Stabiel, veilig, toegankelijk systeem (Week 1-2)
2. **User-Validated** — Feedback van garage staff, iteratie (Week 3)
3. **Enhanced UX** — High-impact features op basis van feedback (Week 4)
4. **Documented** — Volledige handleiding + training materiaal

### Success Metrics

| Metric | Huidige Waarde | Target |
|---|---|---|
| Lighthouse Performance | ? (ongemeten) | ≥90 |
| Lighthouse Accessibility | ? (ongemeten) | ≥90 |
| Test Coverage | ~40% (geschat) | ≥80% |
| User Satisfaction (UAT) | N/A | ≥4.0/5.0 |
| Critical Bugs (P0/P1) | 0 bekend | <5 open |
| Documentation | 0% | 100% (manual + videos) |
| Security Audit Pass | Niet uitgevoerd | ✅ Pass |

---

## PROJECTLEIDER AANPAK: "Secure → Stable → Validated → Ship"

**Kernprincipe:** Geen features bouwen vóór het fundament solide is.

```mermaid
flowchart TD
    START([Phase 2 Start]) --> W1

    subgraph W1["WEEK 1 — Security & Stability"]
        direction TB
        W1A[🔒 RBAC Audit\nTest 207 endpoints × 4 rollen]
        W1B[🛡️ CSP Headers\nApache security headers]
        W1C[💥 ErrorBoundary\n+ OfflineBanner componenten]
        W1D[📊 Lighthouse Baseline\nPerformance + A11y meting]
        W1E[⚡ Performance Quick Wins\nLazy routes + vendor chunks]
        W1F[⚠️ ConfirmDialog\nDelete bevestiging × 5 pages]
        W1A --> W1B --> W1C --> W1D --> W1E --> W1F
    end

    subgraph W2["WEEK 2 — Quality & Accessibility"]
        direction TB
        W2A[🔍 axe Audit\nAutomated scan 16 pagina's]
        W2B[🎨 Contrast Fixes\ntokens.css WCAG AA 4.5:1]
        W2C[⌨️ Focus & Keyboard\nFocus indicators + skip link]
        W2D[📋 Form A11y\nlabel+aria-invalid+aria-describedby]
        W2E[📊 Table A11y\nth scope + aria-sort + caption]
        W2F[🧪 Test Expansion\n+50 tests → 150 totaal, 80% coverage]
        W2A --> W2B --> W2C --> W2D --> W2E --> W2F
    end

    subgraph W3["WEEK 3 — Documentatie & UAT"]
        direction TB
        W3A[📖 User Manual\n48 pag PDF, screenshots]
        W3B[🎬 Training Videos\n5× video, 38 min totaal]
        W3C[👩‍💼 Receptie Training\n3 uur hands-on sessie]
        W3D[📝 Feedback Collectie\nScoring + open vragen]
        W3E[🐛 P0/P1 Bug Fixes\nPriority triage + fix]
        W3A --> W3B --> W3C --> W3D --> W3E
    end

    subgraph W4["WEEK 4 — Features & Launch"]
        direction TB
        W4A[📊 Feature Selectie\nImpact/Effort op basis UAT]
        W4B[🚀 Feature Sprint\n1-2 features bouwen]
        W4C[✅ Final Integration Test\nSmoke + CRUD + A11y + Perf]
        W4D[🎯 Go/No-Go Check\n0 P0, <5 P1, Lighthouse ≥85]
        W4E[🚀 Production Deploy\nBackup → Build → Verify → Monitor]
        W4A --> W4B --> W4C --> W4D --> W4E
    end

    W1 --> W2 --> W3 --> W4 --> DONE([✅ LAUNCH])
```

### Kritieke Beslismomenten

```mermaid
flowchart LR
    A{Week 1 Einde:\nSecurity OK?} -->|Ja| B{Week 2 Einde:\nA11y + Tests OK?}
    A -->|Nee| A1[STOP — Fix security\nGeen launch zonder]
    B -->|Ja| C{Week 3 Einde:\nUAT Score ≥ 3.5?}
    B -->|Nee| B1[Extra week testing\nLaunch uitstellen]
    C -->|Ja| D{Week 4 Do:\nGo/No-Go?}
    C -->|Nee| C1[Extra training +\nUX fixes, hertest]
    D -->|GO| E[🚀 DEPLOY]
    D -->|NO-GO| D1[Fix blockers\nDeploy maandag]
```

---

## RISK ASSESSMENT MATRIX

```mermaid
quadrantChart
    title Phase 2 Risico's — Impact vs Probability
    x-axis Lage Kans --> Hoge Kans
    y-axis Lage Impact --> Hoge Impact
    quadrant-1 KRITIEK — Immediate Action
    quadrant-2 MONITOR — Contingency Plan
    quadrant-3 ACCEPTEER — Log Only
    quadrant-4 MITIGEER — Preventieve Actie
    Server RBAC Bypass: [0.3, 0.95]
    React Crash (no ErrorBoundary): [0.6, 0.85]
    Accessibility Non-Compliance: [0.7, 0.6]
    User Rejection (Poor UX): [0.4, 0.8]
    Performance Degradation: [0.5, 0.5]
    Missing Documentation: [0.9, 0.7]
    Test Gaps (Regression): [0.6, 0.6]
    Data Loss Bug: [0.2, 0.95]
```

---

## GANTT CHART (4 WEKEN)

```mermaid
gantt
    title GaragePro Phase 2 — Production Launch (4 weken)
    dateFormat YYYY-MM-DD
    section WEEK 1: Security & Stability
    Security Audit & Fixes          :crit, w1-1, 2026-03-03, 2d
    Error Boundaries & Recovery     :w1-2, 2026-03-05, 1d
    Lighthouse Baseline Audit       :w1-3, 2026-03-06, 1d
    Performance Quick Wins          :w1-4, 2026-03-07, 1d
    section WEEK 2: Quality & Testing
    Accessibility Audit (axe)       :crit, w2-1, 2026-03-10, 2d
    Accessibility Fixes             :w2-2, 2026-03-12, 1d
    Test Suite Expansion            :w2-3, 2026-03-10, 3d
    Code Coverage Target 80%        :w2-4, 2026-03-13, 2d
    section WEEK 3: Documentation & UAT
    User Manual (PDF)               :w3-1, 2026-03-17, 2d
    Training Videos (5x)            :w3-2, 2026-03-19, 2d
    Receptie Training Session 1     :milestone, w3-3, 2026-03-21, 0d
    Feedback Collection & Triage    :w3-4, 2026-03-21, 1d
    Priority Bug Fixes              :crit, w3-5, 2026-03-22, 2d
    section WEEK 4: Enhancement & Launch
    Feature Sprint (data-driven)    :w4-1, 2026-03-24, 3d
    Final Integration Testing       :w4-2, 2026-03-27, 1d
    Production Deployment           :milestone, w4-3, 2026-03-28, 0d
    Post-Launch Monitoring          :w4-4, 2026-03-28, 1d
```

---

## WEEK 1: SECURITY & STABILITY (3-7 maart)

> **Doel:** Elimineer kritieke bugs, beveilig systeem, meet baseline performance

### DAG 1 (ma 3 mrt): Security Audit ⚠️ KRITIEK

#### Ochtend: Server-side RBAC Verificatie

**Probleem:** Frontend RBAC (useRBAC) is bypassed via directe API calls

**Verification Script:**

```bash
#!/bin/bash
# tools/security-audit-phase2.sh
ENDPOINTS=(
  "GET /customers gs_view_customers"
  "POST /customers gs_manage_customers"
  "GET /workorders gs_view_workorders"
  "DELETE /workorders/1 gs_manage_workorders"
  "GET /invoices gs_view_invoices"
  "POST /invoices gs_manage_invoices"
  "PUT /settings/company manage_options"
  "GET /planning gs_view_planning"
)
ROLES=("gs_monteur" "gs_receptie" "gs_boekhouding")
for role in "${ROLES[@]}"; do
  echo "Testing role: $role"
  for endpoint in "${ENDPOINTS[@]}"; do
    method=$(echo $endpoint | awk '{print $1}')
    path=$(echo $endpoint | awk '{print $2}')
    capability=$(echo $endpoint | awk '{print $3}')
  done
done
```

**Deliverable:**
- ✅ Security audit report (CSV)
- ✅ Fixed controllers (git commit: "Security: Add capability checks to all endpoints")

#### Middag: Content Security Policy (CSP)

**Apache Config** (`/etc/apache2/sites-available/wordpress.conf`):

```apache
<IfModule mod_headers.c>
    Header set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self';"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-XSS-Protection "1; mode=block"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
</IfModule>
```

---

### DAG 2 (di 4 mrt): Error Boundaries & Recovery

#### Ochtend: Global ErrorBoundary

```typescript
// src/components/common/ErrorBoundary.tsx
import { Component, ReactNode } from 'react';

interface Props {
  children: ReactNode;
  fallback?: ReactNode;
  onError?: (error: Error, errorInfo: any) => void;
}

interface State {
  hasError: boolean;
  error?: Error;
}

export class ErrorBoundary extends Component<Props, State> {
  state: State = { hasError: false };

  static getDerivedStateFromError(error: Error): State {
    return { hasError: true, error };
  }

  componentDidCatch(error: Error, errorInfo: any) {
    console.error('ErrorBoundary caught:', error, errorInfo);
    this.props.onError?.(error, errorInfo);
    fetch('/api/errors', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        message: error.message,
        stack: error.stack,
        componentStack: errorInfo.componentStack,
        url: window.location.href,
        timestamp: new Date().toISOString(),
      }),
    }).catch(console.error);
  }

  handleReset = () => {
    this.setState({ hasError: false, error: undefined });
  };

  render() {
    if (this.state.hasError) {
      if (this.props.fallback) return this.props.fallback;
      return (
        <div className="gs-error-page">
          <div className="gs-error-container">
            <h1>⚠️ Er is iets misgegaan</h1>
            <p>De pagina kan niet worden geladen.</p>
            <div className="gs-error-buttons">
              <button onClick={() => window.location.reload()} className="gs-btn">🔄 Pagina herladen</button>
              <button onClick={() => window.location.href = '/wordpress/wp-admin/admin.php?page=garagepro'} className="gs-btn-secondary">🏠 Naar Dashboard</button>
              <button onClick={this.handleReset} className="gs-btn-secondary">↩️ Opnieuw proberen</button>
            </div>
            <details className="gs-error-details">
              <summary>Technische details (voor support)</summary>
              <pre>{this.state.error?.stack}</pre>
            </details>
          </div>
        </div>
      );
    }
    return this.props.children;
  }
}
```

#### Middag: Network Error Recovery

```typescript
// src/components/common/OfflineBanner.tsx
import { useEffect, useState } from 'react';

export function OfflineBanner() {
  const [isOffline, setIsOffline] = useState(!navigator.onLine);
  useEffect(() => {
    const handleOnline = () => setIsOffline(false);
    const handleOffline = () => setIsOffline(true);
    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
    };
  }, []);
  if (!isOffline) return null;
  return (
    <div className="gs-offline-banner">
      ⚠️ Geen internetverbinding. Wijzigingen worden niet opgeslagen.
    </div>
  );
}
```

**Enhanced queryClient retry logic:**

```typescript
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      retry: (failureCount, error: any) => {
        if (error.status >= 400 && error.status < 500) return false;
        return failureCount < 2;
      },
      retryDelay: (attemptIndex) => Math.min(1000 * 2 ** attemptIndex, 30000),
      refetchOnWindowFocus: false,
      refetchOnReconnect: true,
    },
    mutations: { retry: 0 },
  },
});
```

---

### DAG 3 (wo 5 mrt): Lighthouse Baseline + Performance Quick Wins

#### Code splitting (lazy load routes)

```typescript
// src/App.tsx
import { lazy, Suspense } from 'react';

const WorkordersPage = lazy(() => import('./pages/WorkordersPage'));
const CustomersPage = lazy(() => import('./pages/CustomersPage'));
const VehiclesPage = lazy(() => import('./pages/VehiclesPage'));
const InvoicesPage = lazy(() => import('./pages/InvoicesPage'));
const PlanningPage = lazy(() => import('./pages/PlanningPage'));
const StockPage = lazy(() => import('./pages/StockPage'));
const EmployeesPage = lazy(() => import('./pages/EmployeesPage'));
const FleetPage = lazy(() => import('./pages/FleetPage'));
const SuppliersPage = lazy(() => import('./pages/SuppliersPage'));
const SettingsPage = lazy(() => import('./pages/SettingsPage'));
```

#### Optimize Vite build

```typescript
// vite.config.ts additions:
build: {
  minify: 'terser',
  terserOptions: {
    compress: { drop_console: true, drop_debugger: true },
  },
  rollupOptions: {
    output: {
      manualChunks: {
        'react-vendor': ['react', 'react-dom'],
        'query-vendor': ['@tanstack/react-query'],
        'router-vendor': ['react-router-dom'],
      },
    },
  },
}
```

**Expected Impact:** Bundle 390 KB → ~280 KB, initial load ~80 KB

---

### DAG 4 (do 6 mrt): Confirm Dialogs

```typescript
// src/components/common/ConfirmDialog.tsx
interface ConfirmDialogProps {
  isOpen: boolean;
  title: string;
  message: ReactNode;
  confirmLabel?: string;
  cancelLabel?: string;
  confirmVariant?: 'danger' | 'primary';
  onConfirm: () => void;
  onCancel: () => void;
}
```

**Apply to:** CustomerDetail, VehicleDetail, WorkorderDetail, Stock, Employees (delete flows)

### DAG 5 (vr 7 mrt): Week 1 Review & Deploy

---

## WEEK 2: QUALITY & TESTING (10-14 maart)

> **Doel:** Accessibility compliance + 80% test coverage

### DAG 6-7: Accessibility Audit + Contrast/Focus Fixes

```css
:root {
  --gs-text-muted: #475569; /* Was: #64748b — fix contrast 4.6:1 */
}

button:focus-visible, a:focus-visible, input:focus-visible,
select:focus-visible, textarea:focus-visible {
  outline: 2px solid var(--gs-primary);
  outline-offset: 2px;
}
```

### DAG 8: Skip Navigation + Form Labels

```typescript
// src/components/common/SkipLink.tsx
export function SkipLink() {
  return <a href="#main-content" className="gs-skip-link">Spring naar inhoud</a>;
}
```

### DAG 9: Table Accessibility (DataTable.tsx)

```typescript
<th scope="col" aria-sort={sort.field === col.field ? (sort.order === 'asc' ? 'ascending' : 'descending') : undefined}>
<table><caption className="gs-sr-only">{`${data?.total || 0} resultaten`}</caption>
```

### DAG 10: Test Suite Expansion (+50 tests → 150 totaal)

- DataTable.test.tsx (12 tests)
- DashboardPage.test.tsx (3 tests)
- WorkordersPage.test.tsx (5 tests)
- CustomerDetailPage.test.tsx (5 tests)
- SettingsPage.test.tsx (4 tests)
- PlanningPage.test.tsx (3 tests)
- Plus integration/edge cases (18 tests)

---

## WEEK 3: DOCUMENTATION & UAT (17-21 maart)

> **Doel:** User manual + training + feedback collection

### DAG 11-12: User Manual (48 pag PDF)

| # | Sectie | Pagina's |
|---|---|---|
| 1 | Inleiding | 2 |
| 2 | Dashboard | 3 |
| 3 | Klantenbeheer | 5 |
| 4 | Voertuigbeheer | 4 |
| 5 | Werkorders | 8 |
| 6 | Planning | 4 |
| 7 | Tijdregistratie | 3 |
| 8 | Facturatie | 6 |
| 9 | Voorraad | 4 |
| 10 | Instellingen | 5 |
| 11 | Veelgestelde vragen | 3 |
| 12 | Support | 1 |

### DAG 13-14: Training Videos (5× video, 38 min totaal)

### DAG 15: Receptie Training Sessie (3 uur hands-on)

---

## WEEK 4: ENHANCEMENT & LAUNCH (24-28 maart)

> **Doel:** Feature sprint (data-driven) + production launch

### DAG 16: Feature Selection (Impact/Effort Matrix)

```
HIGH IMPACT │ Planning Drag&Drop │ Invoice PDF Preview │
            │ (Effort: 2d)       │ (Effort: 0.5d)      │
            ├────────────────────┼─────────────────────┤
            │ Workorder Lines    │ Dashboard Charts    │
            │ Editor (Effort: 2d)│ (Effort: 1d)        │
────────────┼────────────────────┼─────────────────────┤
LOW IMPACT  │ Better Empty States│ Undo Delete         │
            │ (Effort: 1d)       │ (Effort: 1d)        │
            LOW EFFORT           HIGH EFFORT
```

### DAG 17-18: Feature Sprint (1-2 features bouwen)
### DAG 19: Final Integration Testing
### DAG 20: PRODUCTION DEPLOYMENT 🚀

#### Pre-Deploy Checklist:
- [ ] All tests passing
- [ ] Build success
- [ ] Database backup
- [ ] Rollback plan
- [ ] Team notified

#### Deploy:
```bash
cd /var/www/wordpress/wp-content/plugins/garage-system/admin
cp -r dist dist.backup_$(date +%Y%m%d)
git pull origin main && npm ci && npm run build
```

---

## STAPPENPLAN SAMENVATTING

| Week | Dag | Taak | Uren | Deliverable |
|------|-----|------|------|-------------|
| 1 | Ma | RBAC audit + CSP headers | 8h | Security report + fixes |
| 1 | Di | ErrorBoundary + OfflineBanner | 8h | Crash recovery werkend |
| 1 | Wo | Lighthouse baseline + code splitting | 8h | Bundle <300KB |
| 1 | Do | ConfirmDialog × 5 pages | 6h | Geen onbedoeld wissen |
| 1 | Vr | Review + deploy + regression test | 4h | Week 1 live |
| 2 | Ma | axe audit (16 pagina's) | 4h | Issue list |
| 2 | Ma-Di | Contrast + focus fixes | 8h | WCAG AA compliant |
| 2 | Wo | SkipLink + form labels | 6h | Keyboard nav compleet |
| 2 | Do | Table a11y (DataTable) | 4h | Screenreader-ready |
| 2 | Do-Vr | Test expansion +50 | 12h | 150 tests, 80% coverage |
| 3 | Ma-Di | User manual (48 pag) | 14h | PDF handleiding |
| 3 | Wo-Do | Training videos (5×) | 10h | 38 min video |
| 3 | Vr | Receptie training | 3h | 2 users opgeleid |
| 3 | Weekend | P0/P1 bug fixes | 4h | 0 blockers |
| 4 | Ma | Feature selectie | 2h | Top features gekozen |
| 4 | Di-Wo | Feature sprint | 16h | 1-2 features live |
| 4 | Do | Final integration test | 6h | Go/No-Go |
| 4 | Vr | **PRODUCTION DEPLOY** | 8h | 🚀 LIVE |

---

## SUCCESS METRICS (Final)

| Metric | Baseline | Target | Achieved |
|---|---|---|---|
| Lighthouse Performance | ? | ≥90 | ? |
| Lighthouse A11y | ? | ≥90 | ? |
| Bundle Size (gzip) | 112 KB | ≤100 KB | ? |
| Test Coverage | 40% | ≥80% | ? |
| Critical Bugs | 0 | <5 open | ? |
| User Satisfaction | N/A | ≥4.0/5.0 | ? |
| Receptie Trained | 0 | 2 | ? |

---

**PROJECT_MASTERPLAN_2.md — GaragePro Phase 2**
**Version:** 1.0 · **Date:** 23 Februari 2026 · **Status:** Ready for Execution
