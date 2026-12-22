=== SEO Content Engine ===
Contributors: eesydev
Tags: content, editorial, seo, drafts, internal-links
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Universal editorial planning, content inventory and AI-assisted WordPress draft generation.

== Description ==
Standalone and independent of the active theme or business niche. Single, bulk CSV and smart planning workflows; background draft generation; budget reservations; duplicate warnings; verified internal links; Yoast SEO and Rank Math metadata adapters. Uses real data only. No automatic publishing or modifications to existing posts. No schema/meta tag output.

Requires PHP DOM and mbstring extensions. An OpenAI or Anthropic (Claude) API account, a compatible model and its current rates must be configured. Paid API requests run only after explicit data transfer consent and user queue actions. No API key is bundled.

== External services ==
OpenAI API: Test Connection sends the configured model ID to https://api.openai.com/v1/models/{model}. Generation sends the editor brief with interview answers, brand voice rules, business profile, custom prompt and selected public page titles/keywords/intents to https://api.openai.com/v1/chat/completions. Interview preparation sends the brief and business profile; brand voice analysis sends the texts pasted by the administrator. Server-side API authorization. Never sends lead records, private content, or existing post bodies. No tools or remote actions are exposed to the model. API use is subject to OpenAI terms and privacy policy: https://openai.com/policies/terms-of-use/ and https://openai.com/policies/privacy-policy/ .

Anthropic (Claude) API, when selected as provider: Test Connection reads https://api.anthropic.com/v1/models/{model}; generation sends the same data to https://api.anthropic.com/v1/messages. Subject to Anthropic terms and privacy policy: https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy .

For internal link validation the plugin requests only existing same-site published permalinks through WordPress safe HTTP requests, without following redirects.

== Installation ==
Upload the ZIP, activate on staging, configure Business Profile and API settings, run inventory, enter keywords/upload CSV and review generated drafts. Read README.md for full setup and known limitations.

== Frequently Asked Questions ==
= Does it publish automatically? =
No. All generated posts are drafts; existing publications are never overwritten.
= Does it work without an SEO plugin? =
Yes. Prepared SEO data is retained in private post metadata without HTML output.
= Is it restricted to a theme, country or language? =
No. Locale and business facts are configurable. Public CPTs are selectable.
= Can it guarantee factual accuracy or rankings? =
No. Human editorial review is mandatory. Similarity is a warning, not proof of search cannibalization.

== Changelog ==
= 0.2.0 =
Expert interview, brand voice and fixes for repeated Smart plans, plan editing and closed staging sites. See CHANGELOG.md.

= 0.1.5 =
Keeps paid AI answers, extends the worker time limit, sends the exact response format and detects more price formats. See CHANGELOG.md.

= 0.1.4 =
Unified profile and AI settings save; retained non-secret inputs after errors; tests of actual form submissions.

= 0.1.3 =
Adds Anthropic (Claude) as a selectable AI provider with its own server-side key. See CHANGELOG.md.
= 0.1.2 =
Overlap check catches a new topic fully contained in an existing title, H1 or focus keyword, including Russian word forms. See CHANGELOG.md.
= 0.1.1 =
Initial standalone MVP. See CHANGELOG.md and docs/TEST-REPORT.md.
