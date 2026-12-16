# Decisions: cokama-site-assistant-core

- Source commit for copied engine code: free plugin `cokama-site-assistant` at `01fda47496b3197117524a0a862142f141364184` (branch HEAD when SA-02 started). Copied (not moved) `src/Core/` files into this library and kept the `Cokama\SiteAssistant\Core` namespace so the free plugin switches over in SA-03 without renaming classes.
- Lock file generated with `"config": { "platform": { "php": "7.4.33" } }` so CI on PHP 7.4 can install every locked package (lesson from SA-01).
- `wp_ai_client_prompt()` is stubbed only in `tests/phpstan-wp-ai.php` (scanFiles, never loaded at runtime) because the WordPress stubs package predates the WordPress 7.2 AI Client.
- `ProposalEngine` rollback of a failed creation and `RestoreEngine::undo()` are the only code paths that delete posts or attachments. Both live in `RestoreEngine` (`discard_created_post`, `discard_created_attachment`, `undo`) and the grep test fails if any other source file calls delete functions. The rollback only removes an item created in the same failed approval request.
- `Config` accepts `disclaimer_extra` and `kill_switch_constants` so Pro can append its extra disclaimer sentence and honour both `COKAMA_SAP_DISABLED` and `COKAMA_SA_DISABLED` while Free keeps its own config.
- `Settings` adds `allow_editors`, `exclude_private` (default on) and `excluded_post_types`. Editor scope is enforced in `Capabilities`, not only by hiding UI.
- `Log` gains a `detail` column for ability and proposal lifecycle rows. Existing installs get it via `dbDelta` in the plugin activation/upgrade path.
- `Runner::collect()` runs the security scanners without AI explanations, reports or log writes, used by the `run-security-prompt` read ability so only the explicit prompt call produces findings.
- SEO adapters support Yoast SEO, Rank Math, SEOPress and All in One SEO by their documented post meta keys; the first active plugin is used and a proposal remembers the adapter slug it was created against.
- No admin screens live in the library. All screens, abilities registration, menus and uninstall belong to the bundling plugin.
- `ProposalEngine::apply()`, `reject()` and `undo()` honour `Settings::is_disabled()` so the pause flag and kill switch constants stop approvals, rejections and undo as well as chat and security prompts.
- `composer.lock` is committed in both new repos, resolved with platform PHP 7.4.33.

## SA-03 (v1.2.21)
- Prompt library prompts 4-18 live in code (`Prompts\Library`) and are read-only; only Pro jobs are stored. Dispatcher enforces each prompt's ability subset through `ability_subset` in context.
- Added unique feature flag `features` (default all) so the free plugin can later run only the three security prompts without code changes.
- Ported read-only health, link and accessibility checks into `Core\Checks\*` as self-contained runners with no remote HTTP for health and safe limited HEAD checks for links (max 200, 8s timeout, local/private hosts refused).
- Added 3 read abilities (`health-check`, `link-check`, `accessibility-check`); allow-list now 18 abilities.
