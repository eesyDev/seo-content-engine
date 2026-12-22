# Interview, brand voice and planning fixes — 0.2.0 — 2026-12-22

The installable ZIP was tested on WordPress 7.2 / PHP 8.4.1: MySQL 8.0 without an SEO plugin; SQLite without an SEO plugin, with Yoast and with Rank Math. Each configuration: 99 integration, 50 review regression (52 with Rank Math), 35 assistant, 23 Claude provider, 46 admin and 3 uninstall assertions; plus 68 unit assertions. Coding standards and PHP 8.1+ compatibility checks have no findings. AI responses are mocked: **no real paid request has been made**. No interactive browser run.

---

# Paid draft safety — 0.1.5 — 2026-12-22

Local runs on WordPress 7.2 / PHP 8.4.1 / SQLite: 68 unit, 23 Claude provider, 46 admin and 3 uninstall assertions; integration plus review regressions 149 without an SEO plugin, 149 with Yoast, 151 with Rank Math. Coding standards and PHP 8.1+ compatibility checks have no findings. MySQL is covered by the CI matrix. AI responses are mocked: **no real paid request has been made**, and the runtime extension has not been tried on real shared hosting.

---

# Settings save repair — 0.1.4 — 2026-12-22

Business Profile and AI settings share one form. Tests serialize the real DOM controls associated with the lower Save button, submit to the actual nonced admin handler, then verify both stored options and reloaded values. New checks cover text/multiline profile fields, validation before writes, temporary restoration after validation/worker-lock failure without storing keys, Save and test, and existing-key retention. The previous permission/nonce and provider tests remain in place.

The original split-form design lost unsent business-profile input when the lower AI Save button was clicked. That text was never posted and cannot be recovered server-side by upgrading. This release fixes future submissions; it does not fill or modify any production site's company profile automatically.

Local verification: 46 admin assertions, unit/regression and Claude-adapter tests, project coding standards and PHP 8.1+ compatibility checks. Real paid API generation and deployment are outside this change. The CI workflow runs these checks against its MySQL WordPress matrix; see this branch's Actions result for remote status.

---

# Review repair report — 0.1.3 — 2026-12-22

## 0.1.3: Claude (Anthropic) provider — WordPress 7.2 + MySQL 8.0

| Configuration | Result |
|---|---|
| Claude provider test (`tests/anthropic.php`) — no SEO plugin / Yoast 29.1 / Rank Math 1.0.285 | 23 / 23 / 23 assertions |
| Existing suites after the change — no SEO plugin / Yoast / Rank Math | 87 integration each; 47 / 47 / 49 review regression; 30 admin; 36 unit; 3 uninstall |
| WordPress Coding Standards | no findings |

The Claude test checks the request shape (fixed endpoint, `x-api-key`, `anthropic-version`, top-level system, no sampling/thinking parameters), refusal fallback on Opus and its absence on Haiku, draft creation from a fenced JSON answer after a thinking block, usage/cost including cache tokens, `max_tokens` and `refusal` stop reasons, 401 reservation release, 529 retry, per-provider key storage/removal, and that keys and remote bodies never reach logs or rendered HTML. Responses are mocked: **no real Claude request has been made**; the first staging run with a real key is the remaining check.

---


## 0.1.2 verification (WordPress 7.2 + MySQL 8.0)

0.1.2 adds directional topic-containment detection (2+ meaningful terms fully inside an existing title, H1 or focus keyword → high overlap, pause before any paid request) and light Russian case/number ending folding for Cyrillic tokens. Executed on a disposable WordPress 7.2 / PHP 8.4.1 site with **MySQL 8.0** (Docker), then the installable ZIP was installed and re-tested:

| Configuration | Result |
|---|---|
| No SEO plugin | 87 integration + 47 review regression + 30 admin assertions |
| Yoast SEO 29.1 | 87 integration + 47 review regression assertions |
| Rank Math 1.0.285 | 87 integration + 49 review regression assertions |
| Pure overlap logic (incl. Russian forms, negative cases) | 36 assertions |
| Queue check: «разработку сайта» vs existing «Разработка сайтов для малого бизнеса в Алматы»; «website development» vs «Website Development Services for Small Businesses in Miami» | paused for review, 0 API calls, no reservation |
| Queue check: «services pricing guide» vs page «Services»; «интеграции сайтов алматы» (not fully contained) | not paused, proceeds to the provider request |
| WordPress Coding Standards (project config) | no findings |

Ending folding is a heuristic, not full morphology: rare forms and stem alternations may not match. Still no real paid AI request, browser acceptance run, PHP 8.1/8.2 runtime or WPML/Polylang run.

---

## 0.1.1 report (historical)

**0.1.0 is superseded.** Its original passing tests missed realistic language aliases, short generic headings, index scale/selection, blocked loopback, cancelled jobs and commercial-link relevance. The original test count was not evidence of production readiness. This release adds direct reproductions of those failures; it is still a staging candidate.

## Repairs and explicit boundaries

| Review finding | Change / regression evidence |
|---|---|
| en/ru/en-US fail exact locale comparisons | Central locale resolver used by profile, planner, candidate queries, link eligibility and queued generation. Aliases resolve against the site/installed locales; ambiguous base codes return an error. Tests simulate ru_RU site + ru profile and find candidates/links. |
| Services / Contact / How to cause high overlap | Jaccard similarity replaces division by shorter length; translated/filterable WP search stopwords are removed. All three exact review examples now remain low; exact substantive topics still match. |
| Scanning revisions/media/menu; settings restart | SQL filters enabled content types and supported statuses, 100 eligible records per batch. Fixture adds 160 revisions and 60 attachments; these consume no slots. API-only settings saves preserve cursor; changes to types/exclusions restart scan. Completed index remains usable while refreshing. |
| Blocking self-HTTP and worker timeouts | No HTTP in suggest/valid/generation link paths. Separate worker checks one URL with a two-second timeout; exposes local_only/unreachable rather than silently dropping blocked staging URLs. Known redirect/noindex/missing cached states are excluded. Provider request timeout is capped by remaining PHP runtime with eight-second cleanup headroom; insufficient runtime leaves work queued without a paid request. Long models still need CLI cron/appropriate hosting. |
| Keyword uniqueness forever | Cancel/trash/delete retires the active fingerprint while preserving history. Active duplicates still blocked. Deleting a copy containing the original job marker cannot release the original job. |
| Unrelated commercial URLs dominate | Topical relevance is mandatory; modest priority boosts only after that gate, maximum two configured targets in five slots. Tests cover six irrelevant commercial pages and five relevant configured targets competing with related articles. |
| Rank Math empty robots cast | Missing post directives fall back to enabled type override or global robots. Explicit type/global noindex regression tests run with real Rank Math. |
| HTTP 400/401 consume budget | Definite 400/401 response releases reservation (state not_charged, zero cost). Transport/uncertain errors retain reservations. |
| Paid response rejected for brackets/slash | Ordinary [1] and bracketed notes accepted, registered executable shortcodes rejected. Allowlisted trailing-slash variant is rewritten to canonical target. Query parameters remain significant. |
| Cron interval absent during activation | Activation registers interval itself before scheduling, tested after removing all interval callbacks. |
| False sanitization warning | Warn only if the HTML allowlist removed markup, not DOM formatting changes. |
| Composer typo | eezydev vendor name; lock content hash refreshed through Composer's own Locker API without dependency changes. |
| Existing-post recommendations | Internal Linking accepts source post ID, uses its topic/language and excludes self-links, without writing its content. |
| Missing existing-post intent | Explicit unknown instead of empty string; administrator may confirm intent in inventory, changing metadata only. Automatic classification of all existing posts is still not implemented. |
| Smart runs inside admin request | Admin creates a queue job with zero paid calls. Worker performs planning under the same lock/budget rules and saves editable ideas; no articles are automatically generated. |

## Executed local checks

WordPress APIs/database and real installed SEO plugins are used. HTTP responses for AI and target checks are controlled through pre_http_request; **no real paid AI request was made**.

| Configuration | Result |
|---|---|
| WordPress 7.2 / PHP 8.4.1 / Yoast 29.1 / SQLite 3.2.1 | 87 base + 37 review regression assertions |
| WordPress 7.2 / PHP 8.4.1 / Rank Math 1.0.285 / SQLite | 87 base + 39 review regression assertions (includes two Rank Math-specific checks) |
| WordPress 7.2 / PHP 8.4.1 / no SEO plugin / SQLite | 87 base + 37 review regression assertions |
| WordPress 6.4 / PHP 8.4.1 / extracted independent ZIP / SQLite | 87 base + 37 review regression assertions |
| Real admin screens, mutation services, nonce/capability guards | 30 assertions |
| Pure overlap logic including review examples | 15 assertions |
| Retention/uninstall/reinstall | 3 assertions |
| Project WordPress coding standard; PHP 8.1+ static compatibility; PHP syntax; Composer manifest/lock | Checked separately |

The package is tested from an extracted ZIP without runtime vendor dependencies. UI tests inspect real server-rendered forms and DOM; they are not an interactive browser acceptance run. WP-CLI and WP 6.4 emit their own PHP 8.4 deprecations.

## Not verified / release gates

- **MySQL 8.0 verified locally for 0.1.2 (see above); MariaDB not run.** The 0.1.1 results in this section were SQLite-only. GitHub CI provisions MySQL 8.0 and now runs the review regressions; no remote run is claimed until a repository/runner is available.
- **No real API/model acceptance run or live billing verification.** Test with an authorized staging key and a small limit. Some models do not support this JSON Chat Completions contract. Unknown transport charges remain conservatively reserved; there is no billing reconciliation UI.
- **No interactive browser run, PHP 8.1/8.2 runtime run or real WPML/Polylang run.** Those remain staging/CI checks. Admin UI remains English.
- **No 5000-eligible-post performance benchmark.** SQL exclusion is tested with revision/media noise; large-site DB query/cron load still needs measurement. Candidate ranking streams the inventory; it is not an indexed semantic search engine.
- **Unknown HTTP status is not a guarantee of a working URL.** local_only means the target matches local published WP records; unreachable includes Basic Auth/network restrictions. Cached known bad targets are excluded. Editors must review unverified links; first-pass unknown targets may not yet reflect redirects/rendered robots. Checks inspect at most 300KB and cache for 12 hours, invalidated by URL/post-modified/SEO signature.
- **Runtime headroom cannot override an external FPM/proxy hard timeout.** CLI cron is required when hosting/model latency exceeds the available budget. Interrupted external calls may genuinely incur charges; those reservations cannot safely be cleared automatically.
- **Similarity and AI review cannot prove search cannibalization or factual accuracy.** No GSC/embeddings or existing-body transfer. Human factual, intent and language review remains mandatory. Price/claim checks are heuristic.
- Inventory reads standard post_content and exposed SEO data; PHP template/builder data requires an extraction adapter. No themes/Core are modified.
- No automatic publishing, content replacement, redirects, schema injection, image generation, GSC or advanced analytics. Network-wide activation remains unsupported.

Production installation has not been authorized or performed. Existing published content is untouched. Original and repair work are preserved in incremental local Git commits on fix/review-0.1.1.
