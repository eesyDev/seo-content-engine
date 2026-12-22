# Changelog

## 0.2.0 — 2026-12-22

- Expert interview: the AI prepares 5 questions for an idea ("Interview first" mode or a button in the plan). Answers are treated as verified editor facts in the article; empty answers are ignored.
- Brand voice: style rules added to every article. They can be derived from 3–5 of your own texts and stay inactive until the administrator saves them.
- Fix: a completed Smart plan can be run again; a waiting one is still protected from duplicates.
- Fix: editing an idea keeps its overlap warnings and AI recommendation; a changed keyword or language recalculates the overlap.
- Fix: a site closed to search engines (typical staging) still gets internal link suggestions. Link checks are repeated after the site is opened.
- Fix: backslashes in generated text are no longer lost when the draft is saved.
- New `tests/assistant.php` (35 assertions), also added to CI.

## 0.1.5 — 2026-12-22

- Background worker asks PHP for enough time to wait for the configured provider timeout (`set_time_limit`, filter `sce_extend_runtime`). If the hosting refuses and less than 60 seconds remain (or less than a lower configured timeout), the job stays queued, no paid request is made, and the Dashboard explains why.
- A paid answer is no longer thrown away. Prices, forbidden claims, repeated headings, CTA, FAQ, missing secondary fields, short text, AI quality flags and high AI overlap now create a draft with a "Fix before publishing" list. Invalid JSON, a missing title or text, unsafe HTML and unknown URLs still create no draft, but the answer is kept under the job for the editor. The free lexical overlap check still pauses the job before any paid request.
- The model receives the exact keys and value types that the validator reads, instead of field names only.
- Price check understands thousands separators, currency before or after the amount, `тыс.`/`млн`/`k`, ranges and ₸/₽/тг/руб. It compares amount and currency with the profile instead of searching for a text fragment.

## 0.1.4 — 2026-12-22

- Business Profile and AI settings now share one form. Either Save button persists both sections; Save and test saves them before the free connection check.
- Validate both sections before writing settings, verify stored values, and display an explicit confirmation naming both sections.
- Preserve entered non-secret profile/AI values for the current administrator when validation fails or a worker is busy. Restore them with an unsaved-changes notice; never retain or echo an unsaved API key in that temporary copy.
- Keep the previous profile/settings endpoints compatible. Prompt templates and uninstall preferences retain their specifically labelled actions.
- Add real-handler tests for the lower Save button, reload persistence, validation, busy-worker recovery, key retention and Save and test.

## 0.1.3 — 2026-12-22

- Add Anthropic (Claude) as a selectable provider (Settings → Provider: `anthropic`). Messages API over the WordPress HTTP API with a fixed endpoint, no redirects and `anthropic-version: 2026-10-21`; no SDK/Guzzle bundled. Test Connection uses the free Models endpoint.
- Keys are stored per provider: `SCE_ANTHROPIC_API_KEY` (wp-config/environment) or option `sce_anthropic_api_key`; the OpenAI key is untouched. Saving or removing a key in Settings affects only the selected provider. Uninstall deletes both stored keys.
- Claude answers: thinking blocks ignored, JSON accepted inside a Markdown fence, cache token usage counted as input. Server-side refusal fallback (`fallbacks: "default"`) for Claude 5 Opus/Sonnet/Fable/Mythos, not Haiku; filter `sce_anthropic_fallbacks`.
- Both providers now report why an answer stopped: a cut-off answer (`max_tokens`) or a refusal fails with a clear message after usage is charged, instead of "invalid JSON". HTTP 529 (overloaded) is retried as temporary.
- New `tests/anthropic.php` (23 assertions), also added to CI.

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
