<?php defined('ABSPATH') || exit; ?>
<div class="socs-page-heading"><div><p class="socs-eyebrow">BEHIND THE SEARCH</p><h2 id="socs-heading-how-it-works" tabindex="-1">Your content. A simpler route to it.</h2><p>A focused search plugin for WordPress, ACF, Oxygen and TranslatePress.</p></div></div>
<div class="socs-panel">
    <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('lightbulb'); ?></span><div><h3>How it works</h3><p>The heavy lifting happens when we build the index, not on every search.</p></div></div>
    <ol class="socs-steps">
        <li><span class="socs-step-number">01</span><h3>Choose your content</h3><p>Select post types, WordPress and Oxygen content, and the ACF text fields you want visitors to find.</p></li>
        <li><span class="socs-step-number">02</span><h3>Build a focused index</h3><p>The plugin extracts text in small batches and matches it with existing TranslatePress translations.</p></li>
        <li><span class="socs-step-number">03</span><h3>Search the saved text</h3><p>Searches query that compact index and return matching posts, with visibility and access checks applied.</p></li>
    </ol>
</div>
<div class="socs-help-grid">
    <div class="socs-panel"><div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('yes-alt'); ?></span><h3>Post content belongs here</h3></div><ul class="socs-feature-list"><li>Titles from your selected post types</li><li>Standard WordPress post content</li><li>Selected ACF text, including nested fields</li><li>Oxygen text saved on the post itself</li><li>Matching saved TranslatePress translations</li></ul></div>
    <div class="socs-panel"><div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('shield'); ?></span><h3>Some things stay out</h3></div><ul class="socs-feature-list"><li>Global templates, headers and footers</li><li>Oxygen reusable parts and dynamic lists</li><li>PHP, scripts and dynamic shortcode execution</li><li>File URLs, field IDs and relationship targets</li><li>Unpublished and password-protected posts</li></ul></div>
</div>
<div class="socs-panel socs-faq"><div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('editor-help'); ?></span><h3>A few useful details</h3></div>
    <details><summary>Do I need to replace my search forms?</summary><p>No. Enable “Use for existing WordPress search forms” to take over normal <code>?s=...</code> searches. Your existing results template stays in place. Custom AJAX search widgets may need their own integration.</p></details>
    <details><summary>Does this create new translations?</summary><p>No. It reads translations already saved by TranslatePress. Unmatched text keeps its original language. Rich translation blocks that cannot be matched to stored post text need a content adapter.</p></details>
    <details><summary>Can visitors search in another language?</summary><p>Yes. If the current language has no accessible matches, search also checks the other indexed languages. Each post appears once with its matching language and a link to that translation. Searches that already find current-language results do not run the extra lookup.</p></details>
    <details><summary>Can I exclude individual posts?</summary><p>Yes. Use the exclusions list in Settings, or tick “Exclude from site search” in the post editor and save the post. Both controls stay in sync and apply to every language. Including a post again queues it automatically, without a full rebuild. This does not change its publication status or visibility to Google.</p></details>
    <details><summary>How are ACF fields read?</summary><p>The plugin supports standard individual post meta as well as the serialized storage used by ACF Extended Ultra. Only selected text fields with saved values are included.</p></details>
    <details><summary>When does the index update?</summary><p>Saved post changes are queued automatically. Translation refreshes run daily and after TranslatePress edits. WordPress cron needs site visits to run; this dashboard also processes pending work while open. Save changed content settings to request a rebuild.</p></details>
    <details><summary>What does the search timing measure?</summary><p>The tester reports time spent inside the search engine. It does not include the entire WordPress page load or network time. Compare equivalent searches on the same site when assessing performance.</p></details>
</div>
