# STCMS v2 — Native GEMVC frontend

Status: approved product direction; implementation and compatibility qualification pending.

STCMS is built on GEMVC, exclusively for GEMVC, and evolves with GEMVC.
It is the official presentation, CMS and frontend layer, not a generic backend adapter or a replacement for GEMVC Mesh.

## Ownership
- GEMVC owns runtime, business logic, persistence, authentication, authorization and API contracts.
- STCMS owns page routing, view models, rendering, themes, localization, React islands and CMS presentation.
- Mesh Aggregator owns explicit ingress allowlists, route resolution and delegated invocation. STCMS never bypasses these controls or recreates workload identity.
- Use gemvc/http-client, gemvc/response-contracts, gemvc/response-html and gemvc/cli-base where their published contracts fit. Twig may render trusted templates into a native HTML response; avoid duplicate rendering pipelines.
- No generic Laravel/Symfony backend adapters. Third-party rendering/build dependencies remain permissible.
- Core must not require Mesh; optional Mesh deployment uses published Aggregator capabilities. Do not introduce a reverse mandatory dependency from GEMVC core to STCMS.

## Deployment
Monolith: one GEMVC project and native page integration, preserving /api/{Service}/{method}.
Mesh: STCMS consumes explicitly exposed /{microservice}/{service}/{method} routes; no arbitrary URL proxy, no registry-to-public auto-exposure.
Co-hosting must preserve native API routing and Aggregator routing. Page route collisions must be rejected or explicitly resolved.
A single project initializer should eventually offer an optional STCMS full-stack profile; headless projects remain unchanged.

## Baseline findings
- STCMS composer.json currently lacks gemvc/library and requires Guzzle.
- Core/Application.php creates its own request/response lifecycle, starts sessions, treats JWT presence as authentication, and exposes exception messages in HTTP 500 responses.
- Core/Bootstrap.php loads environment and may redirect/exit during construction.
- Core/ApiClient.php hardcodes a generic /auth/login and token response assumption.
- GEMVC main composer.json has branch alias 5.22.x-dev; this is not proof of a stable released version. Select compatible published versions before locking dependencies.
- GEMVC response-html implements ResponseInterface with native HTML responses and escaping.
- Mesh Aggregator 0.1.0 is a technical preview; production readiness must not be claimed.

## First implementation gates
1. Inspect actual GEMVC request dispatch, response emission, authentication, CLI extension points and HTTP client behavior. Record exact source revisions and published package compatibility.
2. Build one native page returning a GEMVC HTML response, and demonstrate unchanged native API routing.
3. Add a safe Twig bridge and React build manifest support. No browser secrets or unescaped props.
4. Bind an explicitly declared service operation to a page; enforce bounded timeouts, validate response shape, prevent SSRF and avoid automatic retries of mutations.
5. Add authenticated and public Aggregator examples using existing contracts. Reject unauthorized calls, expired credentials and route collisions.
6. Replace legacy runtime paths only after migration tests, PHPStan, PHPUnit, clean installation and server compatibility tests pass.
7. Add installer integration as a separate coordinated GEMVC PR, with idempotent and non-destructive scaffolding.
8. Add CMS/theme/locale functionality and a reference application; document upgrade and rollback.

## Security gates
Verified auth, backend authorization, CSRF, session fixation prevention, secure cookies, escaping, safe template paths, sanitized errors, no cross-request state leaks in long-running runtimes, no secret exposure, explicit service allowlists.

## Release
Target v2 is provisional until existing tags are reviewed. Keep main and existing releases unchanged until reviewed implementation and validation pass. No production-readiness claim before qualification.
