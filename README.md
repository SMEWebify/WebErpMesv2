# ΣEM - The ERP/MES Dedicated to Sheet Metal & Industrial Mechanics 🏭

<p align="center">
  <a href="https://github.com/SMEWebify/WebErpMesv2/blob/WEM-2.0/README.md">English</a> •
  <a href="https://github.com/SMEWebify/WebErpMesv2/blob/WEM-2.0/docs/README.fr.md">Français</a>
</p>

<p align="center">
  <a href="https://github.com/SMEWebify/WebErpMesv2/stargazers"><img src="https://img.shields.io/github/stars/SMEWebify/WebErpMesv2?style=social" alt="Stars"></a>
  <a href="https://github.com/SMEWebify/WebErpMesv2/network/members"><img src="https://img.shields.io/github/forks/SMEWebify/WebErpMesv2?style=social" alt="Forks"></a>
  <a href="https://github.com/SMEWebify/WebErpMesv2/issues"><img src="https://img.shields.io/github/issues/SMEWebify/WebErpMesv2" alt="Issues"></a>
  <a href="https://github.com/SMEWebify/WebErpMesv2/blob/WEM-2.0/LICENSE"><img src="https://img.shields.io/github/license/SMEWebify/WebErpMesv2" alt="License"></a>
  <a href="https://github.com/SMEWebify/WebErpMesv2"><img src="https://img.shields.io/github/downloads/SMEWebify/WebErpMesv2/total" alt="Downloads"></a>
</p>

<p align="center">
  🌐 <b><a href="https://nest2prod-erp.com/">nest2prod-erp.com</a></b> — hosted offer, support and demo by Nest2Prod
</p>

<img width="1904" height="952" alt="image" src="https://github.com/user-attachments/assets/90853ec1-59dd-4a9c-9d90-3477103fa8cc" />


## 🎯 Why ΣEM for your workshop?

Designed **by sheet metal and mechanical professionals, for professionals**, ΣEM answers the specific challenges of your trade:

### 🔧 Your activity
- **Industrial sheet metal**: bending, laser/plasma cutting, punching, welding
- **Precision mechanics**: turning, milling, grinding
- **Mold manufacturing**: design, machining, fitting
- **Industrial subcontracting**: multi-customer management, varied series

### 💡 Your day-to-day problems solved

| Problem | ΣEM Solution |
|----------|-------------|
| 📋 **Complex quotes** with many operations | Detailed BOMs, machining routings, automatic time/cost calculation |
| ⏱️ **Real-time production tracking** not possible | Live dashboard, shop-floor time tracking, progress by work order |
| 📦 **Raw material management** (sheets, bars, tubes) | Stock by dimensions, material traceability, replenishment proposals |
| 🔄 **Chaotic shop planning** | ASAP scheduling with finite capacity, priority management, machine load |
| 📊 **Unclear project profitability** | Actual vs. forecast cost tracking, margin analysis per order |
| 🚚 **Limited customer/supplier traceability** | Full history, attached documents, technical notes |

## ✨ Specialized business features

### 🏭 Production Module (MES)
- **Machining routings**: define operations (cutting, bending, welding, machining...)
- **Bills of Materials (BOM)**: raw materials, components, sub-assemblies
- **Shop planning**: ASAP scheduling with finite capacity, inter-operation delays
  (global setting or per operation pair, in shop hours), load per machine/work center
- **Work orders**: automatic generation from quotes
- **Production time tracking**: real-time tracking by operation
- **Quality control**: control sheets, non-conformities

### 🛠️ Tooling
- **Press brake punch designer**: parametric profile or manufacturer library, bent-part
  simulation, PDF export, browsable press brake tooling catalog
- **Turning tool configurator** (ISO 5608 / 6261 / 1832): code assembled step by step,
  holder ↔ insert compatibility check, optional creation of the matching stock item
- **Tool stock**: each tool can be linked to the stock item that carries its quantity and minimum

### 📋 Sales Management
- **Detailed quotes**: multiple lines, options, variants
- **Cost calculation**: material + labor + subcontracting
- **Opportunity tracking**: from lead to delivery
- **Order acknowledgments** sent to the customer
- **Multi-currency** and multi-language support
- **Customer history**: all orders at a glance

### 📦 Inventory & Procurement
- **Dimension-based management**: Sheet 2000x1000x3mm, Tube Ø50x3...
- **Traceability**: batches, serial numbers, material certificates attached to documents
- **Stock movements**: receipts, issues, transfers, weighted average cost (CUMP)
- **Physical inventory**: guided counting, valued summary, variance table
- **Replenishment**: minimum + reserved needs − stock − on order, one draft purchase order per supplier
- **Suppliers**: pricing, lead times, evaluation

### 💰 Accounting & Invoicing
- **Invoicing**: invoices, credit notes, returns
- **VAT**: multi-rate management
- **Payments**: settlement tracking
- **Analytics**: profitability by project, customer, period
- **Email**: SMTP configured from the application, sending log, PDF attached automatically

### 👥 Human resources
- **Leave balances** per employee, leave type and reference period (CP, RTT, time off in lieu...)
- **Absence requests** with an approval workflow
- **Payroll export** (CSV / XLSX): absences, clocked hours and production hours per employee,
  in a neutral format that any payroll software can map
- **Skills matrix**: authorizations per employee and per machine, with expiry tracking
- **Employee file**: confidential documents (contract, payslips, certificates) restricted to
  the employee and HR

### 🗂️ Document management with built-in CAD viewers
- **Unified attachments**: products, quotes, orders, delivery notes, invoices, purchases,
  non-conformities, stock movements, companies and opportunities share one file store
- **Private storage**: files live outside the web root and are served through authenticated routes
- **Viewers loaded on demand** (opening a PDF never downloads the 3D engine):
  - **3D meshes**: STL, OBJ, PLY, 3MF, glTF (three.js)
  - **3D CAD**: STEP, IGES, BREP via OpenCascade compiled to WebAssembly — no server-side converter
  - **2D CAD**: DXF, plus PDF, images and spreadsheets

### 🔧 Maintenance (CMMS) & shop floor
- **Maintenance plans and work orders** per machine
- **Andon alerts**: real-time escalation from the shop floor
- **Shop reports**: booked vs. estimated time, scrap, machine load
- **Kanban and GTD boards**, Gantt chart, machine load planning
- **Nesting**: preparation screen by cutting resource, material and thickness — nesting computation available in the commercial edition
- **Attendance and energy consumption tracking**

### ✅ Quality, EHS & compliance
- **Non-conformities**, control plans (ballooning of drawings), in-process inspection and first article inspection reports, audit planner, FMEA
- **Control device calibration** with automatic alerts
- **EHS**: incidents, risks, trainings, regulatory conformities
- **GDPR**: soft deletes, activity log, anonymization service, data export and erasure,
  automatic weekly purge, self-service requests

### 🔌 Integrations & automation
- **Electronic invoicing** (French 2026 reform): Factur-X / EN 16931 output, PDP gateway with
  SUPER PDP and Qonto drivers — invoice issuing and lifecycle tracking, supplier invoice inbox
  matched against purchase receipts, statuses reported back to suppliers, directory lookup
- **FEC export** for French accounting
- **Nest2Prod**: order push and sheet stock synchronization
- **LDAP / Active Directory** user import
- **REST API** (Laravel Sanctum) for third-party software: tokens created per user with
  scoped capabilities and an expiry date, safe quote upserts (external reference,
  `Idempotency-Key`), cursor-paginated reads with `updated_since`, signed outgoing webhooks
  (quotes, orders, delivery notes, invoices) — guide in [docs/API.md](docs/API.md) (French),
  OpenAPI description in [docs/openapi.json](docs/openapi.json)
- **Integrated AI assistant**
- **Automatic backups** (spatie/laravel-backup) and **Laravel Pulse** application monitoring


## 💼 Industry use cases

### Example 1: Fine sheet metal workshop
**Context**: 15 people, bending + laser cutting + welding

**ΣEM usage**:
- Quotes with detailed routings (laser → deburring → bending → welding)
- Planning across 3 press brakes and 2 lasers
- Sheet stock management by format and thickness
- Real-time tracking of work orders in progress

**Goal**: faster planning, less dormant stock

### Example 2: Precision mechanics
**Context**: Automotive subcontracting, medium series

**ΣEM usage**:
- BOMs with certified raw materials
- Machining routings (turning → milling → heat treatment → grinding)
- Integrated quality control (inspection sheets per work order)
- Full traceability from material to finished part

**Goal**: traceability records ready for an ISO 9001 audit

### Example 3: Mold manufacturer
**Context**: Plastic injection molds, complex projects

**ΣEM usage**:
- Multi-phase quotes (study, roughing, finishing, trials)
- Subcontracting management (heat treatments, polishing)
- Real-time project profitability tracking
- Centralized technical documentation

**Goal**: better cost control, on-time delivery


## 🎬 See ΣEM in action

### 📺 Demo
**[Book a demo on nest2prod-erp.com](https://nest2prod-erp.com/)** — or install it locally in a few minutes (see [Quick installation](#-quick-installation) below).

### 🎥 Presentation video

https://github.com/user-attachments/assets/200e1322-ae60-4270-aa9c-0a28e5ca737a

<img width="1877" height="831" alt="image" src="https://github.com/user-attachments/assets/21b92345-46ad-4af2-9f3a-b38d601eb091" />


## 🚀 Quick installation

### Option 1: Docker (Recommended) 🐳

Start in **3 minutes**:

```bash
git clone https://github.com/SMEWebify/WebErpMesv2.git
cd WebErpMesv2
cp .env.example .env
docker compose up --build
```

The first start installs dependencies, builds the front-end assets and runs the
migrations: wait for `All is ready !!!` in the `wem-dev` logs.

➡️ Access http://localhost:45060

### Option 2: Local installation 💻

```bash
# Clone and configure
git clone https://github.com/SMEWebify/WebErpMesv2.git
cd WebErpMesv2
cp .env.example .env

# Install dependencies
composer install
npm install

# Configure the application
php artisan key:generate
php artisan migrate --seed

# Run
npm run dev
php artisan serve
```

➡️ Access http://localhost:8000

> 📚 **Detailed guides**: 
> - [Development setup](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-dev))
> - [Production deployment](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-production))

### ⚙️ Post-Installation Configuration

**Important**: Before adding lines to a quote, configure:

1. **Default VAT**: Go to **Accounting → VAT** and mark an item as default
2. **Default Unit**: Go to **Methods → Units** and mark an item as default

Without these settings, you cannot add lines to quotes.

<img width="1903" height="947" alt="image" src="https://github.com/user-attachments/assets/8a51c3da-1dc8-4c55-91dc-f86a23f4b9d8" />


## 🏗️ Technical architecture

### Modern technology stack
```
WebErpMesv2/
├── app/
│   ├── Http/Controllers/    # API and web controllers (quotes, production, CRM)
│   ├── Models/              # Business entities (orders, products, stocks)
│   └── Services/            # Business logic (stock, files, integrations, GDPR)
├── database/
│   └── migrations/          # Database schemas (BOMs, routings, stock movements)
├── resources/
│   ├── js/                  # React components
│   └── views/               # Blade templates
├── tests/                   # Test suite
└── docker/                  # Docker configuration
```

**Key Technologies**:
- **Backend**: Laravel 13, PHP 8.4+
- **Frontend**: React 19 (rich components), Blade (layout/shell), Alpine.js (micro-interactions)
- **Bundler**: Vite
- **UI**: AdminLTE 4 / Bootstrap 5.3 — light, dark and "pro" modes, 18 themes and a primary colour chosen by each user (Profile → Appearance)
- **Database**: MySQL/PostgreSQL
- **Cache & queues**: Redis
- **Real-time**: Laravel Echo
- **2D/3D viewers**: three.js, occt-import-js (OpenCascade WASM), dxf-parser
- **DevOps**: Docker, Nginx

> Livewire and Vue.js have been removed: rich screens are React components mounted from Blade shells.

### 🧪 Tests

Run the complete test suite:

```bash
php artisan test
```

Run specific tests:

```bash
php artisan test --filter TestName
```

## 🛠️ Custom Artisan Commands (Specific Artisan Commands)

These commands are defined in this repository and complement the default Laravel tooling.

| Command | Description | Example |
| --- | --- | --- |
| `php artisan wem:diagnostics` | Check common local setup requirements (PHP version, extensions, app key, cache/storage permissions, Redis, DB, broadcasting). | `php artisan wem:diagnostics` |
| `php artisan wem:files:import` | One-shot migration of legacy `public/` attachments into the private file store. `--dry-run`, `--skip-move`. | `php artisan wem:files:import --dry-run` |
| `php artisan wem:n2p:push-order {orderId} {--sync}` | Push a specific order to Nest2Prod (sync option bypasses the queue). `--open [--dry-run] [--force]` re-sends every order already sent and not fully delivered. | `php artisan wem:n2p:push-order 123 --sync` |
| `php artisan wem:n2p:sync-sheet-stock` | Replay raw sheet receipts to Nest2Prod (catch-up or initial setup). `--days=30`, `--sync`. | `php artisan wem:n2p:sync-sheet-stock --days=7` |
| `php artisan wem:esign:sync` | Re-read pending DocuSign envelopes (quotes, derogations): file the signed document and update the record. | `php artisan wem:esign:sync` |
| `php artisan wem:sharepoint:sync` | Queue the SharePoint copy of GED files not copied yet. `--failed`, `--dry-run`. | `php artisan wem:sharepoint:sync --dry-run` |
| `php artisan wem:nest2bend:refresh` | Re-read the NEST2BEND subscription state (Integrations card, "Simulate" buttons). | `php artisan wem:nest2bend:refresh` |
| `php artisan wem:pdp:sync` | E-invoicing: sync issued invoice statuses and receive supplier invoices (required for platforms without webhooks). `--tenant=`, `--events`, `--inbound`. | `php artisan wem:pdp:sync --inbound` |
| `php artisan wem:pdp:directory` | E-invoicing directory: list/open/close our receiving line, look up a customer's billing address by SIREN or name. `--open=`, `--date=`, `--close=`, `--lookup=`, `--search=`. | `php artisan wem:pdp:directory --lookup=123456789` |
| `php artisan wem:pdp:seed-sandbox` | **Dev only.** Write the SUPER PDP sandbox identity (overwrites the company identity). `--force`. | `php artisan wem:pdp:seed-sandbox` |
| `php artisan hr:recompute-absence-days` | Recompute the day cost of every absence request (after a leave-balance migration or a public-holiday change). `--dry-run`. | `php artisan hr:recompute-absence-days --dry-run` |
| `php artisan preorders:scan-output` | Scan the output folder and import CSV files as pre-orders. `--path=`, `--pattern=`, `--done-path=`. | `php artisan preorders:scan-output` |
| `php artisan stock:recalculate-cump` | Recompute the full weighted-average-cost history for every product location. `--dry-run`. | `php artisan stock:recalculate-cump --dry-run` |
| `php artisan stock:rebuild-reservations` | Rebuild stock reservations for purchased components. `--product=`. | `php artisan stock:rebuild-reservations` |
| `php artisan quality:dispatch-calibration-alerts` | Notify responsible users when quality control device calibration is due or overdue. | `php artisan quality:dispatch-calibration-alerts` |
| `php artisan gmao:generate-work-orders` | Create the preventive maintenance work orders of the plans that are due (automatic generation enabled). `--dry-run`. | `php artisan gmao:generate-work-orders --dry-run` |
| `php artisan wem:orders:backfill-promised-dates` | **Run once after deployment.** Fill the promised delivery date of existing order lines. `--dry-run`. | `php artisan wem:orders:backfill-promised-dates --dry-run` |
| `php artisan wem:orders:calculated-price-lines` | **Read-only.** List order lines still using the calculated price. `--all`. | `php artisan wem:orders:calculated-price-lines` |
| `php artisan wem:purchases:backfill-line-totals` | **Run once after deployment.** Recompute the stored totals of purchase lines. `--dry-run`. | `php artisan wem:purchases:backfill-line-totals --dry-run` |
| `php artisan wem:purchases:fix-swapped-contacts` | **Run once after deployment.** Swap back contact and address on purchase orders and quotations created with them inverted. `--dry-run`. | `php artisan wem:purchases:fix-swapped-contacts --dry-run` |
| `php artisan emails:send-auto-reports` | Send scheduled automatic email reports based on user preferences. | `php artisan emails:send-auto-reports` |
| `php artisan ldap:import-users` | Import LDAP users into the Laravel database. | `php artisan ldap:import-users` |
| `php artisan rgpd:export-contact {id}` | Export every piece of data held about a contact as JSON (GDPR art. 20). | `php artisan rgpd:export-contact 42` |
| `php artisan rgpd:erase-contact {id}` | Handle a GDPR erasure request for a B2B contact. | `php artisan rgpd:erase-contact 42` |
| `php artisan rgpd:purge` | Purge personal data past its retention period (expired tokens, old email logs, soft-deleted records). A person or third party cited by an approval, a document or the activity log is anonymised and kept. | `php artisan rgpd:purge` |
| `php artisan wem:activitylog:clean` | Purge the activity log according to each log's retention (access log 365 days, changes and approvals kept forever by default). `--dry-run`. | `php artisan wem:activitylog:clean --dry-run` |
| `php artisan wem:nesting:seed-svg` | Attach demo nesting vectors to order lines. `--count=`, `--force`. | `php artisan wem:nesting:seed-svg` |
| `php artisan loadtest:seed` | Generate a realistic dataset for load testing. `--scale=`. | `php artisan loadtest:seed --scale=0.5` |

### ⏱️ Scheduled tasks & queue

The scheduler (`routes/console.php`) drives the daily backups (`backup:run`, `backup:clean`,
`backup:monitor`), the e-invoicing sync and the e-signature sync every 15 minutes
(`wem:pdp:sync`, `wem:esign:sync`), the daily preventive maintenance work orders
(`gmao:generate-work-orders`, 06:00) and NEST2BEND subscription check
(`wem:nest2bend:refresh`, 05:40), the daily removal of expired API tokens
(`sanctum:prune-expired`, 03:30, one week after expiry), the daily cleanup of the integration
exchange log (`wem:integrations:prune-deliveries`, 03:40, 30 days), the weekly GDPR purge (`rgpd:purge`)
and the monthly activity-log cleanup (`wem:activitylog:clean`). Register it once on the server:

```
* * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
```

On Windows, run `php artisan schedule:run` every minute from the Task Scheduler, and keep the
queue worker alive as a service (NSSM, for example).

A queue worker is required for asynchronous work (emails, integrations, outgoing webhooks,
exports):

```bash
php artisan queue:work redis --sleep=3 --tries=3
```

> Note: do **not** run `php artisan route:cache` — it freezes the locale resolved at cache
> time and breaks the localized routes.

Web pages of other sites that call the API from the browser must be listed in
`CORS_ALLOWED_ORIGINS` (comma-separated origins, empty by default). Server-to-server calls are
not affected.

## 🤝 Contribute to the project

ΣEM is **open source**! Your domain expertise is valuable.

### 🌟 How to help?

**Developers**:
- Fix bugs → [`good first issue`](https://github.com/SMEWebify/WebErpMesv2/labels/good%20first%20issue)
- Add features → see [Roadmap](ROADMAP.md)
- Improve documentation → [Contributing Guide](CONTRIBUTING.md)

**Industry professionals**:
- Test and provide feedback
- Propose domain improvements
- Share your use cases
- Translate the interface

### Development Workflow

```bash
# Fork the repository and clone it
git clone https://github.com/YOUR_USERNAME/WebErpMesv2.git

# Create a feature branch
git checkout -b feature/amazing-feature

# Make your changes and commit
git commit -m "Add amazing feature"

# Push and create a Pull Request
git push origin feature/amazing-feature
```

## 👥 Contributors

Thanks to everyone who keeps this project alive!

<table>
  <tr>
    <td align="center">
      <a href="https://github.com/SMEWebify">
        <img src="https://github.com/SMEWebify.png" width="100px;" alt="SMEWebify"/>
        <br />
        <sub><b>SMEWebify</b></sub>
      </a>
      <br />
      <sub>Creator & Lead Maintainer</sub>
      <br />
      <sub>1,225+ commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/sunxiaoguang">
        <img src="https://github.com/sunxiaoguang.png" width="100px;" alt="sunxiaoguang"/>
        <br />
        <sub><b>sunxiaoguang</b></sub>
      </a>
      <br />
      <sub>Core Contributor</sub>
      <br />
      <sub>11 commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/saosangmo">
        <img src="https://github.com/saosangmo.png" width="100px;" alt="saosangmo"/>
        <br />
        <sub><b>saosangmo</b></sub>
      </a>
      <br />
      <sub>Active Contributor</sub>
      <br />
      <sub>8 commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/RobertoBochet">
        <img src="https://github.com/RobertoBochet.png" width="100px;" alt="RobertoBochet"/>
        <br />
        <sub><b>RobertoBochet</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>3 commits</sub>
    </td>
  </tr>
  <tr>
    <td align="center">
      <a href="https://github.com/globalcitizen">
        <img src="https://github.com/globalcitizen.png" width="100px;" alt="globalcitizen"/>
        <br />
        <sub><b>globalcitizen</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>1 commit</sub>
    </td>
    <td align="center">
      <a href="https://github.com/nedlir">
        <img src="https://github.com/nedlir.png" width="100px;" alt="nedlir"/>
        <br />
        <sub><b>nedlir</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
    </td>
    <td align="center">
      <a href="https://github.com/amir13861010">
        <img src="https://github.com/amir13861010.png" width="100px;" alt="amir13861010"/>
        <br />
        <sub><b>amir13861010</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>1 commit</sub>
    </td>
    <td align="center">
      <a href="https://github.com/Lumpe1975">
        <img src="https://github.com/Lumpe1975.png" width="100px;" alt="Lumpe1975"/>
        <br />
        <sub><b>Lumpe1975</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>7 commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/SMEWebify/WebErpMesv2/graphs/contributors">
        <img src="https://via.placeholder.com/100x100/4a5568/ffffff?text=%2B1" width="100px;" alt="More contributors"/>
        <br />
        <sub><b>+1 more</b></sub>
      </a>
      <br />
      <sub><a href="https://github.com/SMEWebify/WebErpMesv2/graphs/contributors">See all →</a></sub>
    </td>
  </tr>
</table>

### Want to be featured here?

Check our [Contributing Guide](CONTRIBUTING.md) and make your first contribution!

### 🛡️ Security researchers

Thanks to the researchers who reported vulnerabilities responsibly. Each report made ΣEM safer for every workshop running it.

| Researcher | Advisories |
|---|---|
| [@redhotchilihacker1](https://github.com/redhotchilihacker1) | [GHSA-cqq2-7c22-p2gg](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-cqq2-7c22-p2gg), [GHSA-cvm4-63hj-966j](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-cvm4-63hj-966j), [GHSA-8fp9-7236-m69r](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-8fp9-7236-m69r), [GHSA-fp5p-mpqh-7fvx](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-fp5p-mpqh-7fvx), [GHSA-rqxq-q992-xj2h](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-rqxq-q992-xj2h) |
| [@DifficultSnow](https://github.com/DifficultSnow) | [GHSA-c2xh-26jp-56fx](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-c2xh-26jp-56fx) |
| [@sec-reex](https://github.com/sec-reex) | [GHSA-5x85-8gmm-7v5w](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-5x85-8gmm-7v5w) |
| [@germadarangalvarez-ops](https://github.com/germadarangalvarez-ops) | [GHSA-chhq-7p67-2ff9](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-chhq-7p67-2ff9) (CVE-2026-49827) |
| [@nedlir](https://github.com/nedlir) | [GHSA-pp68-5pc2-hv7w](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-pp68-5pc2-hv7w) (CVE-2026-22788), [GHSA-64rv-f829-x6m4](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-64rv-f829-x6m4) (CVE-2026-22789) |
| [@Lumpe1975](https://github.com/Lumpe1975) | [GHSA-9r9x-268j-qjwv](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-9r9x-268j-qjwv), [GHSA-4424-c6rm-xgq2](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-4424-c6rm-xgq2) |
| [@tsurutanmen](https://github.com/tsurutanmen) | [GHSA-h835-gmf4-5rhj](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-h835-gmf4-5rhj) |
| [@arpitjain099](https://github.com/arpitjain099) | [GHSA-gjf3-jqcj-wpwf](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-gjf3-jqcj-wpwf) |
| [@aplaton216](https://github.com/aplaton216) | [GHSA-xc5j-gjjv-phcm](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-xc5j-gjjv-phcm) |
| [@HLMLSAMDO](https://github.com/HLMLSAMDO) | [GHSA-2cj6-8m44-xw88](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-2cj6-8m44-xw88), [GHSA-4fxm-cprv-pjr2](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-4fxm-cprv-pjr2) |
| [@TateYdq](https://github.com/TateYdq) | [GHSA-67wp-xvm6-76r6](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-67wp-xvm6-76r6) |
| [Ugur Celik](https://uc.surf) | [GHSA-67wp-xvm6-76r6](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-67wp-xvm6-76r6) |
| [@lalss-dev](https://github.com/lalss-dev) (PT Akar Mitra Integritas) | [GHSA-vrqv-m529-8mx9](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-vrqv-m529-8mx9), [GHSA-jq2h-p989-qjv9](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-jq2h-p989-qjv9) |

Found a vulnerability? Please report it privately, see [SECURITY.md](SECURITY.md).


## 📊 Project Stats

- ⭐ **220+** Stars
- 🍴 **99** Forks
- 👥 **8+** Active Contributors
- 📝 **2,800+** Commits
- 🎉 **30** Releases (latest: v3.3.1)
- 🧪 **320+** PHPUnit test files and **70+** Vitest test files
- 📦 **Open Source** under the LGPL v3 License

## 📚 Documentation

- 📖 [User Guide](https://github.com/SMEWebify/WebErpMesv2/wiki)
- 🔧 [Development Setup](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-dev))
- 🚀 [Production Deployment](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-production))
- 🏗️ [Architecture Overview](ARCHITECTURE.md)
- 🤝 [Contributing Guide](CONTRIBUTING.md)
- 🔒 [Security Policy](SECURITY.md)

## 🗺️ Roadmap

Check our [roadmap](ROADMAP.md) to see what's coming next and how you can help!

**Current priorities:**
- 🧪 Test coverage improvement (backend business rules with PHPUnit, React screens with Vitest)
- 📚 Complete API documentation ([docs/API.md](docs/API.md))
- 📦 Stock: projected-stock curve, low-stock notifications
- 🐳 Multi-tenant Docker deployment (one container + one database per customer)

## 💬 Support & Community

- 💭 [GitHub Discussions](https://github.com/SMEWebify/WebErpMesv2/discussions) - Questions, ideas, feedback
- 🐛 [Issue Tracker](https://github.com/SMEWebify/WebErpMesv2/issues) - Bugs and feature requests
- 📧 [Email](mailto:contact@nest2prod.com) - Direct support
- 🌐 [nest2prod-erp.com](https://nest2prod-erp.com/) - Hosted offer, support and demo

## 📄 License

Since **v2.2.0**, the project is licensed under the **GNU LGPL v3 or later** - See [LICENSE](LICENSE), [COPYING](COPYING) and [NOTICE](NOTICE).
Releases up to v2.1.0 were published under the MIT License and remain available under it.
The Nest2Prod name and logos are trademarks and are not covered by the code license - See [TRADEMARKS.md](TRADEMARKS.md).

You are free to:
- ✅ Use it commercially, including internally and for your customers
- ✅ Modify the code
- ✅ Distribute it, as long as you provide the source of your changes to the code itself
- ✅ Build separate extensions under the license of your choice

## 🙏 Acknowledgements

Thanks to:
- All our [contributors](https://github.com/SMEWebify/WebErpMesv2/graphs/contributors)
- The workshops that test and provide feedback
- The Laravel and React communities
- Everyone who starred ⭐ the project

---

## 🏭 Built for industry, by industry

ΣEM was born from hands-on experience in industrial sheet metal. Every feature meets a real workshop need.

**Are you a sheet metal worker, mechanic, machinist?**  
Your feedback is invaluable to improve the tool → [Contact us](mailto:contact@nest2prod.com)

**Are you a developer passionate about industry?**  
Join us → [Contributing Guide](CONTRIBUTING.md)

---

<p align="center">
  <b>Made with ❤️ for sheet metal and mechanical professionals</b>
  <br />
  <br />
  <a href="https://github.com/SMEWebify/WebErpMesv2/stargazers">⭐ Star the project</a> •
  <a href="https://github.com/SMEWebify/WebErpMesv2/fork">🍴 Fork</a> •
  <a href="CONTRIBUTING.md">🤝 Contribute</a> •
  <a href="https://nest2prod-erp.com/">🌐 nest2prod-erp.com</a>
</p>
