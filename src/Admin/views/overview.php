<?php defined('ABSPATH') || exit; ?>
<div class="socs-page-heading"><div><p class="socs-eyebrow">YOUR SEARCH, AT A GLANCE</p><h2 id="socs-heading-overview" tabindex="-1">A little less searching.<br>A lot more finding.</h2><p>Your content, connected in one focused search index.</p></div><a class="button button-primary socs-try-search" href="#tester"><span>Try a search</span><?php self::icon('arrow-right-alt2'); ?></a></div>
<div class="socs-metrics" aria-label="Search index summary">
    <?php foreach ([['posts', $stats['posts'], 'Posts indexed', 'Post content, not templates', 'media-document'], ['languages', count($stats['languages']), 'Indexed languages', 'Including the original language', 'translation'], ['types', count($settings['post_types']), 'Selected post types', 'Manage these in Settings', 'category'], ['queued', $stats['queued'], 'Queued changes', 'Saved edits waiting to be indexed', 'update']] as [$key, $value, $label, $description, $icon]): ?>
        <div class="socs-metric"><div class="socs-metric-top"><span><?php echo esc_html($label); ?></span><?php self::icon($icon); ?></div><strong data-socs-stat="<?php echo esc_attr($key); ?>"><?php echo esc_html(number_format_i18n($value)); ?></strong><small><?php echo esc_html($description); ?></small></div>
    <?php endforeach; ?>
</div>
<div class="socs-overview-grid">
    <div class="socs-panel">
        <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('database'); ?></span><div><h3>Your search index</h3><p>A compact copy of the text you want people to find.</p></div></div>
        <div class="socs-index-state"><span id="socs-index-badge" class="socs-badge">Checking status</span><p id="socs-status" role="status" aria-live="polite"><?php echo esc_html($stats['pending'] ? 'Preparing the search index…' : (($stats['state']['error'] ?? '') ?: ($stats['posts'] . ' posts indexed.'))); ?></p></div>
        <button type="button" class="button button-secondary" id="socs-rebuild"><?php self::icon('update'); ?><span>Rebuild index</span></button>
        <p class="socs-note">Updates run automatically in small background batches. Visitors keep searching the existing index until its replacement is ready.</p>
        <div class="socs-callout"><?php self::icon('clock'); ?><p>You can close this screen. Background requests process changes; WordPress cron provides recovery. A server cron job is recommended for sites with little traffic.</p></div>
    </div>
    <div class="socs-panel">
        <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('admin-settings'); ?></span><div><h3>Connected to your site</h3><p>Your current search setup.</p></div></div>
        <ul class="socs-connection-list">
            <?php foreach ([['Existing WordPress search', $settings['native_search']], ['WordPress content', $settings['content']], ['Oxygen post content', $settings['oxygen']], ['TranslatePress translations', $settings['translations']], ['Optional public search form', $settings['public']]] as [$label, $enabled]): ?>
                <li><span><?php echo esc_html($label); ?></span><span class="socs-badge <?php echo $enabled ? 'is-ready' : 'is-muted'; ?>"><?php echo $enabled ? 'Enabled' : 'Off'; ?></span></li>
            <?php endforeach; ?>
        </ul>
        <a class="socs-text-link" href="#settings">Manage search settings <?php self::icon('arrow-right-alt2'); ?></a>
    </div>
</div>
<div class="socs-panel">
    <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('translation'); ?></span><div><h3>Language coverage</h3><p>One search document per post, per language. This is coverage, not translation completeness.</p></div></div>
    <div class="socs-table-scroll"><table class="socs-table"><caption class="screen-reader-text">Indexed documents and matched translated segments by language</caption><thead><tr><th scope="col">Language</th><th scope="col">Search documents</th><th scope="col">Translated segments</th></tr></thead><tbody id="socs-language-rows">
    <?php foreach ($stats['languages'] as $row): ?>
        <tr><th scope="row" data-language-code="<?php echo esc_attr($row['language']); ?>"><?php echo esc_html($row['language']); ?></th><td><?php echo esc_html(number_format_i18n($row['documents'])); ?></td><td><?php echo esc_html(number_format_i18n($row['translated_segments'])); ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$stats['languages']): ?><tr><td colspan="3">No indexed languages yet. Choose your content in Settings, then rebuild the index.</td></tr><?php endif; ?>
    </tbody></table></div>
    <p class="socs-note">Saved translations are refreshed daily and after edits in TranslatePress. Text without a matching translation stays in its original language.</p>
</div>
