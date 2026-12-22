# Changelog

## 0.1.2 — 2026-12-22

- Catch full containment of a new topic's two or more distinct meaningful terms in an existing title, H1 or focus-keyword field before a paid generation request. Keep Jaccard similarity for partial matches and do not promote reversed/generic one-word containment. Add both review examples, Russian coverage, negative cases and queue assertions proving no draft, API request or budget reservation is created.
- Fold common Russian case/number endings (Cyrillic tokens only) before overlap comparison, so «разработка сайта», «разработку сайтов» and «интеграции Kaspi Pay» match existing «Разработка сайтов…» / «Интеграция Kaspi Pay…» titles. Latin tokens, job fingerprints and stored data are unchanged. A different city or a single word still cannot force a pause.
- Rebuild the installable ZIP for this version; verified on WordPress 7.2 + MySQL 8.0 with no SEO plugin, Yoast and Rank Math.

## 0.1.1 — 2026-12-22

Correctness repair following review. Version 0.1.0 is superseded and must not be treated as production-ready.

- Normalize locale aliases and BCP-47 separators before planning, overlap queries and link selection; ambiguous base languages now return an error.
- Replace shorter-text containment with Jaccard similarity and WordPress translated/filterable stopwords. Generic short headings cannot pause unrelated jobs.
- Scan only enabled content types/statuses, 100 eligible posts per batch. API-only settings saves preserve index progress; refreshes use an existing completed index while updating it. Index format refresh runs once on upgrade.
- Remove HTTP from generation/admin recommendation paths. Validate local WP identity and metadata immediately; run one 2-second HTTP check per separate background tick. Expose local_only/unreachable states, and exclude cached redirect/noindex/missing results.
- Require topical relevance before commercial priority boosts; cap configured targets to two of five slots. Support recommendations for a selected existing post and exclude self-links.
- Release active keyword identity on explicit cancellation, owned-draft trash or deletion while retaining job/cost history; active duplicates remain blocked.
- Release reservations for definite HTTP 400/401 failures. Keep uncertain charges reserved. Bound provider timeout to remaining PHP execution time and retain cleanup headroom; long jobs still require suitable hosting/CLI cron.
- Queue Smart planning and manual processing requests instead of running paid work in admin form submissions.
- Handle Rank Math type/global robots inheritance; register cron interval before activation scheduling.
- Accept ordinary square brackets, reject registered executable shortcodes, canonicalize allowlisted trailing slashes, avoid false sanitization warnings from DOM formatting.
- Mark unclassified intent explicitly unknown and provide an editor-confirmed metadata classification action.
- Correct Composer vendor name and add review-specific regression coverage. Admin UI remains English; automatic classification of every existing page remains deferred.

## 0.1.0 — 2026-12-22

- Standalone plugin bootstrap, versioned prefixed database schema and safe retention/uninstall.
- Configurable business profile, locale, public CPTs, exclusions and reusable prompt templates.
- Server-side OpenAI adapter with configurable model, timeout/retries and protected key sources.
- Batched inventory and save/meta update indexing without redundant full content copies.
- Single, bulk/CSV and AI intent-aware smart editorial planning with editable ideas and dates.
- Serial background queue, unique job fingerprints, leases, crash recovery and explicit retry/cancel.
- Conservative daily/monthly budget reservations, token usage ledger and redacted event codes.
- Lexical/AI topic overlap warnings; high overlap pauses for editorial acknowledgement.
- Verified same-language published internal targets; redirect/noindex/private/draft exclusions.
- Safe JSON/HTML validation, checks for missing fields, prices, forbidden claims, repeated headings, FAQ and CTA.
- Standard WP draft creation, review metabox, image prompts and non-injected schema previews.
- Yoast/Rank Math metadata support, own metadata fallback, no canonical/robots overrides.
- Critical integration/security/admin tests, coding standards and compatibility checks, CI matrix and ZIP builder.
