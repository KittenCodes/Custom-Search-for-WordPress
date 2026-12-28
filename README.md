# Custom Search for WordPress

Search WordPress content, selected ACF fields, Oxygen-designed text and saved TranslatePress translations through your existing search form.

Prototype by [Phe Ledwell / WinuSoft](https://winusoft.co.uk). Test on staging before using on a live site.

## Get started

1. Upload the plugin ZIP under **Plugins → Add Plugin → Upload Plugin**, then activate it.
2. Open **Custom Search for WordPress** in the main WordPress menu (magnifying-glass icon).
3. In **Settings**, choose the post types, ACF fields and content sources to search, then save.
4. Check indexing progress in **Overview** and try a query in **Search tester**. You can close the dashboard while indexing runs.

Existing WordPress search forms work automatically, using your theme's results page. WP Grid Builder filters attached to these results also work with translated matches, including post-type filtering. Other custom AJAX searches may need a separate integration.

For an optional standalone form, enable **Enable the optional public endpoint and search form** in Settings and add `[custom_search]` to a page.

## What gets searched

- Published, password-free content from your selected post types and fields.
- Text saved directly in Oxygen Classic posts, not templates, reusable parts, PHP, dynamic shortcodes or conditional branches.
- Existing TranslatePress translations. If the current language has no accessible matches, other enabled languages are searched. No new translations are generated.

Exclude individual posts in the plugin's **Settings → Exclude individual posts**, or tick **Exclude from site search** in the post editor.

WooCommerce catalog visibility, WooCommerce Memberships and WP Fusion restrictions are checked. Other membership systems need compatibility checks before use. Automatic spelling suggestions and semantic search are not included.

## Global phrases & synonyms

In **Settings**, add abbreviations, alternative names or known misspellings. Choose **Also search for** to include both terms, or **Replace with** to use the replacement only. For example, `FAQ → Frequently asked questions` or `calender → calendar`. Save to apply immediately, without rebuilding. Rules work one way across languages, match whole words/phrases regardless of capitals, and do not support wildcards. Longer overlapping phrases take priority; replacements do not trigger further rules.

## Automatic updates

Saved content changes are processed in the background. Translation edits trigger a refresh, with a daily refresh for other translation changes. Searches keep using the existing index during rebuilds; without a usable index, search falls back to post titles.

Your host must allow background requests to the site's own `wp-admin/admin-ajax.php`. On low-traffic sites, configure a server cron job to run WordPress scheduled tasks at a host-approved interval. If indexing stalls, check these with your host. Rebuilds temporarily need space for a second copy of the index.

## Requirements

WordPress 6.4+, PHP 8.0+ with mbstring and DOM, and MySQL/MariaDB with InnoDB FULLTEXT support. ACF, Oxygen Classic and TranslatePress are optional integrations.

## Development

The index stores one document per post and language. Search checks the current visitor's access before returning matches, including results from an older index. The `SO\CustomSearch` PHP namespace and `socs_*` identifiers are retained for compatibility with earlier versions; site-specific post types, fields and phrase rules are configured in WordPress.

The integration tests require a disposable local WordPress installation (`WP_ENVIRONMENT_TYPE=local`) with this plugin, ACF and TranslatePress active. Enable French and German translations, with English (US) as the default language. Run from the WordPress directory:

```sh
wp eval-file wp-content/plugins/custom-search-for-wordpress/tests/integration.php
wp eval-file wp-content/plugins/custom-search-for-wordpress/tests/rebuild.php
```

If WP Grid Builder is active, the integration tests also exercise its query and facet handling. Both scripts create temporary posts and alter index state; do not run them on a production database.
