# Custom Search for WordPress

Configurable WordPress search prototype with ACF, Oxygen and TranslatePress integrations.

Author: Phe Ledwell · https://winusoft.co.uk

Repository: https://github.com/KittenCodes/Custom-Search-for-WordPress

## Upgrading from the original prototype

Back up the site, deactivate **SO Custom Search**, then upload and activate **Custom Search for WordPress**. Do not run both copies together. Existing settings, exclusions and index data are retained. Fresh installations select Posts, Pages and Products where available; existing installations keep their saved content types and fields. The ZIP contains code only, not a site's settings or index.

Use `[custom_search]` for the optional form; the unused legacy shortcode has been removed. Old dashboard links redirect to the renamed screen. The PHP namespace `SO\\CustomSearch`, `SOCS_*` constants, `socs_*` data keys, table names, cron hooks, CSS classes, REST routes and `wp socs` command remain as compatibility identifiers. These names do not restrict the plugin to a particular site. The preferred command is now `wp custom-search`.

## Try it

Activate the plugin, then open **Custom Search for WordPress** in the main WordPress menu (magnifying-glass icon). Choose post types and ACF fields, save, and rebuild the index. The search tester shows the source of each match and elapsed search time. Its timing includes result permission checks but excludes WordPress startup and browser network time.

The dashboard separates Overview, Search tester, Settings and How it works. Overview shows current index counts and language coverage, refreshed while batches run. Settings includes per-type ACF field filtering and an unsaved-changes warning. Filtering only changes which fields are shown; it does not change selections. The interface uses local CSS, vanilla JavaScript and WordPress icons, with no external fonts or UI dependencies.

After settings are saved, background requests process the pending rebuild. The dashboard only displays progress; it does not have to remain open. Searches continue using the existing index throughout a pending, active or failed rebuild.

Normal WordPress search is replaced by default. Existing forms that submit `?s=...` use indexed matches while keeping the existing results template and WordPress pagination. You can switch this off with **Use for existing WordPress search forms**. Admin searches and unrelated secondary queries are not replaced. Custom AJAX searches and facets that run their own queries require a separate integration. If there is no readable index, a bounded title-only search is used with the same access checks. Oxygen, ACF and translated matching require a usable index. Search failures never replace the normal results template with a full-page rebuilding notice.

The optional REST endpoint and shortcode remain private by default. To use the separate form, enable public access and add `[custom_search]` to a page or an Oxygen shortcode element. This is not required for normal WordPress search. The REST endpoint is `GET /wp-json/socs/v1/search?q=money&language=en_US&page=1`.

## Content rules

Individual posts can be excluded in **Settings → Exclude individual posts**, or with **Exclude from site search** in the block editor's Summary area (the Publish box in the classic editor). Both controls use the same `_socs_exclude_search` post meta flag. Dashboard changes save immediately; editor changes apply when the post is saved. Exclusion removes every language document immediately and is also enforced when returning results. Re-inclusion queues eligible posts without a full rebuild. This affects Custom Search for WordPress only, not publication status, direct access or Google indexing.

- Published, password-free posts of selected public post types.
- Titles and optional native WordPress `post_content`.
- Explicitly selected ACF text, textarea, WYSIWYG, select, checkbox, radio and button group fields. Select values use their labels. Repeater and flexible content leaf fields are selected individually.
- Standard ACF post meta, ACF Extended Ultra's serialized `acf` store, and legacy `_acf` stores. No changes to ACF storage.
- Literal text from the post's own `_ct_builder_json` tree.
- No Oxygen templates, reusable parts, template inheritance, queried repeaters, PHP/code blocks, dynamic shortcode output or conditionally displayed Oxygen branches. Enclosed shortcode bodies are excluded because they may restrict content by membership.
- Relationship targets, file/image IDs, CSS and JavaScript are not indexed. ACF values that consist of URLs are skipped. Post content sources may still contain links as readable text.

WooCommerce catalog visibility, WooCommerce Memberships and WP Fusion access checks run before returning results or counts. Custom access integrations can use `socs_can_view_post`. Other membership systems need an adapter before using the public endpoint on those sites.

## TranslatePress

TranslatePress remains the translation source. The adapter calls its existing `get_existing_translations()` method for original text and HTML segments extracted from the selected post content. It reads saved translations only, does not request machine translation, and does not edit TranslatePress tables.

For a front-end WordPress search handled by this plugin, TranslatePress's competing `trp_search_filter` callback is temporarily suspended and restored afterwards. This prevents it from clearing the search phrase, injecting a conflicting result list or performing a second dictionary scan. Language detection, output translation and translated links remain with TranslatePress; other queries retain its normal search handler.

Searchable documents are stored for the default language and each published TranslatePress language. Word boundaries and longest translation blocks are respected. Untranslated fragments retain their source text, as a fallback. Links use TranslatePress's URL converter.

We deliberately do not merge arbitrary IDs from TranslatePress's search mapping: those mappings can associate template or navigation text with posts. Exact source strings establish whether a translated fragment belongs in this index.

Coverage depends on matching saved original strings. Text created exclusively by PHP, shortcodes, templates, or complex rendered translation blocks will need a specific content adapter. The language table reports matched translated segments, not a guarantee that every paragraph is fully translated. No external translation calls are made by this plugin.

Reference: https://translatepress.com/docs/developers/implementing-a-custom-search-solution/

## Search behaviour

The main search uses MySQL/MariaDB FULLTEXT boolean prefix matching, requires all query terms, and boosts exact title and title phrase matches. Short queries, CJK queries, and fulltext misses fall back to a wildcard search of the compact documents. The two modes differ: fulltext matches word beginnings; fallback can also match inside words. This prototype does not add typo correction, stemming, synonyms or semantic search.

Queries are limited to 200 characters and ten terms. At most 500 matching candidates are checked for access; larger result sets show `500+` or the filtered visible count with `+`. This bound is deliberate for the prototype and must be reviewed against larger datasets. Results are not shared across users through a result cache.

### Cross-language fallback (0.1.1)

Search the current language first. When it has no accessible matches and its candidate limit has not been reached, search the other enabled languages in one combined lookup. Successful current-language searches do no cross-language lookup. No translation dictionaries or external services are queried by this fallback.

Each phase returns at most 500 candidate documents plus one overflow marker, using FULLTEXT first where appropriate and a compact text scan on a FULLTEXT miss. Across all languages this is at most four candidate queries, not one query per language. Scans still grow with index size, so the limit bounds result processing rather than guaranteeing constant database cost. Deduplication keeps each post's highest-ranked language match before pagination; ties use language-code order. Counts marked `+` are truncated, particularly when several languages match the same post.

The optional form and tester show the matched language, translated title and translated URL. The native main search loop labels fallback titles and changes result permalinks through standard WordPress filters; templates that bypass those filters need their own adapter. Menus and unrelated loops are unchanged. Result language is a matching index document, not automatic language detection. All existing exclusions and membership checks apply. A no-result search remains empty when no accessible language matches.

This update reuses the existing index with no rebuild or schema change. Index-format versioning is separate from plugin release numbering so search-only updates do not invalidate stored documents.

## Indexing and resources

Two permanent plugin-owned tables: `{prefix}socs_documents` and `{prefix}socs_queue`. Rebuilds also use `{prefix}socs_building`, temporarily needing approximately another index's worth of storage. Publication atomically renames the tables and removes `{prefix}socs_previous`; an interrupted cleanup may leave that temporary table until the next publication. The document table stores plain title, source text, and a FULLTEXT index. Ordinary search requests do not parse Oxygen JSON, deserialize ACF, or scan TranslatePress dictionaries.

Rebuilds use a post-ID cursor and small batches with a database lock. A separate working table is built and queued edits are caught up before atomic publication. The live index remains searchable throughout; source/field selection changes take effect when the replacement is published. Post saves and meta edits queue updates. Unpublished, deleted, password-protected, excluded or deselected posts fail visibility checks immediately, even before queue processing. Translation saves during a build request one follow-up refresh rather than resetting the cursor. Failed batches retain their cursor and retry with a 1-minute to 1-hour backoff.

Authenticated, single-use background loopback requests process batches and dispatch successors, independent of further visits while the chain is healthy. A recurring WordPress cron watchdog resumes work after interrupted requests; daily cron refreshes automatic translations. Manual TranslatePress edits request a refresh immediately. The dashboard reports stalled work and retry errors without pausing search. It only polls status, never drives indexing.

**Hosting requirement:** allow the site's requests to its own `wp-admin/admin-ajax.php`, and configure a server cron job to run WordPress cron regularly on low-traffic sites. Choose an interval permitted by the hosting plan; a one-minute interval gives faster recovery where supported, while longer intervals delay recovery if the background chain stops. This runs due WordPress tasks, not a full rebuild on every invocation. Host authentication, firewalls, maintenance plugins, HTTPS errors or blocked loopbacks may prevent background requests. Without functioning loopbacks or scheduled server cron, PHP cannot run while there are no requests. Existing search still works; updates wait. Do not disable WP-Cron unless an external scheduler is actually configured and verified. Deactivation clears scheduled jobs and retains settings/index data for recovery.

**Upgrading to 0.1.2:** upload the replacement ZIP normally. Existing documents remain searchable immediately. A legacy pending, failed or incomplete rebuild is automatically rebuilt in the new working table. The existing snapshot may contain mixed-age rows if upgrading during a 0.1.1 in-place rebuild; the first successful replacement resolves this without taking search offline. No manual index reset is needed.

Requirements: WordPress 6.4+, PHP 8.0+ with mbstring and DOM, MySQL/MariaDB with InnoDB FULLTEXT. Tested on the local SO copy with PHP 8.2/8.4, MySQL 8.4, Oxygen Classic, ACF Pro/Extended and TranslatePress. Other site versions require verification.

## Modules

| Module | Responsibility |
| --- | --- |
| `Plugin.php` | Lifecycle and update hooks |
| `Settings.php`, `Admin.php` | Configuration and admin screen registration |
| `Admin/Dashboard.php`, `Admin/views/` | Modular dashboard presentation |
| `Exclusions.php`, `Admin/PostExclusion.php`, `Admin/ExclusionRoutes.php` | Shared post exclusions, editor controls and protected dashboard routes |
| `assets/exclusions.js`, `assets/post-exclusion.js` | Dashboard exclusions list and native block editor checkbox |
| `assets/admin.css`, `assets/dashboard.js`, `assets/admin.js` | Admin styling, navigation and index progress |
| `Extraction/` | WordPress, ACF, Oxygen and text extraction |
| `Integrations/TranslatePress.php` | Existing translations and language URLs |
| `Integrations/WordPressSearch.php` | Normal WordPress search forms and results queries |
| `Storage.php`, `Indexer.php` | Schema, documents, rebuilds and queue |
| `Background.php` | Single-use authenticated loopback worker, cron recovery and health status |
| `Search.php`, `Access.php` | Matching, ranking and access checks |
| `SearchCandidates.php`, `Integrations/SearchResultLanguage.php` | Bounded cross-language lookup and native result language labels/links |
| `Rest.php`, `Frontend.php`, `assets/` | HTTP endpoint and optional search form |
| `Cli.php` | Command line rebuilds and diagnostics |

## Commands and verification

```sh
wp custom-search rebuild --batch=10
wp custom-search status
wp custom-search search money
wp custom-search search argent --language=fr_FR
wp eval-file wp-content/plugins/custom-search-for-wordpress/tests/integration.php
wp eval-file wp-content/plugins/custom-search-for-wordpress/tests/rebuild.php
```

Integration tests are restricted to a Local environment. They create synthetic fixture posts and plugin documents, restore their temporary setting overrides, and remove the fixtures afterwards. Rebuild tests use disposable plugin tables and simulate mid-build failures, publication failures, interrupted publication, upgrades, queue catch-up and worker authentication. They do not alter TranslatePress translations or existing content.

Each installation must choose its own content types and ACF fields. Site-specific setup and benchmark scripts are not included in this distributable plugin. The integrations are optional and discovered from installed plugins. This remains a prototype: wider compatibility testing, translatable interface strings, accessibility review and a release/update process are needed before commercial distribution.
