<?php defined('ABSPATH') || exit; ?>
<div class="socs-page-heading"><div><p class="socs-eyebrow">FOLLOW THE WORDS</p><h2 id="socs-heading-tester" tabindex="-1">Put your search to the test.</h2><p>Find a phrase from your content, then see what comes back.</p></div></div>
<div class="socs-panel socs-tester-panel">
    <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('search'); ?></span><div><h3>Search tester</h3><p>Search the saved index in any configured language.</p></div></div>
    <?php echo \SO\CustomSearch\Frontend::form(true); // Escaped by the shared renderer. ?>
    <div class="socs-tester-empty"><span class="socs-empty-icon"><?php self::icon('search'); ?></span><h3>What would you like to find?</h3><p>Try a title, a phrase from an Oxygen paragraph or text from a selected ACF field.</p><span>Results will include their content sources and search timing.</span></div>
</div>
<div class="socs-help-grid">
    <div class="socs-panel"><h3>Testing another language?</h3><p>Choose that language before searching. Use a phrase that has already been translated and saved in TranslatePress.</p></div>
    <div class="socs-panel"><h3>Something missing?</h3><p>Check that its post type and content source are selected, that the post is published and that the index has finished rebuilding.</p><a class="socs-text-link" href="#settings">Check your settings <?php self::icon('arrow-right-alt2'); ?></a></div>
</div>
