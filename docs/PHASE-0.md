# Phase 0 — 2026-12-21

## Evidence and compatibility

Read-only audit; no production changes. Raw public evidence: public-site-audit.json.

| Site | Public language/theme | SEO observed | WordPress/PHP evidence |
|---|---|---|---|
| E-FRAME | en-US / e-frame | Yoast 29.1 | Public generator reports WP 7.2; PHP not exposed. Local theme requires WP 6.4 / PHP 8.1. |
| EEZYDEV | ru-RU / eezy | Rank Math (version not exposed) | Public generator reports WP 7.2; PHP unknown. Local eesydev_2025 is an older, differently named theme, not production source of truth. |
| CGS | en-US / cgs | Yoast 29.0 | WP not exposed. Repository AGENTS.md documents PHP 8.2; not independently verified on server. |

Public generator tags and comments are observations, not authenticated server inventories. Full active plugin lists and server versions require Site Health export or authorized staging access before deployment.

Read local repositories ~/e-frame, ~/eezy/eesydev_2025, ~/Новая папка/cgs-theme and ~/gsc/cgs. E-FRAME and CGS have custom schema/Yoast hooks. CGS includes Yoast title, description and indexing policies. Do not touch themes; use post metadata for newly created drafts only. No wp_head or schema output hooks in this plugin. Index database post content, not rendered theme templates: pages built from PHP templates or builders may need explicit exclusions/custom extraction filters.

Public sites reviewed: https://e-frame.us/ ; https://eezydev.net/ ; https://constructiongrowthservicesmiami.com/ .

## Architecture and decisions

Standalone plugin; PHP >=8.1; WordPress >=6.4; standard posts/pages and explicitly selected public CPTs. No bundled business profile or domain-specific runtime defaults. Namespace SEOContentEngine. No Composer runtime dependency. Ordinary WP drafts, metadata and WPML/Polylang adapters. Admin-only screens; server-side forms with nonces/capability checks, REST read endpoint with explicit permission callback.

Modules: versioned database migration; typed provider interface / OpenAI adapter; configurable business profile and reusable prompts; batched inventory; lexical overlap + AI review of top candidates; verified internal link allowlist; CSV/planner/smart grouping; serial WP-Cron queue with leases/idempotency and conservative cost reservations; strict JSON/HTML validation; Yoast/Rank Math metadata adapters; activity/usage reporting.

MVP includes bulk/background processing (final requirements override original Phase 2 boundary). Single, bulk and smart keyword planning workflows. Smart proposes editable tasks; only explicit queue action invokes generation. No automatic publication or existing-post updates. High overlap pauses a job for explicit acknowledgement. Costs use administrator-supplied model rates; zero/missing rates block paid requests. Reserve full request bound before each attempt; unknown charges stay reserved. Model configurable; endpoint fixed to OpenAI to avoid user-controlled SSRF. Other providers registered by trusted PHP filter.

## Implementation stages / commits

1. Audit, architecture and compatibility.
2. Core, migrations, settings, provider contract and server-side OpenAI.
3. Inventory, overlap, linking, validation, draft generation and durable queue.
4. Functional admin, planner/CSV/smart workflow, logs, review tools.
5. Critical unit/integration tests, local WP smoke test, docs and installation ZIP.

## Risks / mitigations

- Hallucinations cannot be ruled out by AI. Restrictive facts instructions, automated checks and mandatory editorial review; never claim proof of factual accuracy.
- Existing site content can contain personal data. Inventory stays local; only titles/keywords/intents of selected public candidates sent after explicit consent. Never send leads/forms/private posts.
- API pricing drift: manual verified rates, conservative estimates, reservations, hard day/month caps; API balance is separate.
- Crash during remote request: preserve reservation; never retry an uncertain charge automatically. Crash during draft creation: recover via unique job marker.
- WP-Cron needs traffic. Document real cron and manual queue processing.
- Theme-built content and SEO filters can differ from stored fields. Expose extractor/noindex filters; skip uncertain noindex recommendations; inspect on staging.
- Multilingual integration requires installed WPML/Polylang. Set generated post language, filter recommendations to same language.
- Current environment has no MySQL server; use isolated SQLite WP test environment and disclose MySQL validation gap unless a local server becomes available.

## Deferred

GSC/OAuth, advanced analytics, image generation, competitor crawling, embeddings, schema injection, auto publication and content replacement. No nonfunctional navigation for these features.
