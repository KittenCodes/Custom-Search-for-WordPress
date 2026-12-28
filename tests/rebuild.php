<?php
/** Local-only isolated table tests. Run with wp eval-file and this plugin loaded. */
use SO\CustomSearch\Background;
use SO\CustomSearch\Indexer;
use SO\CustomSearch\Search;
use SO\CustomSearch\Settings;
use SO\CustomSearch\Storage;

if (wp_get_environment_type() !== 'local') { throw new RuntimeException('Local tests only.'); }
global $wpdb;
$liveLock = 'socs_' . md5(DB_NAME . $wpdb->prefix);
if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)', $liveLock))) {
    throw new RuntimeException('Wait for the real local worker to finish before running fixture tests.');
}
$count = 0;
$assert = static function ($ok, $message) use (&$count) {
    if (!$ok) { throw new RuntimeException($message); }
    $count++;
    WP_CLI::log('PASS ' . $message);
};
$options = [];
foreach (['socs_build', 'socs_rebuild_requested', 'socs_db_version', 'socs_worker_claim', 'socs_worker_error', 'socs_search_error', 'cron'] as $key) {
    $options[$key] = get_option($key);
}
$prefix = $wpdb->prefix . 'socs_test_' . substr(md5(wp_generate_uuid4()), 0, 8) . '_';
$tableFilter = static fn($table, $suffix) => $prefix . $suffix;
add_filter('socs_storage_table', $tableFilter, 10, 2);
$settings = Settings::defaults();
$settings['post_types'] = ['socs_rebuild_test'];
$settings['translations'] = false;
$settingsFilter = static function () use (&$settings) { return $settings; };
add_filter('pre_option_socs_settings', $settingsFilter);
register_post_type('socs_rebuild_test', ['public' => true, 'publicly_queryable' => true]);
$ids = [];
$inject = null;
$make = static function ($title) use ($wpdb, &$ids) {
    $wpdb->insert($wpdb->posts, ['post_title' => $title, 'post_content' => 'Stable body content', 'post_type' => 'socs_rebuild_test', 'post_status' => 'publish', 'post_password' => '', 'post_date' => current_time('mysql'), 'post_date_gmt' => current_time('mysql', true)]);
    $ids[] = (int) $wpdb->insert_id;
    return (int) $wpdb->insert_id;
};
$finish = static function ($indexer) use ($assert) {
    for ($i = 0; $i < 30; $i++) {
        $state = $indexer->batch(2);
        $assert(empty($state['error']), 'Batch succeeds');
        if (empty($state['running']) && !get_option('socs_rebuild_requested')) { return; }
    }
    throw new RuntimeException('Build did not finish.');
};
try {
    delete_option('socs_build');
    delete_option('socs_rebuild_requested');
    do_action('update_option_' . Settings::OPTION, $settings, array_merge($settings, ['rules' => [['from' => 'FAQ', 'to' => 'Frequently asked questions', 'mode' => 'also']]]));
    $assert(!get_option('socs_rebuild_requested'), 'Saving phrase rules does not schedule an index rebuild');
    Storage::install();
    $first = $make('Amber lighthouse');
    $second = $make('Copper compass');
    $indexer = new Indexer();
    $search = new Search();
    $assert($search->run('Amber')['engine'] === 'basic fallback', 'Initial empty index uses a safe title fallback');
    foreach ($ids as $id) { $indexer->index($id, 'original'); }
    $wpdb->update($wpdb->posts, ['post_title' => 'Sapphire lighthouse'], ['ID' => $first]);
    clean_post_cache($first);
    Indexer::requestRebuild();
    $assert($search->run('Amber')['total'] === 1, 'Pending rebuild preserves old matches');
    $one = $indexer->batch(1);
    $assert($one['running'] && $one['processed'] === 1, 'Build makes progress in the working table');
    $assert($search->run('Amber')['total'] === 1 && $search->run('Sapphire')['total'] === 0, 'Partially rebuilt content is invisible to search');
    $assert((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Storage::table('building')) === 1, 'Only one new document has been built');

    // Further TranslatePress saves must not reset progress or lose the follow-up refresh.
    do_action('trp_save_editor_translations_regular_strings');
    do_action('trp_save_editor_translations_regular_strings');
    $two = $indexer->batch(1);
    $assert($two['generation'] === $one['generation'] && $two['processed'] === 2, 'Repeated translation saves do not reset an active build');
    $assert((bool) get_option('socs_rebuild_requested'), 'Translation saves retain one follow-up refresh');
    $wpdb->update($wpdb->posts, ['post_title' => 'Emerald lighthouse'], ['ID' => $first]);
    clean_post_cache($first);
    $indexer->enqueue($first);
    $indexer->batch(2);
    $assert($search->run('Amber')['total'] === 1, 'Catching up queued edits still preserves the live snapshot');

    $inject = static function ($sql) {
        if (str_starts_with($sql, 'RENAME TABLE')) { throw new RuntimeException('Simulated publication failure'); }
        return $sql;
    };
    add_filter('query', $inject);
    $failed = $indexer->batch(2);
    remove_filter('query', $inject);
    $assert($failed['error'] === 'Simulated publication failure' && $failed['running'], 'Publication error retains the build for retry');
    $assert($failed['retry_at'] > time() && $search->run('Amber')['total'] === 1, 'Error schedules a retry without breaking search');
    $retry = $indexer->batch(2);
    $assert($retry['failures'] === $failed['failures'], 'Backoff prevents repeated immediate attempts');
    $failed['retry_at'] = 0;
    update_option('socs_build', $failed, false);
    $done = $indexer->batch(2);
    $assert(!$done['running'] && !$done['error'], 'A failed publication recovers on the next retry');
    $assert($search->run('Amber')['total'] === 0 && $search->run('Emerald')['total'] === 1, 'Atomic publication replaces old matches including queued edits');
    $assert($search->run('Stable body')['total'] === 2, 'Published replacement still searches indexed body text, not just fallback titles');
    $assert((bool) get_option('socs_rebuild_requested'), 'Publication does not lose pending translation changes');
    $follow = $indexer->batch(1);
    $assert($follow['generation'] !== $one['generation'] && $follow['processed'] === 1, 'Follow-up rebuild starts after the first completes');
    $assert($search->run('Emerald')['total'] === 1, 'Follow-up rebuild also preserves live search');

    // Exclusions and membership checks remain authoritative for both snapshots.
    $wpdb->insert($wpdb->postmeta, ['post_id' => $first, 'meta_key' => '_socs_exclude_search', 'meta_value' => '1']);
    wp_cache_delete($first, 'post_meta');
    $indexer->enqueue($first);
    $assert($search->run('Emerald')['total'] === 0, 'Exclusion is immediate during a rebuild');
    $assert(!(int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Storage::table('building') . ' WHERE post_id=' . $first), 'Exclusion also removes the working document');
    $finish($indexer);
    $assert($search->run('Emerald')['total'] === 0, 'Publication does not restore excluded content');
    $deny = static fn($allowed, $post) => $post->ID === $second ? false : $allowed;
    add_filter('socs_can_view_post', $deny, 10, 2);
    $assert($search->run('Copper')['total'] === 0, 'Access filters still protect the live snapshot');
    remove_filter('socs_can_view_post', $deny, 10);

    // A failure mid-batch must preserve the successful cursor and live content.
    Indexer::requestRebuild();
    $indexer->batch(1);
    $inject = static function ($sql) {
        if (str_starts_with($sql, 'REPLACE INTO') && str_contains($sql, 'building')) { throw new RuntimeException('Simulated write failure'); }
        return $sql;
    };
    add_filter('query', $inject);
    $writeFailure = $indexer->batch(1);
    remove_filter('query', $inject);
    $assert($writeFailure['cursor'] === $first && $writeFailure['error'], 'Failed document write does not advance the cursor');
    $assert($search->run('Copper')['total'] === 1, 'Failed document write leaves the live index intact');
    $writeFailure['retry_at'] = 0;
    update_option('socs_build', $writeFailure, false);
    $finish($indexer);

    // 0.1.1 could leave a failed or running in-place rebuild. Upgrade must recover it.
    update_option('socs_build', ['running' => true, 'processed' => 999, 'cursor' => 999999, 'hash' => Settings::hash()], false);
    $legacy = $indexer->batch(1);
    $assert($legacy['shadow'] && $legacy['processed'] === 1, 'Legacy interrupted build migrates automatically to shadow indexing');
    $assert($search->run('Copper')['total'] === 1, 'Legacy migration keeps existing matches available');
    $finish($indexer);

    $inject = static function ($sql) {
        if (str_contains($sql, 'SELECT d.*')) { throw new RuntimeException('Simulated index read failure'); }
        return $sql;
    };
    add_filter('query', $inject);
    $fallback = $search->run('Copper');
    $assert($fallback['engine'] === 'basic fallback' && $fallback['total'] === 1, 'Index read failure degrades to title search instead of a notice');
    add_filter('socs_can_view_post', $deny, 10, 2);
    $assert($search->run('Copper')['total'] === 0, 'Emergency fallback does not bypass access checks');
    remove_filter('socs_can_view_post', $deny, 10);
    remove_filter('query', $inject);
    $recovered = $search->run('Copper');
    $assert($recovered['engine'] !== 'basic fallback', 'Normal indexed search resumes after read errors: ' . get_option('socs_search_error', ''));

    Indexer::requestRebuild();
    $indexer->batch(2);
    $drops = 0;
    $inject = static function ($sql) use (&$drops) {
        if (str_starts_with($sql, 'DROP TABLE IF EXISTS') && str_ends_with($sql, 'previous') && ++$drops === 2) {
            throw new RuntimeException('Simulated interruption after atomic rename');
        }
        return $sql;
    };
    add_filter('query', $inject);
    $afterRename = $indexer->batch(2);
    remove_filter('query', $inject);
    $assert($afterRename['error'] && $afterRename['publishing'], 'An interruption after publication leaves recoverable bookkeeping');
    $afterRename['retry_at'] = 0;
    update_option('socs_build', $afterRename, false);
    $repaired = $indexer->batch(2);
    $assert(!$repaired['running'] && !$repaired['error'], 'Publication recovery verifies the live generation and finishes without losing it');
    $assert($search->run('Stable body')['total'] === 1, 'Recovered publication retains the complete searchable body');

    update_option('socs_worker_claim', ['time' => time(), 'token' => 'test-only-token'], false);
    $assert(!Background::authorize('wrong-token') && !Background::authorize(['test-only-token']), 'Background worker rejects invalid credentials');
    $assert(Background::authorize('test-only-token') && !Background::authorize('test-only-token'), 'Worker credentials can be used only once');
    update_option('socs_worker_claim', ['time' => time() - 301, 'token' => 'expired'], false);
    $assert(!Background::authorize('expired'), 'Expired worker credentials cannot run work');
    $assert((bool) wp_next_scheduled('socs_watchdog'), 'Recovery watchdog remains scheduled');
    WP_CLI::success($count . ' rebuild checks passed.');
} finally {
    if ($inject) { remove_filter('query', $inject); }
    foreach ($ids as $id) {
        $wpdb->delete($wpdb->postmeta, ['post_id' => $id]);
        $wpdb->delete($wpdb->posts, ['ID' => $id]);
        clean_post_cache($id);
    }
    foreach (['documents', 'queue', 'building', 'previous'] as $suffix) {
        $wpdb->query('DROP TABLE IF EXISTS ' . $prefix . $suffix);
    }
    remove_filter('socs_storage_table', $tableFilter, 10);
    remove_filter('pre_option_socs_settings', $settingsFilter);
    foreach ($options as $key => $value) {
        if ($value === false) { delete_option($key); } else { update_option($key, $value); }
    }
    unregister_post_type('socs_rebuild_test');
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $liveLock));
}
