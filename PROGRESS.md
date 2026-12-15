# Progress: cokama-site-assistant-core

## Done (SA-02)
- Copied the free plugin's engine (`src/Core/`) into this library, keeping the namespace and Config/I18n injection.
- Added ability allow-list, schema validator, role/capability/privacy checks, read abilities and the central dispatcher (max 8 calls / 25 proposals per message, every rejection logged).
- Added SEO adapters for Yoast SEO, Rank Math, SEOPress and All In One SEO.
- Added proposal engine, target hashing, word diff, proposals table access and restore/undo engine with stale checks and the strict created-item delete rule.
- Added chat runner, transcript wrapping, strict text formatter, system instruction, fake and WordPress 7.2 AI gateways, chat tables.
- Kill switch and pause flag stop proposal apply, reject and undo as well as chat and prompts.
- Rewrote the read-only grep test for the new write/delete/own-table rules and added unit tests for schema validation, allow-list, capabilities, diff, target hashes and chat helpers.

## Next (SA-03 / nightly review)
- Nightly review runs lint, compat, PHPStan, unit tests and check-suppressions.
- Full WordPress integration coverage of the dispatcher, proposal apply and undo lives in `cokama-site-assistant-pro` tests, where the WordPress test library is installed.
- Free plugin switches to this library in SA-03.

## SA-03 (v1.2.21)
- [x] Prompt library prompts 4-18 with ability subsets, structured inputs, batch runner for prompts 5 and 8, ported health/link/accessibility runners, weekly care report precomputed findings, feature flag.
- [x] Unit tests PromptLibraryTest plus updated ability counts; touched unit tests green.
