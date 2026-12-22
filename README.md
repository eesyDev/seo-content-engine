# SEO Content Engine

Standalone WordPress plugin for an editorial workflow: inventory → plan → AI draft → human review. No theme dependency, bundled company profiles, fixed niche, domain, country or content language. Version **0.2.0**; staging candidate, not yet certified for production.

## Requirements

- WordPress 6.4+, PHP 8.1+ with DOM and mbstring, working WordPress HTTP API and WP-Cron.
- Administrator (`manage_options`) access. A provider API key, model supporting Chat Completions JSON object output, and verified model prices.
- MySQL/MariaDB as supported by WordPress. Local tests used the official SQLite integration; MySQL CI is included but was not executed in this environment.

## Install and generate

1. Upload `seo-content-engine-0.2.0.zip` in Plugins → Add New → Upload, then activate on a staging site.
2. Open **SEO Content Engine → Settings**. Fill the business profile with verified facts, real CTA and the site language locale. Website/language default to this installation.
3. Configure key, provider/model, token limit and prices in USD per million input/output tokens. Set positive daily/monthly limits. Base language codes resolve against the site/installed locales; ambiguous codes return a visible error. Verify current provider prices; model names and prices are deliberately not embedded in the plugin.
4. Review the data transfer description and enable consent. Use **Save profile and AI settings** to save both sections together. **Save and test connection** saves both sections before checking provider access without a content generation charge.
5. Complete **Content Inventory** using the background worker or manual batches. Select public CPTs and exclusions in Settings. Initial and save-triggered indexing are local.
6. **Generate Content**: Single (one keyword), Bulk (up to 100 keywords or CSV), or Smart (paid AI intent grouping; editable ideas, article drafts after queue approval). Choose language, intent, type and template.
   **Interview first** creates an idea and 5 questions (small paid request); answer them in Content Planner, then queue the article. **Settings → Brand voice** holds style rules for every article, written by you or derived from your own texts and activated only after you save them.
7. Inspect jobs, resolve overlap warnings, and review standard WordPress drafts. Problems an editor can fix (unverified prices, repeated headings, missing CTA and similar) are listed under **Fix before publishing** in the draft; unusable or unsafe answers create no draft, but the paid text stays under the job. SEO fields are saved for the detected plugin. Review notes, FAQ, image prompt/alt and schema preview are in the draft's **Editorial Review** metabox.

The plugin never publishes, creates redirects, overwrites existing content or modifies themes/Core. Content update mode creates a separate draft. Publication is an editor action in WordPress.

## Configuration and operations

- [Setup guide (Russian)](docs/SETUP-RU.md)
- [Database and extension points](docs/ARCHITECTURE.md)
- [Testing, evidence and limitations](docs/TEST-REPORT.md)
- [Changelog](CHANGELOG.md)

Preferred key configuration, outside Git, above `wp-settings.php` in `wp-config.php`:

```php
define( 'SCE_OPENAI_API_KEY', getenv( 'SCE_OPENAI_API_KEY' ) ?: '' );
// or, for Claude (Provider: anthropic):
define( 'SCE_ANTHROPIC_API_KEY', getenv( 'SCE_ANTHROPIC_API_KEY' ) ?: '' );
```

Alternatively set the environment variable directly or enter a server-stored key in Settings. Precedence: constant → environment → non-autoloaded option. Keys are never returned to browser fields, export or plugin activity logs. The option is protected by WordPress administrator/database access; it is not an encrypted secrets vault. Remove it from Settings when using infrastructure secret management.

OpenAI calls use a fixed HTTPS endpoint, server-side authorization and `store:false`. Other provider implementations can register through `sce_providers`; changing models does not change content logic. Claude calls use the fixed `https://api.anthropic.com/v1/messages` endpoint (`anthropic-version: 2026-10-21`) through the WordPress HTTP API, so no SDK or Guzzle is bundled. For Claude 5 Opus/Sonnet/Fable models the request enables server-side refusal fallback (`fallbacks: "default"`); filter `sce_anthropic_fallbacks` disables it. Set Maximum completion tokens to about 16000 for Claude: thinking and the answer share that limit, and a cut-off answer fails as `truncated` (charged, no draft; the partial answer is kept under the job). Gemini is not bundled.

### Bulk CSV

UTF-8, comma-delimited, header required, maximum 100 rows / 1 MB. `keyword` is required; defaults come from the form. Quote cells containing commas. See [example](docs/content-plan-example.csv). Supported columns:

```
keyword,topic,secondary_keywords,intent,content_type,language,country,city,target_url,priority,planned_at,estimated_cost,audience,words,instructions,template,post_type
```

Intents: `informational`, `commercial`, `transactional`, `navigational`. Content types are listed in the form. `target_url` must resolve to an existing local post. Dates are UTC editorial targets, not scheduled publication. Smart queues a separately budgeted background AI request to infer intent and cluster exact input keywords by meaning/language. It checks inventory and proposes editable ideas without generating articles. The returned plan must cover all input keywords exactly once. It is not search-volume research or an autonomous SEO strategy.

### Queue and spending

One serial job per tick, with a separate bounded link-health worker. WP-Cron relies on traffic. On low-traffic installations configure an ordinary server cron, for example:

```cron
* * * * * cd /path/to/wordpress && wp cron event run --due-now --quiet
```

Dashboard can request a background tick; its POST action does not execute paid work. The worker extends the PHP execution limit to fit the configured provider timeout. Where hosting forbids this and less than 60 seconds (or a lower configured timeout) remain, jobs stay queued without a paid request and the Dashboard shows a notice. Eight seconds are reserved for cleanup. An external FPM/proxy hard limit cannot be extended. No synchronous loopback checks are included. Use CLI cron/appropriate hosting for models that need longer responses; unknown transport charges still require billing review. Cancellation applies to waiting/failed/review jobs, not an in-flight HTTP request. Maximum 100 pending jobs. Cancelling a job or trashing/deleting its owned draft releases its keyword for a new job; active duplicates remain blocked.

Before each paid attempt, reserve a conservative bound based on UTF-8 input bytes and maximum output tokens. Known usage settles at configured rates. Definite 400/401 errors (and Claude 403/404/413) release reservations; errors without trustworthy usage retain reservations; temporary HTTP failures can retry with a fresh reservation and bounded backoff. Transport timeouts/interrupted workers require explicit review/retry. Reservations count against UTC day/month limits. Provider billing is authoritative; cached discounts and special model charges are not inferred. Unresolved reservations are deliberately not cleared automatically. Review provider usage before retrying; 0.2.0 has no reconciliation UI.

### SEO and multilingual operation

Detects Yoast/Rank Math at runtime; writes their title/description/focus keyword metadata on new drafts only. With neither, retains own fields without output. With both active, warns and uses own fields. Does not emit meta tags or schema, and does not change canonical/robots. Existing SEO plugin watchers handle their index updates.

Detects locale per post, supports selecting language per task, sets language through Polylang/WPML APIs when installed, otherwise retains `_sce_language`. Recommendations are restricted to the same locale. WordPress core alone does not add multilingual routing or language switchers. Third-party language plugins require staging interoperability checks. Admin UI is English; localized content is supported.

Internal link recommendations use local WordPress records immediately. HTTP availability/redirect/rendered-robots checks run separately, one URL per tick with a two-second timeout. `local_only` and `unreachable` are explicit review states, not claims of HTTP verification; known redirects/noindex/missing targets are excluded. Only relevant configured URLs receive a modest priority boost, with at most two configured targets in five slots. The Internal Linking screen can select an existing source post, without editing its content.

### Updates and removal

Back up database and plugin folder. Finish/stop queue work, deactivate, replace the plugin folder or upload a newer ZIP with WordPress's replace action, and reactivate. Versioned schema migration runs on activation/admin load. Test updates on staging first; replacing plugin code does not edit content.

Deactivation removes the cron event and retains drafts/published posts/settings/history. Uninstall always removes the stored API key; other plugin data stays unless **Delete plugin data on uninstall** was explicitly enabled. That option deletes only plugin tables/options. Ordinary posts and editorial metadata remain. Single-site activation per multisite subsite is supported; network activation is refused.

## Development

No Composer dependencies are required at runtime. `composer install` installs development tools from the lockfile.

```sh
composer test
composer lint
vendor/bin/phpcs --standard=PHPCompatibilityWP --runtime-set testVersion 8.1- --extensions=php --ignore='vendor/*,tests/*' .
```

Run integration tests **only against a disposable local WordPress database**:

```sh
SCE_TEST_ALLOW_RESET=1 php tests/integration.php /path/to/wp-load.php
SCE_TEST_ALLOW_RESET=1 php tests/admin.php /path/to/wp-load.php
SCE_TEST_ALLOW_RESET=1 php tests/review-regressions.php /path/to/wp-load.php
```

Tests intentionally clear plugin test tables and create test posts. CI provides a PHP/WordPress/MySQL matrix. Build an installation ZIP with `python3 scripts/build.py`. No production deployment workflow is included.

License: GPL-2.0-or-later.
