<p align="center">
  <img src="public/assets/admin/img/lyvo-mark.svg" alt="Lyvo Logo" width="88" height="88" />
</p>

<h1 align="center">Lyvo – Multi-Vendor Dashboard</h1>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square" alt="PHP 8.1+" />
  <img src="https://img.shields.io/badge/Laravel-10-FF2D20?style=flat-square" alt="Laravel 10" />
  <img src="https://img.shields.io/badge/MySQL-8-4479A1?style=flat-square" alt="MySQL" />
  <img src="https://img.shields.io/badge/License-MIT-green?style=flat-square" alt="MIT License" />
</p>

A comprehensive multi-vendor administration dashboard built with **Laravel 10**, designed as a centralized platform for managing vendors, products, users, roles, permissions, categories, collections, bulk imports, external synchronization, and application appearance.

The application ships with a session-based bilingual admin panel (**English / Arabic**, LTR and RTL), a **JWT-authenticated REST API**, role-based access control via **Laratrust**, and a **custom design system** with a live appearance customizer.

---

## Table of Contents

- [Project Screenshots](#-project-screenshots)
- [Key Features](#-key-features)
- [Tech Stack](#-tech-stack)
- [Tools & Utilities](#-tools--utilities)
- [Development Rules & Conventions](#-development-rules--conventions)
- [Development Methodology: Agile & Waterfall](#-development-methodology-agile--waterfall)
- [Use Case Diagrams](#-use-case-diagrams)
- [System Architecture & Data Model](#-system-architecture--data-model)
- [Project Structure](#-project-structure)
- [Installation & Setup](#-installation--setup)
- [Important Routes & API Endpoints](#-important-routes--api-endpoints)
- [Security](#-security)
- [Testing & Quality Checks](#-testing--quality-checks)
- [Credits](#-credits)
- [License](#-license)

---

## 📸 Project Screenshots

Visual previews of the dashboard screens are stored in [`screenshots/`](screenshots/). They follow the project's design tokens (Indigo `#4f46e5`, dark sidebar `#111827`, light surface `#f4f6fb`).

> **Replacing with real captures:** Run the app, capture your browser at 1440px width, and drop the PNG files into `screenshots/` (e.g. `dashboard.png`), then update the image paths below.

### Dashboard Overview
![Dashboard Overview](screenshots/dashboard.svg)

### Vendors Management
![Vendors Management](screenshots/vendors.svg)

### Products Catalog
![Products Catalog](screenshots/products.svg)

### Roles & Permissions
![Roles and Permissions](screenshots/roles-permissions.svg)

### Product Import & External Sync
![Product Import and External Sync](screenshots/import-sync.svg)

### Settings & Appearance Customizer
![Settings and Appearance](screenshots/settings-appearance.svg)

---

## ✨ Key Features

### 🔐 Authentication & Security
- Secure admin login and logout using the `user` session guard.
- JWT-based authentication for API endpoints using the `user_api` guard.
- User registration and login through REST API.
- Protected API routes via `checkJWTTokenMiddelware:user_api`.
- Password change and profile management (web and API).
- Permission middleware (`permissionMiddleware`) and `vendor.active` guard for dashboard routes.

### 👥 User Management
- Create, view, update, and delete users.
- Assign Laratrust roles to users.
- Manage user profiles and profile images (Spatie Media Library).
- Track user activities through Activity Logs.
- Export user data to JSON / Excel via Yajra DataTables Buttons.

### 🛡️ Roles & Permissions
- Dynamic role management backed by Laratrust.
- Permission matrix declared in `config/global.php` as `{action}-{module}` (e.g. `read-users`, `create-products`, `rollback-product-imports`).
- Assign multiple permissions to different roles; Super Admin bypasses permission checks.
- Permission-aware sidebar and footer links.

### 🏪 Multi-Vendor & Catalog Management
- Full CRUD for vendors with vendor codes, contact details, country, and active status.
- Bulk vendor import with preview, CSV template download, and export.
- Full CRUD for products with SKU, pricing, stock, low-stock threshold, status, and vendor assignment.
- Bilingual product, category, collection, and parent-collection translations (`astrotomic/laravel-translatable`).
- Hierarchical parent collections → collections → categories taxonomy (`staudenmeir/laravel-adjacency-list`).
- Product images and videos management plus image processing/resizing (Intervention Image).

### 📥 Import, Rollback & External Sync
- CSV / external product imports processed through the **database queue** with progress polling.
- Per-row change tracking (`product_import_items`, `product_import_changes`) and one-click **rollback** of an import batch.
- External vendor/product sync endpoints with preview before import.

### 🌍 Multi-Language Support
- Arabic and English language support (`mcamara/laravel-localization`).
- RTL and LTR layout compatibility using logical CSS properties.
- Localized dashboard routes (`/en/dashboard/...`, `/ar/dashboard/...`).
- Translatable category, collection, and product content.

### ⚙️ Application Settings & Appearance
- Manage store name, logo, phone, description, date formats, and time zones.
- Configure the low-stock alert threshold.
- Live Appearance Customizer: 7 color presets + custom hex color, 3 sidebar styles, 4 UI styles, and EN/AR font selectors, persisted in the `settings` table.

### 📊 Data & Notifications
- Dynamic server-side Yajra DataTables with AJAX loading, search, and filtering.
- Database notifications with a feed and "mark as read" actions.
- Activity tracking for important operations.
- Real-time broadcasting via Beyond Code Laravel WebSockets (Pusher-compatible).

---

## 🛠️ Tech Stack

### Backend
| Technology | Version | Purpose |
|---|---|---|
| PHP | `^8.1` | Backend programming language |
| Laravel Framework | `^10.0` | MVC application framework |
| MySQL / MariaDB | 8+ | Relational database |
| tymon/jwt-auth | `^2.1` | JWT authentication for the API |
| Laratrust | `^7.1` | Roles and permissions (RBAC) |
| mcamara/laravel-localization | `^1.7` | Localized routes and locale switching |
| astrotomic/laravel-translatable | `^11.12` | Translatable Eloquent attributes |
| staudenmeir/laravel-adjacency-list | `^1.0` | Recursive hierarchical taxonomy |
| Spatie Media Library | `^10.15` | Media/model attachment management |
| Intervention Image | `^2.7` | Image upload processing and resizing |
| Yajra DataTables Oracle | `^10.8` | Server-side DataTables |
| Yajra DataTables Buttons | `9.0` | Export buttons (JSON, Excel, CSV, PDF) |
| Beyond Code Laravel WebSockets | `^1.14` | Self-hosted Pusher-compatible WebSocket server |
| Laravel Sanctum | `^3.2` | Token infrastructure (installed) |
| Guzzle HTTP | `^7.0` | Outgoing HTTP requests for external sync |

### Frontend
| Technology | Purpose |
|---|---|
| Blade Templates | Server-side view rendering |
| AdminLTE-style markup + custom `theme.css` / `theme.js` | Dashboard UI shell and design system |
| Bootstrap 4 | Responsive grid and base components |
| JavaScript / jQuery / Axios | DOM manipulation and AJAX/API requests |
| DataTables | Interactive server-side tables |
| Lodash | JavaScript utility helpers |
| Summernote | Rich-text editor with image upload |
| Laravel Mix 6 | Webpack-based asset compilation |

### Development & Testing
| Tool | Purpose |
|---|---|
| Composer | PHP dependency management |
| npm | Frontend dependency management |
| PHPUnit (`^9.5`) / `php artisan test` | Automated test suite |
| Faker, Mockery, Collision, Ignition | Test data, mocking, and error reporting |
| Laravel Debugbar | Local request/query debugging |
| StyleCI (`.styleci.yml`, Laravel preset) | PHP code style |
| phpDocumentor (`reports/`) | Generated API documentation |
| Git & GitHub | Version control |
| lerd (`.lerd.yaml`) | Local PHP/MySQL/worker environment |

---

## 🧰 Tools & Utilities

| Tool / Command | Description |
|---|---|
| `composer install` | Install PHP dependencies and discover packages |
| `npm install` / `npm run dev` / `npm run prod` | Install and compile frontend assets |
| `php artisan key:generate` | Generate `APP_KEY` |
| `php artisan jwt:secret` | Generate `JWT_SECRET` for API tokens |
| `php artisan migrate --seed` | Create schema and seed roles, users, settings, vendors, taxonomy |
| `php artisan serve` | Start the local Laravel development server |
| `php artisan queue:work` | Process queued import/sync jobs |
| `php artisan schedule:work` | Run scheduled tasks |
| `php artisan websockets:serve` | Start the WebSocket server on port `6001` |
| `php artisan test` | Run the PHPUnit test suite |
| `run.php` / `run.sh` / `run.bat` / `run.command` / `run.desktop` | One-click local launcher (see [Installation](#-installation--setup)) |
| `lerd start`, `lerd queue:start`, `lerd schedule:start` | Local environment services and workers |
| `AI_GUIDE.md`, `guides.md` | Internal CRUD, design system, and architecture guides |

---

## 📐 Development Rules & Conventions

### 1. Adding a New CRUD Module (mandatory checklist)
Every new module must include all of the following:
1. **Migration** in `database/migrations/`.
2. **Model** in `app/Models/` with relationships and fillable fields.
3. **Permission entry** in `config/global.php` under `config('global.roles')` using `{action}-{module}` naming; `LaratrustSeeder` generates the permission rows.
4. **Controller** in `app/Http/Controllers/Dashboard/`, guarded with `permissionMiddleware:{action}-{module}`.
5. **Views** (`index`, `create`, `edit`, and `filter` when needed) under `resources/views/Dashboard/<module>/`, extending `layouts.admin`.
6. **Routes** in `routes/admin.php` inside the localized `dashboard` group and behind `auth:user` + `vendor.active`.
7. **Sidebar & footer entries** in `resources/views/Dashboard/includes/aside.blade.php` and `footer.blade.php`, guarded by the same permission.
8. **Translations** added to **both** `resources/lang/en/admin.php` and `resources/lang/ar/admin.php`.
9. **Activity log** for create/update/delete operations where applicable.

### 2. Authentication & Authorization Rules
- Dashboard routes use the `user` guard; API routes use `user_api` (JWT).
- Permissions follow the `{action}-{module}` convention: `read`, `create`, `update`, `delete`, `rollback`.
- Never expose a route without the matching `permissionMiddleware` and view-level `has_permission()` check.
- Super Admin (`super = 1`) bypasses permission checks; do not rely on this for other roles.

### 3. Design System & UI Rules
- Use CSS design tokens from `App\Support\Appearance::cssVariables()` and `public/assets/admin/css/theme.css` — never hardcode colors.
- Brand mark is `public/assets/admin/img/lyvo-mark.svg` and `public/favicon.svg`; do not reintroduce legacy logos.
- Use **logical CSS properties** (`margin-inline-start/end`, `padding-inline`, `inset-inline-start/end`, `border-inline-*`, `text-align: start/end`). Use `[dir="rtl"]` only when a logical property is insufficient.
- Verify every screen in both `/en/...` (LTR) and `/ar/...` (RTL).
- Reuse shared shell components (`layouts.admin`, `header`, `aside`, `navbar`, `footer`) and existing `.card`, `.btn`, `.badge`, `.table`, `.small-box`, `.modal`, `.toast` classes.
- Wrap wide tables in `.table-responsive`; avoid fixed widths that overflow at 375px.
- Keep animations subtle (`transform`/`opacity`, under 400ms) and respect `prefers-reduced-motion`.
- When adding an appearance option, update `config/appearance.php`, `App\Support\Appearance`, `settings/edit.blade.php`, `public/assets/admin/js/theme.js`, `SettingController`, and both language files.

### 4. Code Style & Git Rules
- Follow **PSR-12** / StyleCI Laravel preset (`.styleci.yml`); omit closing `?>` in PHP files.
- Commit small, focused changes with descriptive messages; use feature branches and pull requests.
- Never commit `.env`, `vendor/`, `node_modules/`, uploaded media, or generated `reports/`.
- Keep secrets in `.env` / environment variables only, and update `.env.example` when adding new keys.

### 5. Verification Checklist (before merging)
```bash
php -l path/to/changed.php
node --check public/assets/admin/js/theme.js
php artisan test
```
- Visual QA in English and Arabic at **375 / 768 / 1440px** (login, dashboard, products, vendors, import history, sync, settings/appearance, profile).
- Confirm no horizontal overflow, no browser console errors, and that appearance save/reset persists across reloads.

---

## 🔄 Development Methodology: Agile & Waterfall

The project uses a **hybrid methodology**: **Waterfall** for the stable foundation (architecture, database schema, authentication model, permission contract), and **Agile / Scrum** for iterative feature delivery (vendor management, product imports, rollback, external sync, appearance customizer).

| Aspect | Waterfall (Foundation) | Agile / Scrum (Features) |
|---|---|---|
| **Scope** | Fixed requirements: RBAC, localization, core ER schema | Evolving backlog: imports, rollback, sync, UI redesign |
| **Flow** | Sequential phases with documented sign-off | 1–2 week sprints with review and retrospective |
| **Deliverables** | Schema migrations, routes contract, API specification | Working increments after each sprint |
| **Change handling** | Controlled changes via migrations | Reprioritized each sprint planning |
| **Applied to** | Setup, security model, design tokens | Multi-vendor catalog, import history, appearance |

### Waterfall Phase Flow

```mermaid
flowchart TD
    A["1. Requirements Analysis<br/>Users, roles, vendors, products, EN/AR, RBAC"] --> B["2. System Design<br/>ER schema, routes, permissions, design tokens"]
    B --> C["3. Implementation<br/>Migrations, Models, Controllers, Services, Blade, API"]
    C --> D["4. Integration & Verification<br/>Seeders, PHPUnit, queue/workers, EN + RTL QA"]
    D --> E["5. Deployment<br/>Asset build, WebSockets, queue & schedule workers"]
    E --> F["6. Maintenance<br/>Bug fixes, schema migrations, rollback & support"]
```

### Agile / Scrum Iteration Cycle

```mermaid
flowchart LR
    PB["Product Backlog<br/>Vendors, Products, Imports, Sync, Appearance"] --> SP["Sprint Planning<br/>Select items &amp; estimate"]
    SP --> S["Sprint Execution<br/>Develop → Review → Test"]
    S --> R["Sprint Review<br/>Demo working increment"]
    R --> RET["Retrospective<br/>Process improvements"]
    RET -->|Next Sprint| SP
    R -->|Accepted| REL["Release Increment"]
    S -->|New Insight| PB
```

---

## 🧩 Use Case Diagrams

### Primary Use Cases

```mermaid
flowchart LR
    SA(("Super Admin")) --> UC1
    SA --> UC2
    SA --> UC3
    SA --> UC9
    SA --> UC10
    SA --> UC11
    VM(("Vendor Manager")) --> UC1
    VM --> UC4
    VM --> UC5
    VM --> UC7
    VM --> UC8
    CE(("Catalog Editor")) --> UC1
    CE --> UC5
    CE --> UC6
    API(("API Client")) --> UC12

    subgraph System["«system» Lyvo Vendors Dashboard"]
        direction TB
        UC1(["Authenticate / Login"])
        UC2(["Manage Users &amp; Roles"])
        UC3(["Manage Permissions Matrix"])
        UC4(["Manage Vendors"])
        UC5(["Manage Products &amp; Images"])
        UC6(["Manage Categories &amp; Collections"])
        UC7(["Import Products &amp; Rollback"])
        UC8(["Sync External Vendors &amp; Products"])
        UC9(["Configure Store &amp; Settings"])
        UC10(["Customize Appearance"])
        UC11(["View Notifications &amp; Activity Logs"])
        UC12(["API: Login / Register / Profile"])
    end

    UC2 -.->|«include»| UC1
    UC7 -.->|«include»| UC1
    UC8 -.->|«extend»| UC4
    UC7 -.->|«include»| UC11
```

### Use Case Descriptions

| ID | Use Case | Primary Actor | Description |
|---|---|---|---|
| UC-01 | Authenticate / Login | Admin | Log in via `/dashboard/login` with the `user` session guard. |
| UC-02 | Manage Users & Roles | Super Admin | Create, edit, delete users, assign roles, export data, and inspect activity logs. |
| UC-03 | Manage Permissions Matrix | Super Admin | Assign `{action}-{module}` permissions to roles. |
| UC-04 | Manage Vendors | Vendor Manager | Create/update/deactivate vendors, import from CSV with preview, and export. |
| UC-05 | Manage Products & Images | Vendor Manager / Catalog Editor | Create/update products with SKU, pricing, stock, translations, images, and videos. |
| UC-06 | Manage Categories & Collections | Catalog Editor | Maintain hierarchical parent collections, collections, and translated categories. |
| UC-07 | Import Products & Rollback | Vendor Manager | Upload CSV/URL, preview changes, queue the import, monitor progress, and roll back a batch. |
| UC-08 | Sync External Vendors & Products | Vendor Manager | Preview and import records from an external source. |
| UC-09 | Configure Store & Settings | Super Admin | Update store identity, logo, timezone, date format, and low-stock threshold. |
| UC-10 | Customize Appearance | Super Admin | Choose presets, sidebar/UI style, and EN/AR fonts with live preview. |
| UC-11 | View Notifications & Activity Logs | Admin | Read notifications, mark all as read, and audit user actions. |
| UC-12 | API: Login / Register / Profile | API Client | Authenticate with JWT and manage the user profile via `/api/users/*`. |

### Sequence Diagram: Bulk Product Import & Rollback

```mermaid
sequenceDiagram
    actor Admin
    participant UI as Dashboard UI
    participant Ctrl as ProductController
    participant Queue as Queue Worker
    participant DB as MySQL

    Admin->>UI: Upload CSV / start import
    UI->>Ctrl: POST /dashboard/products/import/start
    Ctrl->>DB: Create product_imports row (queued)
    Ctrl-->>UI: Return batch ID
    UI->>Ctrl: GET /dashboard/products/import/{id}/progress
    Queue->>DB: Read rows & snapshot before-state
    Queue->>DB: Upsert products & log product_import_items / changes
    Queue->>DB: Mark batch completed
    UI-->>Admin: Display progress & result summary
    Admin->>UI: Request rollback of a batch
    UI->>Ctrl: POST /dashboard/products/import-history/{id}/rollback
    Ctrl->>DB: Restore previous values from change log
    Ctrl-->>UI: Return rollback summary
```

---

## 🏗️ System Architecture & Data Model

### Request Lifecycle

```mermaid
flowchart LR
    Client["Browser / API Client"] --> Web["Nginx / PHP-FPM"]
    Web --> Routes["routes/admin.php · routes/api.php"]
    Routes --> MW["Middleware<br/>locale · auth:user / JWT · permissionMiddleware · vendor.active"]
    MW --> Ctrl["Controllers"]
    Ctrl --> Layer["Services · Traits · Repositories"]
    Layer --> Models["Eloquent Models"]
    Models --> DB[("MySQL")]
    Ctrl --> Views["Blade Views + theme.css / theme.js"]
    Views --> Client
    Ctrl --> Jobs["Database Queue · Schedule"]
    Jobs --> DB
    Ctrl --> WS["Laravel WebSockets :6001"]
    WS --> Client
```

### Core Entity-Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ ROLE_USER : "assigned roles"
    ROLES ||--o{ ROLE_USER : "assigned to"
    ROLES ||--o{ PERMISSION_ROLE : "granted"
    PERMISSIONS ||--o{ PERMISSION_ROLE : "granted to"
    USERS ||--o{ ACTIVITY_LOG : "performs"
    USERS ||--o{ NOTIFICATIONS : "receives"
    VENDORS ||--o{ PRODUCTS : "supplies"
    PRODUCTS ||--o{ PRODUCT_TRANSLATIONS : "translated in"
    PRODUCTS ||--o{ PRODUCT_IMAGES : "has"
    PRODUCTS ||--o{ PRODUCT_VIDEOS : "has"
    PRODUCTS }o--o{ CATEGORIES : "classified under"
    CATEGORIES }o--o{ COLLECTIONS : "grouped in"
    COLLECTIONS }o--|| PARENT_COLLECTIONS : "belongs to"
    PRODUCT_IMPORTS ||--o{ PRODUCT_IMPORT_ITEMS : "contains"
    PRODUCT_IMPORTS ||--o{ PRODUCT_IMPORT_CHANGES : "tracks"
    PRODUCTS ||--o{ PRODUCT_IMPORT_ITEMS : "affected by"
    MEDIA ||--o{ USERS : "attached to"

    USERS {
        int id PK
        string username
        string email
        boolean super
    }
    VENDORS {
        int id PK
        string code UK
        string name
        boolean active
    }
    PRODUCTS {
        int id PK
        int vendor_id FK
        string sku UK
        decimal price
        int stock
        boolean active
    }
    PRODUCT_IMPORTS {
        int id PK
        string status
        string source
        boolean rolled_back
    }
```

---

## 📁 Project Structure

```text
lyvo-vendors-dashboard/
│
├── app/
│   ├── Console/
│   ├── Events/
│   ├── Exceptions/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/user/authentication/
│   │   │   └── Dashboard/
│   │   ├── Middleware/
│   │   └── Requests/
│   ├── Models/
│   ├── Notifications/
│   ├── Providers/
│   ├── Repositories/
│   ├── Services/
│   ├── Support/                 # Appearance helpers
│   ├── Traits/
│   └── View/
├── bootstrap/
├── config/                      # global.php, appearance.php, laratrust.php, jwt.php, ...
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── public/
│   ├── assets/admin/            # theme.css, theme.js, brand SVG
│   ├── design-preview/          # visual design reference
│   └── uploads/
├── reports/                     # generated phpDocumentor output
├── resources/
│   ├── lang/en/ & lang/ar/
│   └── views/Dashboard/         # Blade views + includes
├── routes/
│   ├── web.php
│   ├── admin.php
│   ├── api.php
│   └── channels.php
├── screenshots/                 # dashboard screenshots / previews
├── storage/
├── tests/
├── .env.example
├── .lerd.yaml
├── composer.json
├── package.json
├── run.php / run.sh / run.bat / run.command / run.desktop
└── README.md
```

---

## ⚙️ Installation & Setup

### Requirements
- **PHP >= 8.1** with extensions: `openssl`, `pdo_mysql`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `curl`, `gd`, `zip`.
- **Composer**
- **Node.js + npm**
- **MySQL / MariaDB** (or a **lerd**-managed local environment)
- Optional: Laragon / XAMPP on Windows, or `lerd` on Linux/macOS.

### 1. Clone the Repository

```bash
git clone https://github.com/Islam412/lyvo-vendors-dashboard.git
cd lyvo-vendors-dashboard
```

### 2. Install PHP Dependencies

```bash
composer install
```

### 3. Configure Environment Variables

**Linux / macOS:**
```bash
cp .env.example .env
```

**Windows:**
```bash
copy .env.example .env
```

### 4. Generate Application & JWT Keys

```bash
php artisan key:generate
php artisan jwt:secret
```

### 5. Configure Database

Update `.env` with your database credentials:

```env
APP_NAME=Lyvo
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lyvo_dashboard
DB_USERNAME=root
DB_PASSWORD=

BROADCAST_DRIVER=pusher
QUEUE_CONNECTION=database
```

Create the database, then run migrations and seeders:

```bash
php artisan migrate --seed
```

> The seeders create Laratrust roles/permissions, the default super admin, settings, sample vendors, and taxonomy data.

### 6. Install & Compile Frontend Assets

```bash
npm install
```

For development:
```bash
npm run dev
```

For production:
```bash
npm run prod
```

### 7. Start the Development Server & Workers

```bash
php artisan serve
php artisan queue:work
php artisan websockets:serve
```

Open your browser:

```text
http://127.0.0.1:8000/dashboard/login
```

**Default seeded admin login:** username `super` / password `super`.

### ⚡ One-click runner (Windows / macOS / Linux)

`run.php` starts **everything** in one go: Composer dependencies, `.env` / `APP_KEY`, storage link, migrations + initial seed (only when the database is empty), the Laravel web server, the database queue worker, and the WebSocket server — then opens `/dashboard/login` in your default browser. Press `Ctrl+C` to stop all services.

| OS | How to run |
|---|---|
| **Windows** | Double-click `run.bat` (or `php run.php`) |
| **macOS** | Double-click `run.command` (or `./run.sh`) |
| **Linux** | Double-click `run.desktop` (or `./run.sh`) |
| **Any OS with PHP 8.1+** | `php run.php` |

On a **lerd**-managed checkout, `./run.sh` (or `bash run.sh`) is the single command: it starts Lerd, all services and workers via `lerd`, then opens `http://lyvo-vendors-dashboard.test/dashboard/login`.

Useful options: `php run.php --port=8000 --ws-port=6001 --no-browser --no-migrate --no-seed`.
If PHP is not on `PATH`, set `LYVO_PHP` to your `php` binary.

---

## 🔗 Important Routes & API Endpoints

### Dashboard Routes (prefixed with `/{locale}/dashboard`)

| Route | Description |
|---|---|
| `/dashboard/login` | Admin Login |
| `/dashboard` | Admin Dashboard |
| `/dashboard/notifications` | Notifications & feed |
| `/dashboard/users` | Users Management |
| `/dashboard/roles` | Roles Management |
| `/dashboard/categories` | Categories Management |
| `/dashboard/collections` | Collections Management |
| `/dashboard/parent-collections` | Parent Collections Management |
| `/dashboard/vendors` | Vendors CRUD, CSV import, export |
| `/dashboard/products` | Products CRUD, import, image upload |
| `/dashboard/products/import-history` | Import batches & rollback |
| `/dashboard/sync` | External vendor/product sync |
| `/dashboard/store` | Store information |
| `/dashboard/settings/edit` | Application Settings & Appearance |
| `/dashboard/profile` | User Profile |

### API Endpoints

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/users/login` | User Login (returns JWT) |
| POST | `/api/users/register` | User Registration |
| POST | `/api/users/logout` | User Logout |
| GET | `/api/users/profile` | Get User Profile |
| POST | `/api/users/profile/update` | Update Profile |
| POST | `/api/users/profile/changePassword` | Change Password |
| POST | `/api/users/profile/changeImage` | Update Profile Image |

Protected endpoints require a valid JWT token in the `Authorization` header.

---

## 🔒 Security

- JWT authentication for API access (`tymon/jwt-auth`, `user_api` guard).
- Session authentication for dashboard access (`user` guard) with CSRF protection.
- Role-based authorization via Laratrust plus `{action}-{module}` permission middleware.
- `vendor.active` middleware protects dashboard modules for active vendor accounts.
- Form request validation and server-side authorization in every controller.
- Secure password hashing and profile image validation.
- Sensitive configuration stored exclusively in `.env` (never committed).

---

## ✅ Testing & Quality Checks

```bash
# Run the full PHPUnit suite
php artisan test

# PHP syntax check
php -l app/Http/Controllers/Dashboard/ProductController.php

# JavaScript syntax check
node --check public/assets/admin/js/theme.js

# Local environment health (lerd)
lerd site:doctor
```

Visual QA should cover English (LTR) and Arabic (RTL) at 375px, 768px, and 1440px with no horizontal overflow or console errors.

---

## 👨‍💻 Credits

**Ahmed Elsayed** — GitHub: [@AhmedElsayed271](https://github.com/AhmedElsayed271)

**Islam Hamdy** — GitHub: [@Islam412](https://github.com/Islam412)

---

## 📄 License

This project is distributed under the MIT License.

---

<p align="center">
  Built with ❤️ using Laravel
</p>
