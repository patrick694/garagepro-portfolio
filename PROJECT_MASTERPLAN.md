# GaragePro — Project Masterplan (Solo + AI)

> **⚠️ CONTEXT:** Dit plan beschrijft de React Admin UI als WordPress plugin (`garage-system` v1.3.4).
> Plugin locatie: `/var/www/wordpress/wp-content/plugins/garage-system/`
> De standalone frontend in `/var/www/garagepro/frontend/` is uitgeschakeld.

> **Pragmatisch implementatieplan** — Van huidige staat naar productie-klare React Admin UI
> Team: Patrick (developer) + Copilot (AI pair-programmer) — geen team overhead, directe executie
> Gebaseerd op: WHITEBOARD_MASTER.mmd, UI_SCHEMA.md, ERD.md + migrations, alle geladen documentatie

---

## WERKWIJZE: SOLO + AI

**Realiteit:** Dit is een 1-persoons project met AI als pair-programmer. Alle teamceremonies
(daily standups, sprint reviews, code reviews) worden vervangen door:

| Team-plan | Solo+AI equivalent |
|---|---|
| Daily standup | COPILOT_MEMO.md updaten bij sessiestart |
| Sprint planning | Todo-list per sessie in Copilot |
| Code review | Copilot review + `tsc --noEmit` + `npm run build` |
| QA testing | Vitest unit tests op kritieke paden (60% coverage) |
| Sprint demo | `npm run build` + visuele check in browser |
| Storybook | Direct testen in de app (skip Storybook) |
| CI/CD GitHub Actions | Lokaal: `npm run build` → `sudo cp dist/* plugin-assets/` |
| FTP deploy | Docker-based deployment (bestaande infra) |
| Documentation | Code comments + COPILOT_MEMO.md + inline JSDoc |

**Voordeel:** Nul overhead. Elke minuut gaat naar code.
**Risico:** Geen second pair of eyes → striktere TypeScript (strict mode), meer runtime checks.

---

## MERMAID PROJECTOVERZICHT

```mermaid
gantt
    title GaragePro React Admin UI — Solo+AI Planning
    dateFormat YYYY-MM-DD
    section GEDAAN ✅
    Audit + Environment Setup         :done, f1, 2026-02-22, 1d
    Design System + Types + API       :done, f2, 2026-02-22, 1d
    DataTable + 4 lijst-paginas       :done, f3, 2026-02-23, 1d
    WordPress PHP integratie          :done, c1, 2026-02-23, 1d
    Legacy data validatie             :done, c3, 2026-02-23, 1d
    FormBuilder + FormField           :done, c2, 2026-02-23, 1d
    Klant Detail + formulier          :done, k1, 2026-02-23, 1d
    Voertuig Detail + formulier       :done, k2, 2026-02-23, 1d
    Werkorder Detail + formulier      :done, c4, 2026-02-23, 1d
    StatusBadge generiek (priority)   :done, sb, 2026-02-23, 1d
    Factuur Detail + PDF              :done, k3, 2026-02-23, 1d
    WorkorderLinesEditor              :done, wl, 2026-02-23, 1d
    Dashboard live data               :done, k4, 2026-02-23, 1d
    Planning weekoverzicht            :done, o1, 2026-02-23, 1d
    Timer component                   :done, o2, 2026-02-23, 1d
    Voorraad CRUD                     :done, o3, 2026-02-23, 1d
    Medewerkers + Vloot               :done, o4, 2026-02-23, 1d
    Leveranciers (bonus)              :done, o5, 2026-02-23, 1d
    
    section FASE 4: Polish (wk 7-8) ✅
    Instellingen paginas              :done, p1, 2026-02-23, 1d
    Tests 100 unit tests              :done, p2, 2026-02-23, 1d
    Build + deploy productie          :done, p3, 2026-02-23, 1d
```

---

## ARCHITECTUUR BESLISSINGSBOOM

```mermaid
flowchart TD
    Start([Project Start]) --> Q1{API Backend<br/>Compleet?}
    Q1 -->|Nee| FixAPI[BLOCKER: Voltooien<br/>207 REST endpoints]
    Q1 -->|Ja| Q2{Database Schema<br/>Stabiel?}
    
    Q2 -->|Nee| FixDB[BLOCKER: Finaliseren<br/>56 tabellen v19]
    Q2 -->|Ja| Q3{Form Schemas<br/>Strategie?}
    
    Q3 --> D1[Beslissing: Bundled<br/>schemas + server validatie]
    D1 --> Q4{PDF Rendering<br/>Methode?}
    
    Q4 --> D2[Beslissing: Server-side<br/>dompdf + iframe]
    D2 --> Q5{Planning Board<br/>Conflict Handling?}
    
    Q5 --> D3[Beslissing: Optimistic<br/>locking + version field]
    D3 --> Q6{Mobile Mechanic<br/>UX Scope?}
    
    Q6 --> D4[Beslissing: Responsive<br/>tablet-ready >=768px]
    D4 --> Q7{Component Dev<br/>Environment?}
    
    Q7 --> D5[Beslissing: Direct in app<br/>+ Vite HMR (skip Storybook)]
    D5 --> Ready[Ready to Build]
    
    Ready --> Build[Start React<br/>Development]
    
    FixAPI --> Q2
    FixDB --> Q3
    
    style Start fill:#e0f2fe
    style Ready fill:#dcfce7
    style Build fill:#86efac
    style FixAPI fill:#fecaca
    style FixDB fill:#fecaca
    style D1 fill:#fef3c7
    style D2 fill:#fef3c7
    style D3 fill:#fef3c7
    style D4 fill:#fef3c7
    style D5 fill:#fef3c7
```

---

## COMPONENT DEPENDENCY GRAPH

```mermaid
graph TB
    subgraph Foundation["FOUNDATION LAYER ✅ DONE"]
        DesignTokens[Design Tokens<br/>CSS Variables]
        APIClient[API Client<br/>apiFetch + axios]
        RBAC[RBAC System<br/>useRBAC hook]
        TypeDefs[TypeScript Definitions<br/>56 entities]
    end
    
    subgraph CoreComponents["CORE COMPONENTS (Week 1-2)"]
        Layout[AdminLayout<br/>Sidebar + TopBar]
        DataTable[DataTable<br/>Server-side pagination]
        FormBuilder[FormBuilder<br/>Schema-driven]
        StatusBadge[StatusBadge<br/>Status visualization]
        Modal[Modal/Drawer<br/>Overlays]
    end
    
    subgraph BusinessModules["BUSINESS MODULES (Week 2-4)"]
        Workorder[Workorder Module<br/>List + Detail + 9 tabs]
        Customer[Customer Module<br/>List + Detail]
        Vehicle[Vehicle Module<br/>List + Detail]
        Invoice[Invoice Module<br/>List + Detail + PDF]
        Planning[Planning Board<br/>Drag and Drop]
        Dashboard[Dashboard<br/>3 role variants]
    end
    
    subgraph SupportModules["SUPPORT MODULES (Week 5-6)"]
        Stock[Stock Management]
        Employees[Employee Management]
        Fleet[Fleet Management]
        Reports[Reports and Analytics]
        Settings[Settings Pages]
    end
    
    subgraph Testing["TESTING + POLISH (Week 7-8)"]
        UnitTests[Unit Tests<br/>Vitest]
        Integration[Integration Tests<br/>Playwright]
        E2E[E2E Scenarios<br/>User flows]
        A11y[Accessibility<br/>WCAG 2.1 AA]
    end
    
    DesignTokens --> Layout
    DesignTokens --> StatusBadge
    APIClient --> DataTable
    APIClient --> FormBuilder
    RBAC --> Layout
    TypeDefs --> DataTable
    TypeDefs --> FormBuilder
    
    Layout --> Workorder
    Layout --> Customer
    Layout --> Dashboard
    DataTable --> Workorder
    DataTable --> Customer
    DataTable --> Invoice
    FormBuilder --> Workorder
    FormBuilder --> Customer
    StatusBadge --> Workorder
    StatusBadge --> Dashboard
    Modal --> Customer
    Modal --> Vehicle
    
    Workorder --> Planning
    Workorder --> Invoice
    Customer --> Workorder
    Vehicle --> Workorder
    
    Dashboard --> Stock
    Dashboard --> Reports
    Planning --> Employees
    
    BusinessModules --> UnitTests
    BusinessModules --> Integration
    SupportModules --> E2E
    CoreComponents --> A11y
    
    style Foundation fill:#dbeafe
    style CoreComponents fill:#fef3c7
    style BusinessModules fill:#dcfce7
    style SupportModules fill:#f3e8ff
    style Testing fill:#ffe4e6
```

---

## RISICO MATRIX & MITIGATIE

```mermaid
quadrantChart
    title Risico Impact vs Probability Matrix
    x-axis Lage Kans --> Hoge Kans
    y-axis Lage Impact --> Hoge Impact
    quadrant-1 KRITIEK — Direct Mitigeren
    quadrant-2 MONITOR — Contingency Plan
    quadrant-3 ACCEPTEER — Log & Track
    quadrant-4 MITIGEER — Preventief Actie
    
    API Backend Incomplete: [0.3, 0.9]
    Database Schema Change: [0.2, 0.8]
    Performance Issues: [0.6, 0.7]
    Planning Conflicts: [0.7, 0.6]
    RBAC Security Gaps: [0.4, 0.9]
    Mobile UX Complexity: [0.5, 0.4]
    Third-party API Limits: [0.6, 0.5]
    Browser Compatibility: [0.3, 0.3]
    Solo Burnout: [0.5, 0.6]
    User Adoption: [0.5, 0.6]
```

---

## VOLLEDIG STAPPENPLAN (12 WEKEN)

### WEEK 1: Requirements & Validatie ✅ AFGEROND

#### Dag 1-2: Technical Audit

**Doel:** Valideer dat alle dependencies gereed zijn

**Taken:**

- **API Endpoint Validatie**

```bash
# Test alle 207 REST endpoints
npm run test:api

# Verwacht resultaat:
# - 207/207 endpoints bereikbaar
# - Response times <200ms (p95)
# - Alle RBAC regels actief
```

- **Database Integriteitscheck**

```sql
-- Verify 56 tables + 7 views
SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='garagepro';
-- Expected: 63

-- Check foreign keys
SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE 
WHERE REFERENCED_TABLE_SCHEMA = 'garagepro';
-- Expected: 48

-- Test data volume
SELECT 
  'customers' as tbl, COUNT(*) FROM customers UNION ALL
  SELECT 'workorders', COUNT(*) FROM workorders UNION ALL
  SELECT 'invoices', COUNT(*) FROM invoices;
-- Need minimum: 50 customers, 200 workorders, 150 invoices for realistic testing
```

- **WordPress Plugin Status**

```bash
wp plugin list --status=active | grep garage-system
# Must be active

wp eval 'echo rest_url("garage/v1");'
# Verify REST namespace registered
```

**Deliverables:**
- API Health Report (PDF)
- Database Schema Verification (signed off)
- Plugin Activation Checklist

---

#### Dag 3-4: Architecture Beslissingen

**Doel:** Finaliseer open architectuurvragen

**Beslissingen (met rationale):**

| Vraag | Beslissing | Rationale |
|-------|-----------|-----------|
| Form Schemas | Bundled in React + Server Validation | Sneller (geen API call per form), TypeScript autocomplete, Server valideert alsnog (security) |
| PDF Preview | Server-side dompdf + iframe | Consistent met email attachments, Browser-agnostic rendering, No client-side PDF.js complexity |
| Planning Conflicts | Optimistic locking (version field) | Add version INT to planning_items, Server returns 409 if stale, Frontend shows conflict modal |
| Mobile Mechanic | Responsive (>=768px tablet-ready) | MVP: One codebase, Phase 2: PWA if needed, Focus: Timer + My Workorders mobile-first |
| Autocomplete Cache | React Query 30s + Preload Top 100 | Client-side cache (tanstack/react-query), Preload active customers on dashboard mount, Redis backend cache (later optimization) |

**Acties:**

```sql
-- Add version field to planning_items
ALTER TABLE planning_items ADD COLUMN version INT DEFAULT 1 NOT NULL;
-- Update API controller to check version on PUT
```

**Deliverables:**
- Architecture Decision Records (ADR) document
- Updated ERD/migration referenties (planning_items.version)
- API spec update (planning conflict handling)

---

#### Dag 5: Legacy Data Validatie *(nieuw — was ontbrekend)*

**Doel:** Controleer dat bestaande data correct werkt met de nieuwe frontend

**Taken:**

```sql
-- Verify data consistency: customers ↔ vehicles ↔ workorders
SELECT c.id, c.contact_name, COUNT(DISTINCT v.id) as vehicles, COUNT(DISTINCT w.id) as workorders
FROM customers c
LEFT JOIN vehicles v ON v.customer_id = c.id
LEFT JOIN workorders w ON w.customer_id = c.id
GROUP BY c.id
HAVING vehicles = 0 AND workorders > 0;
-- Verwacht: 0 rijen (geen werkorders zonder voertuigkoppeling)

-- Check orphaned records
SELECT 'orphan_vehicles' as issue, COUNT(*) FROM vehicles v
  LEFT JOIN customers c ON c.id = v.customer_id WHERE c.id IS NULL
UNION ALL
SELECT 'orphan_wo_lines', COUNT(*) FROM workorder_lines wl
  LEFT JOIN workorders w ON w.id = wl.workorder_id WHERE w.id IS NULL
UNION ALL
SELECT 'orphan_invoices', COUNT(*) FROM invoices i
  LEFT JOIN customers c ON c.id = i.customer_id WHERE c.id IS NULL;
-- Verwacht: 0 orphans per categorie

-- Check status values match frontend enum
SELECT DISTINCT status FROM workorders
WHERE status NOT IN (
  'NIEUW','IN_BEHANDELING','DIAGNOSE','WACHT_ONDERDELEN',
  'WACHT_GOEDKEURING','IN_UITVOERING','KWALITEITSCONTROLE',
  'KLAAR','GEFACTUREERD','AFGELEVERD','GEANNULEERD'
);
-- Verwacht: 0 rijen

-- Test edge cases: NULL fields die frontend verwacht
SELECT COUNT(*) as missing_plates FROM vehicles WHERE license_plate IS NULL OR license_plate = '';
SELECT COUNT(*) as missing_names FROM customers WHERE contact_name IS NULL OR contact_name = '';
-- Verwacht: 0 (NOT NULL constraints moeten dit afdwingen)
```

**Deliverables:**
- Data integrity rapport
- Fix-script voor eventuele orphaned records
- Bevestiging: alle status waarden matchen TypeScript enums

---

### WEEK 2: Development Environment ✅ AFGEROND

#### Dag 1-2: Tooling Setup

**Doel:** Reproduceerbare dev environment voor alle devs

**Taken:**

1. **Vite Project Init**

```bash
cd /var/www/wordpress/wp-content/plugins/garage-system/admin
npm create vite@latest . -- --template react-ts

# Install core deps
npm install \
  @tanstack/react-query@^5 \
  @dnd-kit/core@^6 \
  recharts@^2 \
  react-hook-form@^7 \
  zod@^3 \
  date-fns@^3 \
  react-router-dom@^6

# Install dev deps
npm install -D \
  @types/wordpress__components \
  @types/wordpress__element \
  vitest@^1 \
  @testing-library/react@^14 \
  @testing-library/jest-dom@^6 \
  eslint@^8 \
  prettier@^3 \
  @vitejs/plugin-react
```

2. **Vite Configuration**

```typescript
// vite.config.ts
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src'),
      '@components': path.resolve(__dirname, './src/components'),
      '@hooks': path.resolve(__dirname, './src/hooks'),
      '@api': path.resolve(__dirname, './src/api'),
      '@utils': path.resolve(__dirname, './src/utils'),
      '@types': path.resolve(__dirname, './src/types'),
    },
  },
  build: {
    outDir: '../assets/admin',
    emptyOutDir: true,
    rollupOptions: {
      input: 'src/index.tsx',
      output: {
        entryFileNames: 'admin.js',
        assetFileNames: 'admin.[ext]',
      },
      external: [
        '@wordpress/element',
        '@wordpress/components',
        '@wordpress/api-fetch',
        '@wordpress/i18n',
        'react',
        'react-dom',
      ],
    },
  },
  server: {
    port: 3000,
    proxy: {
      '/wp-json': 'http://localhost',
    },
  },
});
```

3. **TypeScript Configuration**

```json
{
  "compilerOptions": {
    "target": "ES2020",
    "lib": ["ES2020", "DOM", "DOM.Iterable"],
    "module": "ESNext",
    "skipLibCheck": true,
    "moduleResolution": "bundler",
    "allowImportingTsExtensions": true,
    "resolveJsonModule": true,
    "isolatedModules": true,
    "noEmit": true,
    "jsx": "react-jsx",
    "strict": true,
    "noUnusedLocals": true,
    "noUnusedParameters": true,
    "noFallthroughCasesInSwitch": true,
    "baseUrl": ".",
    "paths": {
      "@/*": ["./src/*"],
      "@components/*": ["./src/components/*"],
      "@hooks/*": ["./src/hooks/*"],
      "@api/*": ["./src/api/*"],
      "@utils/*": ["./src/utils/*"],
      "@types/*": ["./src/types/*"]
    }
  },
  "include": ["src"],
  "references": [{ "path": "./tsconfig.node.json" }]
}
```

4. **ESLint + Prettier**

```javascript
// .eslintrc.cjs
module.exports = {
  root: true,
  env: { browser: true, es2020: true },
  extends: [
    'eslint:recommended',
    'plugin:@typescript-eslint/recommended',
    'plugin:react-hooks/recommended',
    'prettier',
  ],
  parser: '@typescript-eslint/parser',
  plugins: ['react-refresh'],
  rules: {
    'react-refresh/only-export-components': 'warn',
    '@typescript-eslint/no-explicit-any': 'warn',
  },
};
```

```json
{
  "semi": true,
  "singleQuote": true,
  "tabWidth": 2,
  "trailingComma": "es5",
  "printWidth": 100
}
```

**Deliverables:**
- Vite build working (npm run dev + npm run build)
- TypeScript strict mode enabled
- ESLint + Prettier configured
- Dev README.md with setup instructions

---

#### ~~Dag 3: Storybook Setup~~ → OVERGESLAGEN

> **Solo+AI beslissing:** Storybook overgeslagen. Components worden direct in de app
> getest via Vite HMR. Bespaart ~2 dagen setup + onderhoud van 30+ stories.
> Als er later behoefte is aan component documentatie, kan Storybook alsnog
> worden toegevoegd — de component architectuur is er klaar voor.

---

#### Dag 4-5: Build & Deploy Pipeline *(aangepast voor solo+Docker)*

**Doel:** Lokale build + Docker-based deployment

```bash
# deploy.sh — Solo deploy workflow (geen GitHub Actions nodig)
#!/bin/bash
set -e

ADMIN_DIR="/var/www/wordpress/wp-content/plugins/garage-system/admin"
PLUGIN_DIR="/var/www/wordpress/wp-content/plugins/garage-system"

echo "=== GaragePro Frontend Deploy ==="

# 1. Type check
cd "$ADMIN_DIR"
npx tsc --noEmit
echo "✅ TypeScript OK"

# 2. Build
npm run build
echo "✅ Vite build OK"

# 3. Copy assets naar plugin directory
cp dist/gs-admin.js "$PLUGIN_DIR/assets/admin/gs-admin.js"
cp dist/gs-admin.css "$PLUGIN_DIR/assets/admin/gs-admin.css"
echo "✅ Assets gekopieerd"

# 4. Versie bumpen (cache busting)
VERSION=$(date +%Y%m%d%H%M)
echo "Build version: $VERSION"

echo "=== Deploy compleet ==="
```

**Deliverables:**
- Build script (`deploy.sh`) — one command deploy
- Type check + build + copy in één stap
- Geen externe dependencies (geen GitHub Actions, geen FTP)
- Later uitbreidbaar met git tag + backup

---

### WEEK 3: Foundation Components ✅ AFGEROND

#### Dag 1-2: Design System

**Doel:** CSS variables, base styles, utility classes

```css
/* src/styles/tokens.css */
:root {
  /* Colors */
  --gs-primary: #1e40af;
  --gs-primary-hover: #1e3a8a;
  --gs-secondary: #64748b;
  
  --gs-status-new: #3b82f6;
  --gs-status-active: #22c55e;
  --gs-status-waiting: #f59e0b;
  --gs-status-done: #10b981;
  --gs-status-error: #ef4444;
  --gs-status-cancel: #6b7280;
  
  --gs-bg: #f8fafc;
  --gs-card: #ffffff;
  --gs-border: #e2e8f0;
  --gs-shadow: 0 1px 3px rgba(0,0,0,0.1);
  
  --gs-text: #1e293b;
  --gs-text-muted: #64748b;
  --gs-text-inverse: #ffffff;
  
  /* Typography */
  --gs-font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  --gs-font-size-xs: 0.75rem;
  --gs-font-size-sm: 0.875rem;
  --gs-font-size-base: 1rem;
  --gs-font-size-lg: 1.125rem;
  --gs-font-size-xl: 1.5rem;
  --gs-font-size-2xl: 2rem;
  
  /* Spacing */
  --gs-space-1: 0.25rem;
  --gs-space-2: 0.5rem;
  --gs-space-3: 0.75rem;
  --gs-space-4: 1rem;
  --gs-space-5: 1.5rem;
  --gs-space-6: 2rem;
  --gs-space-8: 3rem;
  
  /* Breakpoints (for JS) */
  --gs-bp-sm: 640px;
  --gs-bp-md: 768px;
  --gs-bp-lg: 1024px;
  --gs-bp-xl: 1280px;
}
```

```css
/* src/styles/base.css */
* { box-sizing: border-box; }

body {
  font-family: var(--gs-font-family);
  font-size: var(--gs-font-size-base);
  color: var(--gs-text);
  background: var(--gs-bg);
}

.gs-admin-page {
  margin: 0 -20px;
  background: var(--gs-bg);
  min-height: calc(100vh - 32px);
}
```

```css
/* src/styles/utilities.css */
.gs-flex { display: flex; }
.gs-flex-col { flex-direction: column; }
.gs-items-center { align-items: center; }
.gs-justify-between { justify-content: space-between; }
.gs-gap-2 { gap: var(--gs-space-2); }
.gs-gap-4 { gap: var(--gs-space-4); }

.gs-card {
  background: var(--gs-card);
  border: 1px solid var(--gs-border);
  border-radius: 8px;
  box-shadow: var(--gs-shadow);
  padding: var(--gs-space-4);
}

.gs-btn {
  padding: var(--gs-space-2) var(--gs-space-4);
  background: var(--gs-primary);
  color: var(--gs-text-inverse);
  border: none;
  border-radius: 4px;
  cursor: pointer;
  font-size: var(--gs-font-size-sm);
}
.gs-btn:hover { background: var(--gs-primary-hover); }
```

**Deliverables:**
- tokens.css, base.css, utilities.css
- Storybook "Design System" page
- Documentation in /admin/docs/design-system.md

---

#### Dag 3-4: TypeScript Definitions

**Doel:** Type alle 56 database entities + API responses

```typescript
// src/types/entities.ts (auto-generated)
export interface Customer {
  id: number;
  company_name: string | null;
  vat_number: string | null;
  contact_name: string;
  email: string;
  phone: string | null;
  mobile: string | null;
  address: string | null;
  postal_code: string | null;
  city: string | null;
  country: string;
  is_active: boolean;
  created_at: string;
  updated_at: string;
}

export interface Workorder {
  id: number;
  workorder_number: string;
  customer_id: number;
  vehicle_id: number;
  status: WorkorderStatus;
  description: string | null;
  internal_notes: string | null;
  priority: 'low' | 'normal' | 'high' | 'urgent';
  created_at: string;
  updated_at: string;
  customer?: Customer;
  vehicle?: Vehicle;
  lines?: WorkorderLine[];
}

export type WorkorderStatus = 
  | 'NIEUW'
  | 'IN_BEHANDELING'
  | 'DIAGNOSE'
  | 'WACHT_ONDERDELEN'
  | 'WACHT_GOEDKEURING'
  | 'IN_UITVOERING'
  | 'KWALITEITSCONTROLE'
  | 'KLAAR'
  | 'GEFACTUREERD'
  | 'AFGELEVERD'
  | 'GEANNULEERD';

// API Response wrappers
export interface ApiResponse<T> {
  success: true;
  data: T;
  timestamp: string;
}

export interface ApiError {
  success: false;
  error: {
    code: string;
    message: string;
    details?: Record<string, string[]>;
  };
  timestamp: string;
}

export interface PaginatedResponse<T> {
  items: T[];
  total: number;
  page: number;
  per_page: number;
  pages: number;
}
```

**Deliverables:**
- src/types/entities.ts (all 56 entities)
- src/types/api.ts (response wrappers)
- src/types/enums.ts (status types, etc.)
- Generator script in tools/

---

#### Dag 5: API Client Layer

**Doel:** Centralized API wrapper met error handling

```typescript
// src/api/client.ts
import apiFetch from '@wordpress/api-fetch';

export interface ApiError {
  code: string;
  message: string;
  status: number;
  details?: Record<string, string[]>;
}

class ApiClient {
  private baseUrl = '/garage/v1';

  async get<T>(path: string, params?: Record<string, any>): Promise<T> {
    try {
      const query = params ? '?' + new URLSearchParams(params).toString() : '';
      return await apiFetch<T>({
        path: this.baseUrl + path + query,
        method: 'GET',
      });
    } catch (error) {
      throw this.normalizeError(error);
    }
  }

  async post<T>(path: string, data: any): Promise<T> {
    try {
      return await apiFetch<T>({
        path: this.baseUrl + path,
        method: 'POST',
        data,
      });
    } catch (error) {
      throw this.normalizeError(error);
    }
  }

  async put<T>(path: string, data: any): Promise<T> {
    try {
      return await apiFetch<T>({
        path: this.baseUrl + path,
        method: 'PUT',
        data,
      });
    } catch (error) {
      throw this.normalizeError(error);
    }
  }

  async delete(path: string): Promise<void> {
    try {
      await apiFetch({
        path: this.baseUrl + path,
        method: 'DELETE',
      });
    } catch (error) {
      throw this.normalizeError(error);
    }
  }

  private normalizeError(error: any): ApiError {
    return {
      code: error.code || 'unknown_error',
      message: error.message || 'Er is een fout opgetreden',
      status: error.data?.status || 500,
      details: error.data?.details || {},
    };
  }
}

export const api = new ApiClient();
```

```typescript
// src/api/queryClient.ts
import { QueryClient } from '@tanstack/react-query';

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      retry: 1,
      refetchOnWindowFocus: false,
      refetchOnReconnect: true,
    },
    mutations: {
      retry: 0,
    },
  },
});
```

**Deliverables:**
- src/api/client.ts (API wrapper)
- src/api/queryClient.ts (React Query config)
- Unit tests for error normalization

---

### WEEK 4: Core Components

#### Dag 1-3: DataTable Component ✅ AFGEROND

**Doel:** Herbruikbare server-side paginated table

```typescript
// src/components/common/DataTable/DataTable.tsx
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { api } from '@/api/client';

interface Column<T> {
  field: keyof T | string;
  label: string;
  sortable?: boolean;
  render?: (row: T) => React.ReactNode;
  width?: string;
}

interface Filter {
  type: 'text' | 'select' | 'daterange';
  field: string;
  label: string;
  options?: Array<{ value: string; label: string }>;
}

interface DataTableProps<T> {
  endpoint: string;
  columns: Column<T>[];
  filters?: Filter[];
  searchPlaceholder?: string;
  onRowClick?: (row: T) => void;
  bulkActions?: Array<{ label: string; action: (ids: number[]) => void }>;
  defaultSort?: { field: string; order: 'asc' | 'desc' };
}

export function DataTable<T extends { id: number }>({
  endpoint, columns, filters = [], searchPlaceholder = 'Zoeken...',
  onRowClick, bulkActions = [], defaultSort,
}: DataTableProps<T>) {
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [search, setSearch] = useState('');
  const [sort, setSort] = useState(defaultSort || { field: 'id', order: 'desc' });
  const [filterValues, setFilterValues] = useState<Record<string, any>>({});
  const [selectedIds, setSelectedIds] = useState<number[]>([]);

  const { data, isLoading, error } = useQuery({
    queryKey: [endpoint, page, perPage, search, sort, filterValues],
    queryFn: () => api.get<PaginatedResponse<T>>(endpoint, {
      page, per_page: perPage, search,
      sort: sort.field, order: sort.order,
      ...filterValues,
    }),
  });

  // ... full render logic with toolbar, bulk actions, table, pagination
  return (
    <div className="gs-datatable">
      {/* Search + Filters toolbar */}
      {/* Bulk Actions bar */}
      {/* Table with sortable headers */}
      {/* Pagination controls */}
    </div>
  );
}
```

**Deliverables:**
- DataTable component (fully tested)
- Storybook stories (various data shapes)
- CSS styles (DataTable.css)
- Usage documentation

---

#### Dag 4-5: FormBuilder Component

**Doel:** Schema-driven form generator

```typescript
// src/components/common/FormBuilder/FormBuilder.tsx
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';

interface FormField {
  name: string;
  label: string;
  type: 'text' | 'email' | 'tel' | 'number' | 'select' | 'textarea' | 'date' | 'checkbox' | 'autocomplete';
  required?: boolean;
  placeholder?: string;
  options?: Array<{ value: string; label: string }>;
  width?: string;
  dependsOn?: string;
  autocompleteEndpoint?: string;
}

interface FormBuilderProps {
  schema: FormSchema;
  initialValues?: Record<string, any>;
  onSubmit: (values: Record<string, any>) => Promise<void>;
  submitLabel?: string;
  onCancel?: () => void;
}

// Generates Zod schema from FormSchema
// Renders sections with field grid
// Supports all field types including AutocompleteField
// Integrates react-hook-form + zod validation
```

**Deliverables:**
- FormBuilder component
- AutocompleteField component
- 15 field type implementations
- Zod validation integration
- Storybook stories (all field types)
- Unit tests

---

### WEEK 5-6: Business Modules — Detail Pagina's

> **Status:** Lijst-pagina's voor Werkorders, Klanten, Voertuigen, Facturen zijn KLAAR (DataTable).
> Deze weken focussen op **detail-pagina's met formulieren**.

**Week 5: Werkorder Detail (de zwaarste pagina)**

- **Sessie 1:** Werkorder Detail Layout
  - Route: `/werkorders/:id`
  - Sidebar: status badge, klant info, voertuig info, snelacties
  - 9-tabs navigatie (zie UI_SCHEMA.md §2)
  - Tab 1: Overzicht (beschrijving, prioriteit, notities)
  - Tab 2: Werkorderregels (arbeid + onderdelen, inline CRUD)

- **Sessie 2:** Werkorder Tabs 3-5
  - Tab 3: Tijd & Uren (TimeEntry lijst, timer knop, totaal berekening)
  - Tab 4: Foto's (upload, galerij, lightbox)
  - Tab 5: Communicatie (klant notificaties, interne notities)

- **Sessie 3:** Werkorder Tabs 6-9 + Status Transitie
  - Tab 6: Planning (gekoppelde planning items)
  - Tab 7: Factuur (genereer factuur vanuit werkorder)
  - Tab 8: Documenten (uploads, schaderapport)
  - Tab 9: Historie (audit log, status changes)
  - Status transitie knoppen met workflow validatie

- **Sessie 4:** FormBuilder Component
  - Schema-driven formulier generator
  - react-hook-form + zod validatie
  - Veldtypen: text, email, tel, number, select, textarea, date, checkbox, autocomplete
  - Sectie-indeling (2-koloms layout)
  - Server-side error mapping

**Week 6: Klant, Voertuig, Factuur Detail**

- **Sessie 5:** Klant Detail + Formulier
  - Route: `/klanten/:id` en `/klanten/nieuw`
  - Klantgegevens formulier (FormBuilder)
  - Gekoppelde voertuigen tabel
  - Gekoppelde werkorders tabel
  - GDPR consent toggle

- **Sessie 6:** Voertuig Detail + Formulier
  - Route: `/voertuigen/:id` en `/voertuigen/nieuw`
  - Voertuiggegevens formulier
  - VIN display, kenteken, Car-Pass integratie (zie UI_SCHEMA.md §3b)
  - KM-stand historie grafiek
  - Keurings-reminder alerting

- **Sessie 7:** Factuur Detail + PDF
  - Route: `/facturen/:id`
  - Factuurregels editor (inline tabel)
  - BTW berekening (21% / 6% / 0%)
  - Status transitie (Concept → Verstuurd → Betaald)
  - PDF preview via dompdf iframe
  - Gestructureerde mededeling (+++xxx/xxxx/xxxxx+++)

- **Sessie 8:** Dashboard Live Data
  - KPI cards met echte API data
  - Recente werkorders tabel
  - Openstaande facturen (bedrag + aantal)
  - Keuring-reminders
  - Rol-specifieke content

**Deliverables Week 5-6:**
- 4 detail-pagina's (werkorder, klant, voertuig, factuur)
- FormBuilder component (schema-driven)
- Werkorder 9-tabs volledig
- PDF factuur preview
- Live dashboard data

---

### WEEK 7-8: Operations & Backoffice

**Week 7: Planning & Timer**

- **Sessie 9:** Planning Weekoverzicht
  - Route: `/planning`
  - Weekgrid met dagen als kolommen, monteurs als rijen
  - Werkorder-items als kaarten (kleur per status)
  - @dnd-kit drag & drop om items te verplaatsen
  - Conflict detectie (optimistic locking met version veld)
  - Filter op monteur, bay, week

- **Sessie 10:** Timer Component
  - Floating timer widget (altijd zichtbaar)
  - Start/stop/pause op actieve werkorder
  - Heartbeat auto-save elke 60 seconden
  - `beforeunload` handler (waarschuw bij open timer)
  - Handmatige time entry (als fallback)

- **Sessie 11:** Voorraad + Leveranciers CRUD
  - Voorraad lijst (DataTable) + detail + formulier
  - Min-stock alerting
  - Leveranciers lijst + detail
  - Bestellingen lijst (status: BESTELD → ONTVANGEN)

**Week 8: Backoffice + Instellingen**

- **Sessie 12:** Medewerkers + Vloot
  - Medewerkers lijst + detail (uurtarief, capaciteit)
  - Vloot voertuigen lijst
  - Vervangwagen toewijzing (koppel aan werkorder)

- **Sessie 13:** Instellingen Pagina's (alleen admin)
  - Bedrijfsgegevens (naam, BTW, adres, logo)
  - BTW-tarieven configuratie
  - E-mail templates (WYSIWYG editor)
  - Automatiseringsregels (trigger-actie pairs)
  - Integraties (Google Calendar, CODA bank)

**Deliverables Week 7-8:**
- Planning weekoverzicht met drag & drop
- Timer component (real-time)
- Voorraad + leveranciers CRUD
- Medewerkers + vloot beheer
- 5 instellingen sub-pagina's

---

### WEEK 9-10: Polish, Tests & Deployment *(aangepast voor solo)*

**Week 9: Polish + Tests**

- **Sessie 14:** Error Handling & Edge Cases
  - Error boundaries op alle routes
  - Loading skeletons (al in DataTable, uitbreiden naar detail pagina's)
  - Empty states voor alle lijsten
  - Offline toast ("Geen verbinding")
  - API error mapping naar Nederlandse foutmeldingen

- **Sessie 15:** Unit Tests Kritieke Paden (target: 60%)
  - `useDataTable` hook (paginatie, sort, filter)
  - `useRBAC` hook (alle 4 rollen)
  - `api.client` (error normalization, nonce handling)
  - FormBuilder validatie (zod schema's)
  - StatusBadge rendering (alle statussen)
  - Werkorder status transitie logica

- **Sessie 16:** Performance & Accessibility
  - Bundle analyse (`npx vite-bundle-analyzer`)
  - Code splitting per route (`React.lazy`)
  - Lighthouse audit (target: >=85, was 90 maar solo realistischer)
  - Keyboard navigatie door tabellen + formulieren
  - `aria-label` op alle interactieve elementen
  - Focus management bij modals/drawers

**Week 10: Deployment + UAT**

- **Sessie 17:** Pre-productie
  - Volledige flow test: login → werkorder → factuur → PDF
  - Alle 4 rollen doorlopen (admin, receptie, monteur, boekhouding)
  - Mobile test (tablet 768px+)
  - Data backup script

- **Sessie 18:** Deployment
  - `npm run build` → copy assets → WP plugin update
  - Smoke test in productie
  - Train receptie (korte demo)
  - Monitor error logs 24 uur

**Deliverables Week 9-10:**
- Error handling compleet
- 60% test coverage op kritieke paden
- Lighthouse >=85
- Keyboard navigatie werkend
- Productie deployment
- Receptie getraind

---

### ~~WEEK 11-12: UAT & Deployment~~ → Geïntegreerd in Week 9-10

> **Solo+AI beslissing:** UAT en deployment zijn geïntegreerd in Week 9-10.
> Geen aparte 2 weken nodig — er is geen team handover, geen training decks,
> geen sprint reviews. De gebruiker (Patrick) IS de tester en deployer.
>
> De vrijgekomen tijd is buffer voor:
> - Bug fixes die uit productie komen
> - Features die in de basis-scope net niet pasten
> - Reports & Analytics (indien tijd over)
> - Planning board polish (drag & drop edge cases)

---

## RESOURCE ALLOCATION (Solo + AI)

| Wie | Wat | Wanneer |
|-----|-----|---------|
| **Patrick** | Alle development, testing, deployment | 8 weken, ~4-6 uur/dag |
| **Copilot** | Code generation, review, debugging, documentatie | Elke sessie |
| **Patrick** | UAT: test als receptie-, monteur-, boekhoudinggebruiker | Week 9-10 |
| **Patrick** | Training: zelf de app doorlopen, notities maken | Doorlopend |

**Budget:** 1 persoon x 8 weken = 8 person-weeks (was: 3.25 FTE x 12 weken = 39 person-weeks)
**Besparing:** 80% minder personeel, 33% kortere doorlooptijd — mits scope discipline.

---

## RISK MITIGATION STRATEGIES

### 1. API Backend Incomplete (P=0.3, I=0.9)

**Risico:** Backend API niet volledig geimplementeerd, frontend kan niet testen

**Mitigatie:**
- Week 1: Volledige API audit (207 endpoints test)
- Mock Server Setup: MSW (Mock Service Worker) voor frontend development

```typescript
// src/mocks/handlers.ts
import { rest } from 'msw';
export const handlers = [
  rest.get('/garage/v1/workorders', (req, res, ctx) => {
    return res(ctx.json({ items: [...mockWorkorders], total: 42 }));
  }),
];
```

- Backend Dev dedicated 2 dagen per week voor API fixes

**Trigger:** Als >10% endpoints fails -> BLOCKER, prioriteit P0

### 2. Database Schema Change (P=0.2, I=0.8)

**Risico:** Schema wijziging mid-project, TypeScript types out of sync

**Mitigatie:**
- Schema freeze vanaf Week 2 (signed off door architect + PO)
- TypeScript generator script (tools/generate-types.ts)
- Migration approval process: Propose -> Impact analysis -> Tech Lead approval -> Update types + tests -> Deploy together

**Trigger:** Ongeautoriseerde schema wijziging -> Rollback + post-mortem

### 3. Performance Issues (P=0.6, I=0.7)

**Risico:** Slow page loads, laggy interactions (Planning board, DataTable)

**Mitigatie:**
- Performance budget: Initial load <2s, DataTable render <500ms, Planning drag 60fps
- Optimization: React.memo, useCallback/useMemo, virtual scrolling, code splitting, debounce
- Monitoring: Lighthouse CI, React DevTools Profiler, Chrome Performance tab

**Trigger:** Performance budget overschreden -> Dedicated 2-dag optimization sprint

### 4. Planning Board Conflicts (P=0.7, I=0.6)

**Risico:** Twee gebruikers editen zelfde planning slot, data loss

**Mitigatie:**
- Optimistic locking: `ALTER TABLE planning_items ADD COLUMN version INT DEFAULT 1;`
- Server validatie: Return 409 on version mismatch
- Frontend conflict modal: Show current vs yours with Keep/Overwrite/Cancel actions

**Trigger:** >5 conflicts per dag -> Add real-time sync (WebSockets) in Phase 2

### 5. RBAC Security Gaps (P=0.4, I=0.9)

**Risico:** Frontend RBAC bypass, unauthorized actions

**Mitigatie:**
- Defense in depth: Frontend hides UI (UX), API validates current_user_can() (SECURITY)
- Security audit checklist: server-side capability checks, no sensitive localStorage, API nonces, role-filtered queries
- Penetration testing Week 11

**Trigger:** Security vulnerability found -> Immediate hotfix + post-mortem

### 6. Solo Burnout (P=0.5, I=0.6)

**Risico:** Patrick raakt overwerkt, motivatie daalt, kwaliteit zakt

**Mitigatie:**
- Max 4-6 uur/dag geconcentreerd werk (geen 8-uur sprints)
- Copilot doet het zware typwerk (boilerplate, repetitieve code)
- Elke sessie begint met COPILOT_MEMO.md updaten (mental reset)
- 2 weken buffer ingebouwd (plan is 8 weken, niet 10)
- Scope discipline: als iets meer dan 2 sessies kost → herevalueer of het in Phase 1 hoort

**Trigger:** 2 sessies achter op schema → scope snijden, niet harder werken

---

## SUCCESS METRICS (Solo KPIs)

| Metric | Target | Actueel | Status |
|--------|--------|---------|--------|
| Build compileert | 0 TypeScript errors | 0 errors, 942 modules | ✅ |
| Unit Tests | >=60 tests kritieke paden | 100 tests (7 files) | ✅ |
| Performance (Lighthouse) | >=85 score | Nog te meten | ⏳ |
| Bundle Size | <300KB gzip (JS + CSS) | 112 KB JS + 5.7 KB CSS gzip | ✅ |
| API Response Time | p95 <200ms | ~50-100ms lokaal | ✅ |
| Core Pages Werkend | 16 pagina's live met data | 16/16 live | ✅ |
| CRUD Flows | Werkorder + Klant + Factuur | Alle CRUD operaties werken | ✅ |
| Deployment | Productie draait zonder errors | WP plugin actief, assets live | ✅ |

---

## SESSIE WORKFLOW (Solo + AI)

### Bij sessiestart:
1. `COPILOT_MEMO.md` lezen → context ophalen
2. Todo-list bekijken → waar waren we?
3. `npm run build` → compileert alles nog?
4. Volgende taak pakken

### Tijdens sessie:
1. Copilot genereert code → Patrick reviewt in browser
2. `tsc --noEmit` na elke grote wijziging
3. Visueel testen via `npm run dev` (Vite HMR)
4. Todo-list updaten bij afronding

### Bij sessie-einde:
1. `npm run build` → moet slagen
2. COPILOT_MEMO.md updaten met status
3. Noteer blockers/vragen voor volgende sessie

---

## DELIVERABLES CHECKLIST

### Code Deliverables
- [x] Vite build config (vite.config.ts) ✅
- [x] TypeScript definitions (src/types/, 18 entities) ✅
- [x] API client layer (src/api/client.ts) ✅
- [x] RBAC system (src/hooks/useRBAC.ts) ✅
- [x] Design system (src/styles/tokens.css + global.css ~1900 regels) ✅
- [x] DataTable component (server-side pagination) ✅
- [x] 4 lijst-pagina's met live DataTable ✅
- [x] FormBuilder component (schema-driven, 12 veldtypes) ✅
- [x] Werkorder detail (CREATE/EDIT + sidebar) ✅
- [x] Klant + Voertuig + Factuur detail ✅
- [x] Planning weekoverzicht (employee×dag grid) ✅
- [x] Timer component (start/stop live counter) ✅
- [x] Instellingen pagina's (5 tabs, 550+ regels) ✅
- [x] 100 unit tests (7 bestanden, Vitest) ✅
- [x] WordPress PHP integratie (enqueue assets) ✅
- [x] Voorraad CRUD + low-stock warnings ✅
- [x] Medewerkers + Vloot beheer ✅
- [x] Leveranciers (242 records, filters) ✅
- [x] Dashboard met KPI cards (live data) ✅

### Documentatie (minimaal voor solo)
- [x] COPILOT_MEMO.md (sessie context) ✅
- [x] PROJECT_MASTERPLAN.md (dit document) ✅
- [x] UI_SCHEMA.md (wireframes) ✅
- [x] ERD.md (database schema) ✅
- [x] Inline JSDoc comments in complexe components ✅
- [ ] README.md in /admin/ (setup instructies) — nice-to-have

### Kwaliteit
- [x] TypeScript strict mode (0 errors) ✅
- [x] Bundle 112 KB gzip JS + 5.7 KB gzip CSS ✅
- [ ] Lighthouse >=85 — nog te meten
- [ ] Keyboard navigatie op tabellen + formulieren — basis aanwezig

---

## CONCLUSIE: PROJECT SUCCESS CRITERIA (Solo + AI)

Het project wordt als succesvol beschouwd wanneer:

1. **5 kernpagina's live:** Dashboard, Werkorders, Klanten, Voertuigen, Facturen
2. **CRUD werkt:** Aanmaken, bekijken, bewerken op werkorders + klanten + facturen
3. **RBAC correct:** 4 rollen (admin, receptie, monteur, boekhouding) — server + client
4. **PDF facturen:** Genereren en downloaden vanuit de app
5. **Productie draait:** Geen critical errors in eerste 48 uur
6. **Performance OK:** Lighthouse >=85, bundle <300KB gzip
7. **Tests op kritieke paden:** 60% coverage op werkorder/factuur/formulier flows

**Nice-to-have (Phase 2 als tijd over):**
- Planning board met drag & drop
- Reports & analytics
- Timer component
- Google Calendar integratie
- CODA bank import

**Timeline:** 8 weken + 2 weken buffer (23 februari → ~20 april 2026)
**Budget:** 1 persoon + AI = 8 person-weeks (was: 39 person-weeks)

---

> **PROJECT MASTERPLAN — GaragePro React Admin UI (Solo + AI)**
> Versie: 3.0 - Datum: 23 februari 2026 - Status: FASE 1-4 COMPLEET
> Aangepast: Team-plan → Solo+AI workflow, realistische scope, concrete sessie-indeling
