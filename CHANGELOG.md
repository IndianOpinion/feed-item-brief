# Changelog

All notable changes to this project are documented here. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Security: the "Other chat completions endpoint" base URL must now be an
  https address on a public host. Loopback, private, link-local, shared
  and reserved addresses, and host names that resolve to one, are refused
  when the settings are saved (with a notice) and again before each model
  call, so the server no longer sends the API key and article text to an
  internal address. Plain http is refused too; before, it was saved and
  only failed at call time. A site with its own local model server opts
  in with the `FEED_ITEM_BRIEF_ALLOW_LOCAL_PROVIDER` constant or the
  `feed_item_brief_allow_local_provider` filter, which a site
  administrator cannot set from the settings screen.
- The number check no longer reads digits glued to the end of a word in
  a spaced script as numbers, so names such as "iPhone16", "COVID19",
  "G20" or "PM2.5" in a summary are not flagged as unsupported numbers.
  A figure after such a name and a space is still checked ("COVID19 100"
  checks 100), and digits next to Chinese, Japanese, Korean, Thai or
  similar characters are still numbers. A currency short form straight
  before an amount ("Rs500", "INR500", "Tk500", "रु500"), an "x"
  between two numbers ("10x20") and a fiscal or calendar period ("FY24",
  "FY2025", "CY25", "Q1" to "Q4", "H1", "H2", "Q3FY25", upper case only)
  still count; so do numbers with a unit ("10km", "5G") and amounts after
  a symbol ("₹500"). Glued digits in the source still support the summary.
- No longer checked: a number written straight after letters in the
  summary, unless the letters are one of the currency short forms or
  period prefixes above. A summary that says "iPhone17" when the source
  says "iPhone16", or "Top20" when it says "Top10", now passes the number
  check.
- README: the Composer install now works while the Packagist listing is
  pending. It adds this repository and llm-json-php as `vcs` sources with
  `"no-api": true`, so no GitHub token is needed, gives the steps that put
  the plugin in the site's plugins folder rather than `vendor/` (allowing
  and requiring `composer/installers`, and `installer-paths` when
  `composer.json` is not in the WordPress root), and says that the site
  must load the project's `vendor/autoload.php` for the plugin to find
  llm-json-php.

## [0.1.0] - 2026-11-19

### Added

- Submission hook, batch hook and function form, with an adapter interface
  and registry, a reference adapter for WordPress core feeds, a "Brief
  from URL" screen and WP-CLI commands (`status`, `run`, `make`, `log`,
  `retry`, `check`).
- Item validation and clean-up: URL checks, titles, plain-text bodies,
  literal escape decoding, bylines without emails, source names from the
  resolved URL, article keys that merge mobile, AMP and tracking variants,
  duplicates and source updates.
- Publish time resolution with reasons: assumed zones, missing, future and
  uniform claims, re-dated items, page metadata, URL dates and first seen.
- Classification: not an article, sponsored, no body, paywalled teaser,
  short and full, plus `nosnippet` and `noarchive` pages as link-only.
- Model calls through llm-json-php with a JSON schema, or through the
  `feed_item_brief_summarise` filter; back-off, auth and credit pauses.
- Output checks: narration lines removed, numbers and quotes checked
  against the source, single-source phrases, length and language, one
  retry; relative time words flagged for the editor.
- Drafts with a dynamic, locked attribution block that has a static
  fallback, is restored on output if deleted, is validated when restyled,
  and is checked at publish.
- Daily cap with an atomic counter, kill switch, optional gen-queue and
  spend-meter integration, retention, uninstall, admin notices and a
  review panel with corrections and history.
