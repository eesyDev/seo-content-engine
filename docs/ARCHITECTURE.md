# Architecture and database

`SEOContentEngine` namespace; module classes autoload from `includes/`. No runtime Composer/vendor requirement. PHP 8.1+; uses WordPress APIs and no front-end hooks. Namespaced class paths intentionally follow module names rather than WordPress legacy `class-*.php` filenames.

## Tables, schema version 1

Names always use `$wpdb->prefix`, without a space. Initial migration runs `dbDelta`; schema version stored as `sce_db_version`. Subsequent changes must add sequential migrations rather than silently replace a version.

| Suffix after prefix | Purpose / principal indexes |
|---|---|
| `sce_content_inventory` | Post ID primary key; title/H1/SEO fields, URL/type/status/locale, short 1600-character excerpt, keywords/intent/categories, canonical/robots/outgoing internal URLs, dates, content hash. Indexes on type/status and language. Full body stays in `wp_posts`. |
| `sce_content_plan` | Editorial task payload, topic/keyword, status, UTC target date, priority. Status/date index. |
| `sce_generation_jobs` | Author, plan ID, immutable unique keyword/locale/intent fingerprint, normalized brief, attempts, availability/status, result, new post ID. Status/availability and unique fingerprint indexes. |
| `sce_usage` | One row per paid attempt: model, reserved USD, nullable estimated actual cost, token counts, state/date/job ID. Date/state and job indexes. Unknown usage retains reserve. |
| `sce_logs` | Timestamp, event, job ID, fixed local message code only. Date index. Never raw remote errors/prompts/keys. |
| `sce_gsc_metrics` | Empty reserved Phase 2 store, no fabricated metrics. Date/page hash/query hash unique index. |

Settings/profile are non-autoloaded WP options. API key option is separately non-autoloaded; environment/config overrides it. Export excludes credentials. New drafts use `_sce_job_id`, `_sce_generated`, `_sce_language`, `_sce_primary_keyword`, `_sce_intent`, `_sce_review`. Own fallback SEO fields: `_sce_seo_title`, `_sce_meta_description`, `_sce_primary_keyword`. No deletion of posts or postmeta on uninstall.

## Boundaries

- `Providers/Provider` and `Registry`: trusted PHP implementations return JSON + input/output usage. `sce_providers` filter supplies instances. Each provider must honor configured token cap, timeout and usage contract; admin prices must match that provider/model. Provider endpoints are not user-supplied URLs.
- `Security/Lock`: per-site `add_option` lease, token-checked release, compare-and-delete expired lease. All remote generation/charges serialized. Settings mutations refuse while a worker runs.
- `Scheduler/Queue`: one job per tick. Durable claim, unique active fingerprint retired on cancellation/owned-post deletion, no implicit retries for uncertain transport/crashes. Recover new drafts via `_sce_job_id`. HTTP transient retries retain old reserve. Acknowledge high overlap explicitly. Ordinary editor status changes synchronize job/plan.
- `Content/Inventory`: keyset batches of 100 eligible content records, excluding revisions/media/menu rows in SQL; candidate ranking streams 250 records at a time and keeps a bounded shortlist. Existing posts/bodies remain unmodified. Published-only same-locale candidates can be used for prompts. No existing body/excerpt sent to AI.
- `Content/SmartPlanner`: queued, budgeted, locked AI request for intent classification and semantic keyword groups using public inventory candidates. Validates exact keyword/locale coverage, no invented/repeated/omitted keywords, and known intents. Saves proposals only after validation. Local lexical `Planner::smart` remains available as a deterministic helper.
- `Content/Assistant`: budgeted helper jobs `interview` and `voice` (`_kind` in the payload). They never create posts. Interview pairs live in the plan data; brand voice in the non-autoloaded option `sce_voice` (`rules` active, `suggested` awaiting approval).
- `Content/Overlap`: Jaccard similarity over Unicode tokens and translated/filterable WordPress stopwords; titles/H1/keywords/URL. For duplicate warning scores, full directional coverage of a new topic with at least two distinct meaningful terms in a single existing title/H1/focus-keyword field is high even when the existing text is longer. Generic short candidate titles and words spread across separate fields do not receive this containment boost. AI evaluates meaning/intent of selected titles and keyword information in the generation response. No embeddings or search query evidence.
- `InternalLinks/Engine`: relevance-ranked candidates, modest boosts for relevant configured commercial/service/case targets, maximum two configured links; at most five suggestions. Validates WP post identity, publication/password/locale/exclusion, canonical/noindex metadata and cached HTTP health without network I/O. A separate worker checks one URL using safe GET, two-second timeout, no redirects and 300KB body cap. Known HTTP redirects/noindex/missing states are excluded; local_only/unreachable states are exposed. Used links are locally revalidated before saving.
- `Content/Validator`: errors only for invalid JSON, missing title/text, unsafe HTML and unknown URLs (the paid answer is stored in the job result as `answer`). Field types, length, prices (`Content/Prices`), forbidden literal claims, repeated headings, visible CTA/FAQ, model quality flags and AI overlap are returned as `issues` on the draft. `Validator::FORMAT` is sent to the model. Human review remains mandatory. H1 equals WP title; no duplicate H1 inserted.
- `SEO/Metadata`: Yoast/Rank Math keys only on the new draft; no canonical/robots writes, no front-end output. Both active → own metadata + admin warning.
- `Content/SchemaPreview`: actual draft/business/visible FAQ data for review, with no injection or rich-result promise. Organization omitted without company name.
- `Admin`: administrator-only nonced POST actions, upload validation, server-side sanitization/escaping, read-only REST status with permission callback and nonce-based cookie auth. Mutation rate limit 30 actions/user/60 seconds. No API key in JavaScript or hidden input values.

## Extension filters

```php
add_filter( 'sce_inventory_content', function ( $content, $post ) {
    // Return trusted extraction of this site's builder fields, without rendering shortcodes.
    return $content;
}, 10, 2 );
add_filter( 'sce_inventory_seo', function ( $metadata, $post_id ) {
    // Additional site/plugin robots policies. Set robots to noindex to exclude.
    return $metadata;
}, 10, 2 );
add_filter( 'sce_link_eligible', function ( $eligible, $post_id, $url ) {
    return $eligible;
}, 10, 3 );
```

Register a provider with `add_filter('sce_providers', fn($providers) => array_merge($providers, ['custom' => new YourProvider()]));`. Trusted code only. Never expose arbitrary callbacks, tools or system actions to AI. A site-specific adapter belongs in another plugin or mu-plugin; the universal core does not depend on a theme.

Index format version `sce_index_version=2` triggers one background refresh on upgrade. SQL table schema remains version 1. Base languages are resolved using site/installed WPML/Polylang locales; explicit locale spelling is canonicalized. Confirmed existing-page intent is metadata only; otherwise stored as unknown.
