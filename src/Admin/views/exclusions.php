<?php defined('ABSPATH') || exit; ?>
<div class="socs-panel" id="socs-exclusions">
    <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('hidden'); ?></span><div><h3>Exclude individual posts</h3><p>Hide specific content from Custom Search for WordPress in every language. The same control is available in each post’s editor.</p></div></div>
    <form id="socs-exclusion-find" class="socs-exclusion-find">
        <label for="socs-exclusion-query">Find a post or page</label>
        <div class="socs-controls"><input type="search" id="socs-exclusion-query" name="q" maxlength="200" placeholder="Search by title or WordPress content…"><button type="submit" class="button button-secondary">Find posts</button></div>
        <label class="socs-exclusion-filter"><input type="checkbox" name="excluded" value="1" checked> Show excluded posts only</label>
    </form>
    <p class="socs-note">Untick “Show excluded posts only” to find content to exclude. Each change saves immediately, independently of the settings below. This does not hide the page itself or change its Google indexing settings.</p>
    <p id="socs-exclusion-message" role="status" aria-live="polite"></p>
    <div id="socs-exclusion-list"></div>
    <nav class="socs-exclusion-pagination" aria-label="Post exclusion pages"></nav>
</div>
