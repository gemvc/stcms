# STCMS - Hybrid PHP/React CMS Library

> 🔴 **CRITICAL FOR AI ASSISTANTS & NEW USERS** 🔴
>
> **You MUST read and learn from [AI_ONBOARDING.md](./vendor/gemvc/stcms/AI_ONBOARDING.md) before attempting to modify or explain this project.** This file contains the most complete and up-to-date documentation, best practices, and project philosophy. Failure to do so will result in incorrect guidance.

---

A Composer-installable PHP library for building modern, component-based frontends for GEMVC (or any API backend), using Twig for server-side templates and React (via Vite) for interactive UI components.

## Features

- 🎯 **Ultra-Clean Architecture**: 8-line `index.php` with perfect Bootstrap encapsulation
- 🚀 **One-Click Environment Switching**: Change `APP_ENV` in `.env` to switch between development/production
- 🌍 **Auto-Language Detection**: No manual configuration - languages auto-detected from `/pages/` structure
- 🔧 **Perfect Bootstrap Class**: All initialization, validation, and app startup handled automatically
- 🚀 **Hybrid Rendering**: Twig for server-side, React for interactive components
- 🔌 **API Integration**: Fetch data via the standalone `gemvc/http-client` package (1.3+)
- ⚡ **Template caching**: Twig compiled-template cache
- 🛠️ **Powerful CLI**:
  - `init` command for one-step project scaffolding
  - `install:help` to add full documentation and examples
  - `cache:clear` for easy cache management in production
  - `deploy:init` to set up automated deployment workflows (e.g., GitHub Actions)
- 🎨 **Component-based UI**: React components in `/assets/js/components/`, bundled with Vite
- 🗂️ **Zero-Config Multi-language Support**: Add language folders and the system automatically detects them
- 🗂️ **Zero-Config File-Based Routing**: Predictable routing where the URL path directly maps to a file path
- 🔒 **Config via .env**: Symfony Dotenv for environment config
- 🧩 **Extensible**: Easy for both PHP and frontend devs
- 🛡️ **Security**: Apache security headers and file protection
- 📦 **Standardized Setup**: Consistent project initialization

---

## 🏗️ **Revolutionary Architecture**

### **Ultra-Clean Entry Point**
```php
// public/index.php - Only 8 lines!
require_once __DIR__ . '/../vendor/autoload.php';
use Gemvc\Stcms\Core\Bootstrap;

$projectRoot = dirname(__DIR__);
$bootstrap = new Bootstrap($projectRoot);
$bootstrap->runApp();
```

### **Perfect Bootstrap Encapsulation**
- **Automatic Environment Loading**: `.env` file loaded and validated
- **Auto-Language Detection**: Scans `/pages/` directory for supported languages
- **Smart Root URL Handling**: Automatic redirects for clean URLs
- **Complete App Initialization**: TemplateEngine, Router, Application all handled

### **One-Click Environment Switching**
```bash
# .env file
APP_ENV=development  # ← Change this to switch modes
```
- **Development**: Vite dev server, hot reload, debug info
- **Production**: Optimized assets, caching, performance mode

---

## Project Structure

```
project-root/
├── assets/
│   ├── js/
│   │   ├── app.jsx                # Main React entry point
│   │   ├── registry.js            # Component registry for auto-mounting
│   │   └── components/            # React components (Hello.jsx, UserProfile.jsx, etc.)
│   └── css/
│       └── app.css                # Unified CSS file (Tailwind + custom)
├── pages/
│   ├── en/                        # English pages (auto-detected)
│   ├── fr/                        # French pages (auto-detected)
│   └── index.twig                 # Main landing page (Twig)
├── templates/
│   ├── default.twig               # Base HTML layout (Twig)
│   ├── navbar.twig                # Navigation component
│   └── lang-switch.twig           # Language switcher
├── components/
│   ├── components.twig            # Reusable Twig components (macros)
│   ├── docs_sidebar.twig          # Documentation sidebar
│   └── mermaid.twig               # Mermaid.js chart component
├── public/
│   ├── index.php                  # Ultra-clean entry point (8 lines!)
│   └── assets/build/              # Built assets (from Vite)
├── vendor/
│   └── gemvc/stcms/
│       └── src/Core/
│           ├── Bootstrap.php      # Perfect initialization class
│           ├── Application.php    # Clean request lifecycle
│           ├── TemplateEngine.php # Twig template engine
│           └── MultilingualRouter.php # Auto-language routing
├── vite.config.js                 # Vite config for building frontend assets
├── package.json                   # NPM dependencies and scripts
├── composer.json                  # PHP dependencies
├── .env                           # Environment config (Symfony Dotenv)
├── .htaccess                      # Apache config for routing, security, and caching
└── AI_ONBOARDING.md               # Full AI and user onboarding guide
```

---

## How It Works

### **Hybrid Rendering & Registry-based React Mounting**
- **Twig** renders the main HTML structure and server-side content
- **React** is used for interactive UI components, mounted into specific `<div id="...\"></div>` elements
- **Component registry** (`assets/js/registry.js`) maps DOM IDs to React components and prop parsers
- **app.jsx** auto-mounts all registered components to their respective DOM elements
- **Vite** bundles React code for production (`public/assets/build/app.js`)
- **Tailwind CSS** (optional) for styling; **Prism.js** for code highlighting in docs/examples

### **Routing & Security**
- **File-Based Routing**: Maps URL path like `/en/about` directly to `pages/en/about.twig`
- **Centralized .htaccess**: Secure setup that protects sensitive files and routes all requests through the public front-controller
- **Dynamic data** handled via standard GET parameters (`?id=123`), automatically available in templates

---

## HTTP integration

STCMS requires PHP 8.2–8.x with the cURL extension. Set `API_BASE_URL` to a trusted server-side HTTP(S) URL. Existing installations with `API_EXAMPLE_URL` are supported as a fallback; new scaffolds use `API_BASE_URL`.

```dotenv
API_BASE_URL=https://api.example.com/v1
```

```php
use Gemvc\Stcms\Core\ApiClient;

$api = new ApiClient($_ENV['API_BASE_URL']);
$data = $api->get('/user/profile', $jwt);
$result = $api->patch('/users/42', ['active' => true], $jwt);
```

Bootstrap injects the configured client into Application; registered route handlers can use `$app->getApiClient()`. Leading slashes in endpoints are relative to the configured API prefix. Absolute endpoints, traversal, redirects and ambiguous path encodings are rejected or not followed. Application code must select trusted endpoint paths and protect credentials; this is not a general-purpose SSRF filter.

JSON methods return object/array data, return an empty array for empty 204/205 responses, and throw `ApiException` for unsuccessful status codes, transport failures or invalid JSON. The lower-level `request()` method returns a typed HTTP response (including non-2xx statuses) and preserves raw bytes and response headers for future protocol adapters. Default response bounds are 1 MiB body and 64 KiB headers; configure them in the ApiClient constructor. The HTTP transport is independently injectable through `HttpClientInterface`.

Bearer credentials stay server-side; see **Server-side authentication** below. No GEMVC Core upgrade is required.

## Multi-service gateway (Message Engine Developer Preview)

Define trusted upstreams in `config/services.php` (created by the CLI in new projects):

```php
<?php
use Gemvc\Stcms\Service\ResponseProfile;
use Gemvc\Stcms\Service\Upstream;

return [
    'catalog' => new Upstream('https://catalog.example.com/v1', ResponseProfile::MessageV1),
    'billing' => new Upstream('https://billing.example.com/api', ResponseProfile::Json),
];
```

The `default` service still uses `API_BASE_URL` and the JSON profile. Each additional service pins its response profile. Use the gateway from trusted PHP route handlers or application services:

```php
use Gemvc\Stcms\Service\ServiceCall;
use Gemvc\Stcms\Service\ServiceResult;

$results = $app->getServiceGateway()->sendAll([
    'products' => new ServiceCall('catalog', 'GET', '/products'),
    'invoices' => new ServiceCall('billing', 'GET', '/invoices', bearerToken: $billingJwt),
]);

foreach ($results as $key => $result) {
    if (!$result instanceof ServiceResult || !$result->isSuccessful()) {
        // Handle transport/protocol failures and valid upstream HTTP errors separately.
        continue;
    }
    // JSON profile: array. MessageV1: validated Gemvc\MessageEngine\Envelope.
    // Select only the business fields required for rendering.
}
```

For custom host routes, construct a Router, register handlers, then call `$bootstrap->createApplication($router)->run()`. Do not expose a generic browser-controlled gateway or forward all server/session credentials to every service.

- The gateway uses the bounded cURL HTTP Client 1.3 transport; batches default to 16 calls maximum and concurrency 4. Responses remain buffered.
- All entries are validated before dispatch. Afterwards results and independent transport/protocol failures preserve input keys; valid 401/403/other HTTP errors remain responses.
- `MessageV1` pins `application/vnd.gemvc+json`, delegates strict envelope decoding to Message Engine, and enforces response status agreement. The `Json` profile pins `application/json` (empty 204/205 supported). Duplicate Content-Type headers, wrong profiles and unsupported encodings fail closed; no automatic downgrade.
- Requests with data use ordinary JSON, not an invented request-envelope format. Bearer tokens are explicit per call; no automatic cross-service credential propagation.
- Message Engine 1.3 is a developer preview. This integration is a response-protocol adapter, **not an encrypted transport or identity/replay system**. Use trusted configuration, HTTPS with certificate validation and existing backend authentication/authorization. Encrypted profile, AAD, scoped key resolution, replay protection, production trust qualification and native typed Gateway execution are not included.

## Philosophy

- **Ultra-clean architecture** with perfect separation of concerns
- **Zero configuration** - just set your environment and start coding
- **Auto-detection** of languages and features
- **One-click environment switching** between development and production
- **Fast, SEO-friendly, and interactive**
- **Works on most hosting** (APCu/file cache)
- **Extensible and maintainable**
- **Security headers and file protection**
- **Modern development workflow**
- **Easy for both PHP and React developers**
- **Standardized setup and CLI project initialization**

---

## Getting Started

1. Install via Composer:
   ```bash
   composer require gemvc/stcms
   ```

2. Initialize a new minimal project:
   ```bash
   php vendor/bin/stcms init
   ```

3. Configure your environment in `.env`:
   ```bash
   APP_ENV=development  # or production
   ```

4. (Optional) Install documentation and example pages for specific languages:
   ```bash
   # Install English docs
   php vendor/bin/stcms install:help en
   ```

5. (Optional) Set up an automated deployment workflow:
   ```bash
   # Create a workflow file for GitHub Actions and FTP
   php vendor/bin/stcms deploy:init github-actions-ftp
   ```

6. Install frontend dependencies and build assets:
   ```bash
   npm install
   npm run build
   ```

7. Start the PHP server:
   ```bash
   php -S localhost:8000 -t public
   ```

8. **That's it!** Your application is running with:
   - ✅ **Auto-detected languages** from `/pages/` structure
   - ✅ **Perfect Bootstrap initialization**
   - ✅ **Ultra-clean architecture**
   - ✅ **One-click environment switching**

9. **For all advanced usage, best practices, and AI learning, read [AI_ONBOARDING.md](./AI_ONBOARDING.md).**

---

## 🎯 **Why STCMS is Revolutionary**

**Before STCMS**: Complex configuration, manual setup, bloated entry points
**With STCMS**: 8-line entry point, auto-detection, one-click environment switching

**Experience the future of CMS development!**

---

**STCMS** – The expert's choice for hybrid frontends. Build powerful, multilanguage applications with PHP and React in a simple, AI-ready library. 🚀



## Server-side authentication

STCMS is a backend-for-frontend, not an identity provider. The trusted upstream
must validate tokens and authorization for each protected operation. The
built-in auth endpoints are disabled by default; enable them only for the
existing JSON API contract:

```dotenv
STCMS_AUTH_ENABLED=true
API_BASE_URL=https://api.example.com/v1
```

- The upstream receives `POST /auth/login` with JSON `email` and `password`;
  a successful JSON response must contain a nonempty bearer `token` at its root.
- `GET /user/profile` must produce a JSON object with `data` containing the
  profile. Only selected scalar display fields are returned to Twig/React.
- Custom authentication contracts (including MessageV1, refresh, MFA and token
  revocation) require a host-owned PHP route or later explicit integration.
  Never fall back between protocols or forward browser-selected upstreams.

| Same-origin route | Method | Behavior |
|---|---|---|
| `/_stcms/session` | GET | Local `authenticated` flag and session-bound `csrfToken` |
| `/_stcms/login` | POST | JSON email/password, `X-CSRF-Token` required; rotate session and CSRF |
| `/_stcms/profile` | GET | Selected display fields; upstream 401 clears local session |
| `/_stcms/logout` | POST | CSRF required; discard local session and rotate identifiers |

The scaffold provides `assets/js/auth.js` with `getSession`, `login`,
`getProfile` and `logout` helpers. No JWT is sent in HTML, JSON response bodies,
DOM attributes or browser storage by the default auth flow. Never enable
cross-origin access to these routes. The `/_stcms` namespace is reserved,
including when built-in routes are disabled.

Cookie-only sessions require strict mode, HttpOnly, SameSite=Lax, host-only
cookies at path `/`, and Secure in production. For local HTTP development only,
set **both** `APP_ENV=development` and `STCMS_SESSION_COOKIE_SECURE=false`.
Production needs HTTPS and trusted local/private or TLS-protected backend
transport. Enforce rate limits on login at the backend and ingress; the
built-in bridge preserves upstream 429 responses. Do not log request bodies,
authorization headers or session contents. Use a protected, locking PHP
session store and do not cache authenticated HTML or auth endpoints.
Sessions expire after 30 minutes idle or 12 hours absolute. Sign-in, sign-out
and expiration replace the session ID and clear previous account-scoped state.
Concurrent requests during a transition may need to reload session state.

**Migration:** Existing browser JWT integrations must be removed. Twig now gets
`authenticated`, selected `user` fields, and a public request metadata view
(method, path, query and route parameters; no body or Authorization).
Existing legacy JWT sessions without the new timestamps are invalidated once.
Server PHP can still call `getJwt()`, `setJwt()`, `clearJwt()` and `getSession()`;
do not serialize the result to the browser. Setting a JWT starts a new session.
For custom same-origin mutation routes, explicitly call
`$app->verifyCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)` before any action
and reject invalid tokens. Custom routes must enforce authorization upstream
and cannot rely on the local flag as proof of identity.
Logout is local and does not revoke a token at the upstream.
