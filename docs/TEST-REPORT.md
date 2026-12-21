# Test report — 2026-12-22

Release candidate: 0.1.0. No installation or changes on production sites. Local Git repository with incremental commits; GitHub creation was attempted but CLI network/authentication access was unavailable. No remote CI run is claimed.

## Executed checks

| Environment / check | Result |
|---|---|
| WordPress 7.2, PHP 8.4.1, no SEO plugin, SQLite integration 3.2.1 | 87 integration assertions passed |
| WordPress 7.2, PHP 8.4.1, Yoast SEO 29.1, SQLite | 87 integration assertions passed |
| WordPress 7.2, PHP 8.4.1, Rank Math 1.0.285, SQLite | 87 integration assertions passed |
| WordPress 6.4, PHP 8.4.1, no SEO plugin, SQLite | 87 integration assertions passed |
| Real admin rendering / mutation services / access guards | 30 assertions passed |
| Pure overlap logic | 11 assertions passed |
| Retention, explicit uninstall cleanup and reinstall | 3 assertions passed |
| PHP syntax on plugin/test sources | Passed |
| WordPress Coding Standards 3.4.1 / PHPCS 3.13.6, project configuration | Passed, no findings |
| PHPCompatibilityWP, target PHP 8.1+ | Passed static checks; PHP 8.1 runtime not locally available |
| Composer manifest / locked development dependencies | Valid / installed |
| ZIP CRC, single-root structure, no vendor/tests/keys | Build verification included |
| Independent extracted ZIP activation and full workflow | Passed: activation, 87 integration and 30 admin assertions on extracted ZIP / WordPress 6.4 |

Integration tests invoke the real WordPress APIs/database, standard post creation, real installed SEO plugins and the OpenAI HTTP adapter. `pre_http_request` returns controlled provider responses and target URL checks: **no paid OpenAI request was made**. Model quality flags in test fixtures are not evidence of real-model editorial quality. English and Russian drafts tested; no guarantee for every language/model.

Coverage includes: inventory Posts/Pages/CPTs, batch completion, private/draft/other-language/self/excluded/noindex/redirect URL rejection, prompt normalization, duplicate queue prevention, concurrent worker exclusion, successful draft/metadata/review creation, canonical preservation, unchanged source content, usage and budget limits, absent prices, bad key, transport timeout, invalid JSON, temporary retries, retained uncertain reservations, lexical and AI overlap pauses/acknowledgement, cancellation, interrupted worker/draft recovery, CSV/Smart grouping, AI intent classification, exact keyword/locale coverage and invented/omitted/repeated Smart keyword rejection, unsafe HTML, invented URLs, unverified prices, forbidden claims, repeated headings, language flags, invisible FAQ, mandatory fields, REST permissions, invalid nonces, deactivation/reactivation, secret-free logs, schema preview, explicit editor publication status synchronization.

Admin tests check all seven real screens, nonces on mutation forms, selectable plan rows, absence of the API key in rendered HTML, bulk queueing, template validation and actual handler denial for anonymous/invalid-nonce requests. DOM/markup checks were executed; interactive browser screenshots/form submissions were not possible because browser access was unavailable and the sandbox refused a local listening socket.

WP-CLI bundled dependencies and WordPress 6.4 emit PHP 8.4 deprecation notices; these are distinct from plugin errors. Early test failures were corrected before the final pass (plain permalinks, checkbox allowlist, prepared identifier queries and a test variable colliding with WordPress global `$id`).

## Known limitations / release gates

- **Real provider connectivity and generation remain unverified.** Test on staging with an authorized key, a compatible model, verified prices and a small spend limit. Some models do not support this Chat Completions JSON-object request shape.
- **MySQL/MariaDB and PHP 8.1/8.2 runtime validation remain pending.** Included GitHub Actions matrix provisions MySQL 8.0 and tests PHP 8.1/8.2/8.4; it has not run remotely. SQLite is a useful functional test, not a substitute for the production database matrix.
- Live-site PHP/full plugin inventories are unverified. Theme independence is an architectural boundary (no theme-specific runtime code); compatibility with every theme/SEO extension cannot be inferred from local tests.
- WPML/Polylang APIs are integrated but their real multilingual runtimes were not installed/tested here. Without one, locale metadata is retained but WP does not gain multilingual routing.
- Cannibalization assessment is lexical comparison plus AI review of shortlisted titles/H1/keywords/intents. No embeddings, existing body transfer, search volume or GSC evidence. Smart infers intent through AI and validates exact keyword coverage; editors must verify those inferences and topic groups. Planning is a paid synchronous request; article generation remains in the background queue.
- Existing builder/PHP-template content is not rendered/extracted automatically. Core post body stays local, with a short inventory summary; use an extraction filter for nonstandard storage.
- Factual accuracy, original research, company claims, every price format, language and intent cannot be guaranteed by heuristics or the generating model. Human review is mandatory. The price detector recognizes common formats, not a complete financial fact verifier.
- Safe internal HTTP checks may fail on blocked/private loopback hosts. Such URLs are omitted. Rendered robots inspection is bounded to the first 300KB. Large sites need load testing of shortlist ranking and link checks.
- Usage is estimated at configured prices; no provider-billing reconciliation. Uncertain charges retain reservations until their accounting period falls outside the current caps; no reconciliation UI. No automatic clearing of ambiguous charges.
- Queue is serial, max 100 pending jobs, max 100 CSV rows per request. Worker lease is 15 minutes; hosting execution limits and reliable cron must be configured. Cancellation does not abort in-flight HTTP. No log pagination/retention automation yet; admin tables show recent 100–200 rows.
- Administrator UI is English. There are text-domain hooks for core notices, but full UI translation catalogs are not included.
- No automatic publishing, content overwrites, redirects, media generation, schema injection, GSC, competitor analysis or advanced analytics. These are intentionally absent, not placeholder UI.
- Network-wide activation is refused; activate per subsite. Large multisite/network uninstall automation is not supplied.

Coding standard policy: WordPress-Core with documented module filename/short-ternary exceptions; the escaping helper is registered with the scanner. Read-only GET filters do not require mutation nonces. Private dispatch consumes only requests already checked by the handler; uploaded temporary paths are validated with `is_uploaded_file` before parsing. Full WordPress-Docs documentation coverage is not claimed.

## Next phase

Run the included MySQL CI; complete a browser/staging acceptance run with real API and each target multilingual/SEO configuration. Then consider cost reconciliation/retention UI, improved semantic planning and the requested GSC/refresh modules. Production installation still requires explicit user approval.
