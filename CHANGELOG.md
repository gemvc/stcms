# Changelog

## Unreleased — GEMVC frontend foundation

- Replace Guzzle with the released standalone GEMVC HTTP Client 1.3; restore sessions before reading their values and wire ApiClient through Bootstrap/Application.
- Extract shared endpoint and JSON response handling; preserve the legacy GET/POST/PUT/PATCH/DELETE convenience methods.
- Add a server-side ServiceGateway for explicitly configured JSON and Message Engine v1 response profiles, with independent keyed batch outcomes and per-call credentials.
- Decode Message Engine envelopes using the released 1.3 developer-preview package; reject profile mismatch, ambiguous headers, invalid envelopes and unsupported encoding without fallback.
- Add optional trusted project config/services.php and custom router creation; retain the default JSON upstream.
- Test real local HTTP services, Composer consumer installation, CLI scaffolding, PHP 8.2–8.5 and PHPStan level 9 on the HTTP/gateway code.

Message Engine encryption, authenticated context, host replay prevention, user authentication redesign and GEMVC Core changes are outside this phase.
