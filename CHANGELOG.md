# Changelog

## [Unreleased]

## [2.4.4] - 2026-12-30

- Fix PHPStan type narrowing in Laravel `DebugBundleMiddleware::laravelClientErrorStatus()` (`get_object_vars` for optional `ValidationException::$status` and removing redundant `method_exists`/`instanceof` checks on `HttpResponseException`).

## [2.4.3] - 2026-12-30

- Align Laravel `DebugBundleMiddleware` with Symfony by skipping `captureException` for 4xx `HttpExceptionInterface` and standard Laravel/Symfony 4xx client exceptions (`ValidationException`, `AuthenticationException`, `AuthorizationException`, `ModelNotFoundException`, `RecordsNotFoundException`, `TokenMismatchException`, 4xx `HttpResponseException`, and `RequestExceptionInterface`) while recording `request_event`.
- Wrap Laravel middleware catch-block telemetry in an inner `try/catch` so SDK errors can never mask the original application exception.

## [2.4.2] - 2026-12-25

- Under PHP-FPM, skip calling `fastcgi_finish_request()` during shutdown when no headers or output have been produced yet so later shutdown handlers can still emit the HTTP response.

## [2.4.1] - 2026-12-25

- Guard empty endpoint strings in `HttpTransport::sendViaCurl()` to satisfy strict PHPStan `non-empty-string` typing for `CURLOPT_URL`.

## [2.4.0] - 2026-12-25

- Expand telemetry privacy redaction to cover connection strings, provider tokens, PEM private keys, valid US SSNs, strict percent-decoding, and stripped-query URLs while preserving benign metadata.
- Chain previous exception handlers safely (restoring on reset and preserving PHP default fatal handling), and call `fastcgi_finish_request()` before shutdown network flush.
- Reuse persistent cURL handles across transport requests and use `stream_select()` without busy-polling in the stream fallback.

## [2.3.1] - 2026-12-14

- Skip capturing routine 4xx Symfony `HttpExceptionInterface` exceptions (beyond `429`) as `backend_exception` in `DebugBundleEventSubscriber` so 4xx responses flow cleanly through `request_event` and project capture policy while preserving allowlisted 429 rate-limit headers and 5xx `backend_exception` capture.

## [2.3.0] - 2026-12-13

- Add server-side security decisions with an identity-free mode. Redact security source secrets and reference keys in telemetry.

## [2.2.0] - 2026-11-25

- Add exact-key privacy and allowlisted rate-limit evidence for HTTP 429 responses in Laravel and Symfony.

## [2.1.4] - 2026-11-15

- Preserve invalid-return fallback when optional evidence is both malformed and oversized; cover mixed evidence fields with the shared hook-budget corpus.

- Preserve application `beforeSend` redaction when optional exception evidence exceeds the combined 32 KiB UTF-8 JSON limit. Reduce optional evidence before invalid-return fallback, retain the replacement primary and ordinary custom context, and remove a related typed reference. Exact-boundary and malformed-return regressions cover the unchanged receiving contract.


## [2.1.3] - 2026-11-15

- Align installation, initialization, integrations, first-event verification and configuration documentation with the shared SDK pattern. Keep credentials, delivery modes and runtime lifecycle requirements explicit.
- Runtime APIs and capture behavior are unchanged; this patch updates distributed documentation and package version metadata.


## [2.1.2] - 2026-11-09

- Redact standalone organisation invitation and ownership-transfer credentials from free text before retention or transport, using the shared 27-case privacy corpus. Preserve capture APIs, event schemas and supported platform floors.
- Existing installations adopt this protection when explicitly upgraded.

## [2.1.1] - 2026-11-06

- Final audit: release exception identity after rejected hooks, sampling or queue admission while keeping the recursive-hook guard.

- Route Monolog/PSR-3 error records containing context.exception through native exception capture once, preserving causes and the log message. Reuse existing request identity and redaction safeguards.
- Existing event schemas remain compatible; complete exception inputs may create new future fingerprints. Consumer installations require an explicit upgrade.

## [2.1.0] - 2026-11-01

- Read native chunked HTTP acknowledgements without casting PHP's decoding stream to a socket; retain the same response byte cap and whole-response deadline.
- Validate complete hook envelopes with the vendored accepting schema; own native
  JSON without application serializers/clone handlers and revalidate privacy
  output. Withhold exhausted or unfit valid replacements without undoing redaction.
- Bound native and relay HTTP bodies by final JSON bytes, preserving ordered
  pending tails and existing request-end/custom delivery behaviour. Chunks share
  the existing native deadline. Relays reject malformed metadata, count server
  credentials and require complete canonical ACKs for exclusive private markers.

- Add optional bounded native previous-exception/frame evidence, honest native
  fatal origins and Fiber-local request/command/job context behind complete-path
  capability proof. Preserve original errors and smaller fatal budgets.
- Add explicitly opted-in, policy-gated recovery observations with bounded
  pending ownership through hooks, queue pressure, acknowledgement and reset.
- Preserve new evidence through PHP relays with downstream capability
  intersection, legacy response compatibility and original-error-only downgrade.
- Bound native HTTP response bodies and their read deadline; guard hook/probe
  reentrancy and destination changes without invoking custom error formatters.
- Qualify the release with canonical wire schemas, real PHP 8.2/8.5 engine
  fatals, installed-package smoke checks and legacy/enriched PHP-FPM paths.

## [2.0.2] - 2026-10-20

### Fixed

- Use the throwable class as the message when PHP exceptions or errors have an empty message, before `beforeSend` and duplicate suppression. Preserve nonempty messages and the original stack.
- Encode missing exception request headers and query maps as JSON objects so captures without request context satisfy the ingestion schema.
- Exercise empty exception capture in installed-package and PHP-FPM release checks; validate original wire JSON and isolate smoke state from worktree packages.

## [2.0.1] - 2026-09-26

### Fixed

- Start retry delays at response receipt, honor service-failure hints and accept obsolete HTTP-date formats. Preserve existing no-hint service-failure timing.
- Require a valid canonical acknowledgement from built-in HTTP delivery; retain the full batch and back off for missing or malformed responses. Preserve bodyless file and explicit custom transport compatibility.
- Cap transport retry hints at five minutes before scheduling retries, including custom transport results.
- Parse numeric and HTTP-date Retry-After safely, bounding before conversion and ignoring invalid or nonfinite hints.

## [2.0.0] - 2026-09-25

### Changed

- Capture never sends at batch-full, and `init()` no longer calls a remote `configFetcher`. Applications that use remote policy must call `refreshRemoteConfig()` from a controlled background or administrative context; the fetch request includes the project-token Authorization header. A missing initial policy uses the local baseline until refreshed.
- Automatic shutdown now calls `flushAtRequestEnd()` once, selecting at most 25 priority-ordered events and 256 KiB. Exceptions outrank routine logs; dropped events are summarized when a reporting slot remains. Built-in transport uses an advisory 250 ms timeout. The best-effort send can still occupy a PHP worker, and unsent events are lost when the request ends. `flush()` remains an explicit synchronous operation.
- Reject filtered logs before hook or privacy work and keep retry/pressure retention within the 1,000-event, 8 MiB buffer budget. Full all-ERROR queues reject further captures with constant-time priority accounting and one aggregate loss report. Failed requests take priority over ordinary request telemetry when the buffer is full.

Existing 1.x installations retain their prior behavior until upgraded. The 2.0 release gates include an installed PHP-FPM worker-cost smoke and an independently packaged WordPress integration smoke.

## [1.5.0] - 2026-09-21

### Security

- Enforce native bounded telemetry protection before context and probe storage, after `beforeSend`, at final buffering and transport, and in the browser relay. Custom keys add to the mandatory baseline.

## [1.4.1] - 2026-09-15

### Fixed

- Respect PHP `error_reporting()` for automatic error capture, including `@` suppression and runtime mask changes. Preserve enabled warnings, explicit capture and fatal shutdown handling.

## [1.4.0] - 2026-09-12

### Changed

- License first-party SDK code under Apache-2.0 and ship consistent package licensing metadata and license text.

## [1.3.0] - 2026-07-28

### Added

- Added the universal `BeforeSend` event hook and canonical object wrapping for scalar/list probe values.

### Fixed

- Reconcile connected ingestion acknowledgements per event, retaining only retryable rejections and withholding delivery health when no event was accepted.

## [1.2.0] - 2026-07-17

### Added
- Corrected the semantic release line for browser-relay analytics support. Relay handlers accept credential-free `analytics_event` envelopes while preserving only the required analytics correlation fields and stripping browser-supplied credentials.

## [1.1.3] - 2026-07-16

### Added
- Accepted canonical browser `analytics_event` envelopes through the framework relay, preserving the same validation, origin controls, rate limits, and durable delivery behavior as existing browser events.

### Fixed
- Suppressed expected filesystem-race warnings in the relay spool while retaining explicit failure handling when secure spool writes cannot be created.

## [1.1.2] - 2026-06-19

### Fixed
- Release quality gates so the published PHP SDK patch ships with clean static-analysis metadata and unchanged runtime behavior.

## [1.1.1] - 2026-06-19

### Fixed
- Normalized canonical event-envelope emission so custom app context now stays in envelope `context`, request events avoid legacy payload extras, and installed projects stop tripping malformed ingestion rejects after upgrade.
- Aligned emitted PHP SDK event metadata so `sdk_version` now reports `1.1.1`.

## [1.1.0] - 2026-06-08

### Added
- Added path-scoped immediate client-error incident promotion support in remote capture-policy parsing so explicitly configured `4xx` routes can emit standalone `request_event` incident signals without widening the status globally.

### Changed
- Unpromoted client-error request telemetry now remains context-only under repeated traffic, while `5xx` handling and explicitly promoted client-error behavior are preserved.
- Aligned emitted PHP SDK event metadata so `sdk_version` now reports `1.1.0`.

## [1.0.0] - 2026-05-31

### Changed
- Declared the PHP SDK stable at `1.0.0` after release-hardening the public package, framework adapters, browser relay surfaces, and Packagist smoke coverage.
- Aligned emitted PHP SDK event metadata so `sdk_version` now reports `1.0.0`.

## [0.1.10] - 2026-05-29

### Fixed
- Added `OPTIONS /debugbundle/browser` preflight handling and matching CORS headers for explicitly allowed split-host browser relay traffic across the framework-agnostic, Laravel, and Symfony relay surfaces.

### Added
- Added a repo-local `make smoke` app-driven release gate that builds a Composer archive, installs the package into a fresh consumer fixture, drives server capture plus Symfony relay forwarding against a mock ingestion endpoint, and is now reused by CI and the published-package release smoke.

### Changed
- Expanded the README to cover the shared SDK release documentation gates: configuration precedence, mode-specific install examples, support labels, dependency alignment, relay behavior, service naming, safe startup/status semantics, and first-event verification.
- Aligned emitted PHP SDK event metadata to the current package release so `sdk_version` now reports `0.1.9`.

## [0.1.7] - 2026-05-19

### Added
- Full browser relay delivery parity, including local-only event-file writes, connected durable spool writes, connected cloud forwarding with server-side project credentials, shared relay compliance fixtures, and an injectable `BrowserRelayRateLimitStore` for shared-nothing runtimes.

## [0.1.6] - 2026-05-19

### Added
- Remote capture-policy parsing now honors `immediate_client_error_statuses` so configured `4xx` responses are emitted as immediate `request_event` incident signals even when generic request capture is disabled.

### Changed
- Lowered the declared PHP support floor for the SDK package, documentation, and GitHub Actions validation to PHP 8.2 while keeping the published dependency graph aligned with the supported runtime range.

## [0.1.3] - 2026-05-12

### Added
- Safe backend runtime process facts on `backend_exception.payload.runtime`, including platform, architecture, pid, cwd, uptime, hostname, and best-effort memory metadata without reading environment variables.

## [0.1.2] - 2026-05-11

### Changed
- Aligned PHP SDK capture-policy fallback defaults with the service presets so minimal and balanced modes capture 5xx request failures by default.

### Fixed
- Preserved 5xx request-event capture even when standalone request capture is otherwise disabled.
- PHP browser relay validation now accepts browser-originated `request_event` payloads for promoted 5xx request failures.

## [0.1.0] - 2026-05-07

- Completed the PHP SDK pre-ship review and fixed self-hosted control-plane drift so remote-config refreshes now derive `/sdk/config` from the configured ingestion endpoint instead of hardcoding the hosted API base.
- Added a Laravel-native Monolog tap helper so PHP SDK users can attach the SDK log handler through `config/logging.php` without replacing existing channel handlers, and documented the corresponding Symfony `monolog.yaml` service registration path.
- Added a thin Laravel exception-handler decorator for the PHP SDK so applications can wrap the existing Laravel exception handler binding and capture reportable exceptions outside the middleware path without double-reporting the same throwable.
- Raised the declared PHP support floor for the PHP SDK package and CI workflow to PHP 8.4 so Composer metadata, GitHub Actions validation, and the shipped dependency graph now agree on the minimum supported runtime.
- Added request-local framework correlation binding for the PHP SDK so Laravel middleware and the Symfony subscriber now read `X-DebugBundle-Trace-Id` plus `X-Request-Id`/`X-Correlation-Id` fallback headers at request entry and attach the resulting `trace_id` / `request_id` metadata to request, log, and exception events emitted during that request.
- Added the initial PHP SDK scaffold with the universal static facade, request-scoped batching, retry/backoff handling, redaction, duplicate suppression, always-on probe buffering, and vanilla PHP hook capture.
- Added Monolog-backed in-process log capture with SDK-owned handler attachment, warning-level filtering, and reset-time cleanup.
- Added the first Laravel and Symfony framework adapters: Laravel middleware plus service-provider scaffolding, and Symfony request/exception subscriber plus bundle scaffolding.
- Added remote config parsing and init-time config refresh with ETag reuse, minimal-policy fallback, capture-policy enforcement for log and request events, and remote heavy-probe activation for the standalone PHP SDK.
- Added vendored JSON Schema validation coverage for emitted PHP SDK events, plus the contract-shape fixes required for inline probe payloads, standalone probe events, and empty map serialization.
- Added a standalone GitHub Actions CI workflow for the PHP SDK that validates Composer package metadata and runs PHPUnit plus PHPStan on PHP 8.1, 8.2, and 8.3.
- Added an enforced per-file coverage gate for `src/` with a checked-in Clover coverage checker, CI coverage job, real HTTP transport coverage, and focused tests for the static facade, suppression logic, and framework adapter edge paths.
- Added runnable Laravel and Symfony example apps, including built-in-server entrypoints and integration tests that verify both examples emit request, log, and exception events through the real HTTP transport path.
- Added the initial browser relay handler for the PHP SDK, including a framework-agnostic relay handler, Laravel middleware and Symfony controller adapters, and contract coverage for origin validation, JSON-only relay requests, accepted browser event filtering, body limits, and per-IP rate limiting.
- Added request-scoped trigger-token probe activation for the PHP SDK, including remote-config `trigger_token_key` parsing, HMAC-validated `_debug_probe` and `X-DebugBundle-Probe-Trigger` handling, and Laravel/Symfony coverage for header precedence, expiry rejection, and per-request reset.
