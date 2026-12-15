# Cokama Import family: house rules

These rules apply to every prompt in this project. Save this file as `AGENTS.md` in the root of every Cokama Import repo (Grok Build, Cursor and Claude all read it), and keep it identical across repos. A prompt can add rules but never relaxes these. If a prompt and these rules disagree, follow the stricter one and note it in DECISIONS.md.

## 1. How you work
- You are the coding agent (Grok Build). Cormac (owner) is not a developer. He has approved every prompt he pastes. Run start to finish: no questions, no question cards, no subagents, no "shall I continue?".
- Never ask Cormac to use Terminal, edit files, or run commands. You do it.
- One repo per prompt unless the prompt says otherwise. Project folder: `/opt/homebrew/var/www/cokama-import-tools/`, one sub-folder per repo (e.g. `cokama-import-tools/cokama-import-core`). For browser testing, symlink a plugin folder into `/opt/homebrew/var/www/www.cokama.new/wp-content/plugins/` (local test site www.cokama.new; fallback www.iworks.new, noted in DECISIONS.md). Never copy, always symlink. Repos live at `github.com/littlegreenman70/<repo>`.
- Work on a feature branch, commit in small logical steps, push, open a PR. Never merge, never force-push main.
- Keep `PROGRESS.md` (what is done, what is next) and `DECISIONS.md` (every judgement call, one line each, with the reason) in the repo root, updated as you go. End every prompt by writing `REPORT-<prompt-number>.md` in the repo.
- Never fake a pass. Never skip, delete or weaken a test to go green. If something can't be done, say exactly what and why.
- Nothing goes to wordpress.org, SVN, live sites (iworks.ie, cokama.com), email or payment providers. Those are Cormac's steps.
- Never commit secrets: no API keys, SVN passwords, Freemius secret keys, `.env` files.

## 2. Product family
- Brand: **Cokama**. Author "iWorks Ireland". Author URI `https://cokama.com/`. Plugin URI `https://cokama.com/tools/<slug>/` (must differ from Author URI).
- Shared engine: library `cokama-import-core` (Composer `cokama/import-core`, namespace `Cokama\Import`). Bundled into each plugin with Strauss prefixing, the same way as `cokama-tools-core`. Never installed as its own plugin.
- Plugins (each one free on wordpress.org, plus a separate Pro add-on sold from cokama.com):
  - `cokama-spreadsheet-tables` (+ `cokama-spreadsheet-tables-pro`)
  - `cokama-timetables` (+ pro)
  - `cokama-price-lists` (+ pro)
  - `cokama-stock-ticker` (+ pro)
- Every plugin also bundles `cokama-tools-core` and sits in the shared **Cokama Tools** admin menu (highest core version renders the menu; copies cooperate only through `cokama_tools_*` hooks).
- Text domain = slug. PHP prefix: `cokama_<short>_` for functions/options/hooks, classes under `Cokama\<Product>\`. Options, transients, custom tables, cron hooks, REST routes, shortcodes, blocks, CSS classes all carry the prefix.
- Version: start at the suite version given in the prompt (currently `1.2.21`). Keep plugin header, readme Stable tag and constant in step.

## 3. Free vs Pro (wordpress.org rules, non-negotiable)
- Free plugins contain **no** licence code, no Freemius SDK, no trial, no locked or greyed-out features, no "Pro" badges on controls, no remote calls on activation.
- Everything in a free plugin works fully. Pro adds features through hooks/filters the free plugin exposes. Pro is a separate plugin that requires the free one.
- One "Get Pro" text link, only on the plugin's own screens, dismissible. No admin-wide notices, no banners, no nags.
- Freemius SDK lives only in Pro add-ons. Licence = one "Cokama All Access" membership. On expiry: published tables keep displaying, Pro admin tools lock, updates stop. Never break a live site.
- No phoning home. Any remote service (template library, URL import, feeds) runs only when the user asks for it and is disclosed in the readme under "External services".

## 4. Code rules
- **PHP 7.4 syntax from the first line.** Not allowed: typed properties, union types, `match`, named arguments, enums, nullsafe `?->`, `readonly`, `never`, constructor promotion, `str_contains`/`str_starts_with` without a polyfill. Test on PHP 7.4 to 8.4.
- WordPress 6.5+. Requires PHP 7.4. "Tested up to" = latest stable WordPress.
- PhpSpreadsheet pinned to 1.30.x (last line with PHP 7.4 support). Strip unused parts (charts, writers you don't use, samples, docs) so the wordpress.org zip stays well under 10 MB.
- WordPress Coding Standards, with Composer scripts: `composer lint` (WPCS), `composer compat` (PHPCompatibilityWP `7.4-`), `composer stan` (PHPStan + phpstan-wordpress), `composer test` (PHPUnit with the WP test lib).
- Security, every handler: capability check, nonce check at the top, sanitise every input on the way in (`wp_unslash` then the right `sanitize_*`), escape every output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`). `$wpdb->prepare` always, `%i` for identifiers. No `unserialize` on user data, no `eval`, no `extract`.
- Uploads: check type by content, not extension. Size limit. Files stored outside the web-served path or with direct access blocked. Delete temp files.
- CSV/Excel export: guard against formula injection (prefix `= + - @ \t \r` cells with `'`).
- Remote fetches: `wp_safe_remote_get` only, timeouts, size limit, no private/LAN IPs, response validated before it replaces cached data. Keep last good data on failure.
- Cron: WP-Cron by default; document the server-cron line for intervals under 15 minutes. Unschedule on deactivate.
- Front end: no jQuery dependency for new code. Assets only load on pages that show a table. Accessible markup: real `<table>`, `<th scope>`, captions, keyboard sort/search, WCAG 2.1 AA contrast in presets.
- Uninstall removes options, tables, cron events and uploads only if the user ticked "Remove data on uninstall".
- Visual themes: every plugin uses the shared theme system in `cokama-import-core` (Clean, Minimal, Striped, Bold, Dark, Soft cards, plus an accent colour). All themes are free, with the same names and picker in every plugin, and a per-page `theme` override.
- Every string translatable. No inline JS/CSS where an enqueued file will do.

## 5. Suppressions (pre-submission rule)
- `bin/check-suppressions.sh` in every repo. It must report 0 for: `phpcs:ignore`/`phpcs:disable` on `WordPress.Security.*`, `PreparedSQL*`, `PluginCheck.Security.*`, any `unserialize`, and any bare `phpcs:ignore` without a sniff name.
- Allowed only with a sniff name and a reason comment: DirectQuery, NoCaching, SchemaChange, AlternativeFunctions, base64 transport, naming.
- Fix the code. Never hide a problem with an ignore.

## 6. Readme rules
- Short description under 150 characters.
- No comparisons with other plugins or brands. Banned phrases: "better than", "most plugins", "alternative to", "unlike", "actually", "done properly", "not a paid extra", competitor names.
- Plain English, short sentences, written for site owners. Sections: Description, Installation, FAQ, Screenshots, Changelog, External services (if any), Privacy.
- Free readme may mention Pro once, plainly, with a link to cokama.com. No "upgrade now" pressure.

## 7. Testing and proof
- Targeted tests: unit tests for every reader, mapper and sanitiser; integration tests for save/load and shortcode output; Playwright e2e for the wizard and front-end table.
- Smoke test in Docker on real WordPress: write `bin/smoke-test.sh <php-version>` (PHP 7.4 and 8.4: activates, imports the fixtures in `tests/fixtures/`, renders the table, checks `debug.log` is empty of plugin lines, uninstalls cleanly). Docker is NOT installed on Cormac's Mac and he won't install it: don't try. Claude runs the script in its cloud sandbox after you push. In the Done gate mark that row `CLOUD (Claude runs after push)`; it does not count as a fail. Instead, run a local smoke on the www.cokama.new site with the Mac's own PHP (symlinked plugin, activate, render, debug.log clean, deactivate).
- Run Plugin Check (wordpress.org plugin-check plugin): 0 errors, 0 warnings.
- Open the real admin pages and the real front end in a browser and look. Take screenshots into `docs/screenshots/`. Passing tests are not enough.
- Build the zip with `bin/build-zip.sh` into `~/Downloads/<slug>.zip`. Then unzip it to a temp folder and check: right folder name, vendor prefixed, no dev files (tests, node_modules, .git, composer.lock if not needed), under 10 MB, check-suppressions = 0. Print the SHA-256.

## 7a. Speed: test only what you touched, one full review per night (Cormac's rule, 15 Dec)
- **No full review after every small change.** While working, after each change run only the quick checks for the repo you changed: `composer lint` on changed files plus the PHPUnit tests for the code you changed. Don't re-run Playwright, screenshots, zip builds, smoke, Plugin Check or CI watches mid-prompt.
- **Never re-check repos you didn't touch.** Other plugins are out of scope unless the prompt names them.
- **No full review at the end of a prompt.** A prompt ends with: quick checks green, commit, push, and a short `REPORT-<n>.md` (what changed, which tests you wrote, what still needs the nightly review). Write new tests, Playwright specs and capture steps, but don't run the slow ones.
- **One full review per night, as its own separate prompt** (`NIGHTLY-REVIEW`, sent by Cormac at the end of the day). Only that prompt runs the full PHPUnit, Playwright, screenshots + contact sheets, zip builds + freshness, smoke `--local`, Plugin Check, check-suppressions, `gh pr checks`, and the Done gate, once for every repo changed that day. If something fails there, fix it and re-run only that failed check.
- Don't start background watchers or reruns you'll have to chase later. No repeated "final checks".

## 8. Done gate (nightly review only)
Only the nightly review prompt fills in this table; normal prompts don't. Finish with this table in the chat and in `REPORT-<n>.md`. Every row PASS, FAIL or NOT RUN, with the evidence (command + result).

| Check | Result | Evidence |
|---|---|---|
| PHP 7.4 compat (PHPCompatibilityWP 7.4-) | | |
| WPCS lint | | |
| PHPStan | | |
| PHPUnit | | |
| Playwright e2e | | |
| Local smoke on www.cokama.new | | |
| Docker smoke PHP 7.4 + 8.4 | CLOUD | Claude runs after push |
| Plugin Check 0/0 | | |
| check-suppressions = 0 | | |
| Readme reviewer-eye read | | |
| Zip built, unzipped, verified, size, SHA | | |
| Screenshots taken and looked at | | |
| PR opened (link) and GitHub CI green (`gh pr checks`) | | |

Never say "done" unless every row is PASS (or N/A / CLOUD where a prompt allows it). If anything is FAIL or NOT RUN, say exactly what is left, in one plain-English list Cormac can read.

## 9. Cokama Site Assistant overrides (this repo only)
- Product: Cokama Site Assistant, an AI assistant confined to one site, using the provider connected in Settings > Connectors (WordPress 7.0+ core AI Client). Never store, ask for, log or commit API keys.
- Requires WordPress 7.0+ (overrides section 4's 6.5+). PHP 7.4 syntax rules unchanged.
- Bundles cokama-tools-core only. Does NOT use cokama-import-core, PhpSpreadsheet or the table theme system (sections 2 and 4 table rules don't apply).
- Free plugin = three read-only security prompts (Malware check, Security check, Updates report). No chat, no custom jobs, no site changes, no Pro hooks.
- Pro is a separate STANDALONE plugin (cokama-site-assistant-pro, private repo, later prompt). It does not require the free plugin. Overrides section 3's "Pro requires the free one" for this product.
- Base rules live in code, never only in the AI's instructions. The AI only ever explains findings produced by code. AI output is untrusted: validate against a schema, escape, never render its HTML.
- The "Use at your own peril" disclaimer is on every screen, above every Run button and on every report. It can't be hidden or dismissed.
- Wording: "check", never "clean", "remove", "protect", "secure" or "guarantee".
- Payments: none yet (Stripe later). No Freemius, no Stripe code.
