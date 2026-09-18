<?php
namespace SO\CustomSearch;

use SO\CustomSearch\Extraction\Extractor;
use SO\CustomSearch\Integrations\TranslatePress;

final class Indexer
{
    public function start(): array
    {
        // Coalesce requests; never throw away a build already in progress.
        self::requestRebuild();
        return (array) get_option('socs_build', []);
    }

    private function newBuild(): array
    {
        Storage::prepareBuild();
        delete_option('socs_rebuild_requested');
        $state = [
            'running' => true, 'shadow' => true, 'cursor' => 0, 'processed' => 0,
            'generation' => wp_generate_uuid4(), 'hash' => Settings::hash(),
            'started' => current_time('mysql', true), 'updated' => time(),
            'error' => '', 'failures' => 0, 'retry_at' => 0,
        ];
        update_option('socs_build', $state, false);
        return $state;
    }

    public static function schedule(int $delay = 10): void
    {
        Background::ensureScheduled();
        if (!wp_next_scheduled('socs_work')) {
            wp_schedule_single_event(time() + $delay, 'socs_work');
        }
    }

    public static function requestRebuild(): void
    {
        update_option('socs_rebuild_requested', true, false);
        self::schedule();
    }

    public function enqueue(int $postId): void
    {
        global $wpdb;
        $post = get_post($postId);
        if (!$post || !Access::indexable($post)) {
            Storage::delete($postId);
            return;
        }
        $wpdb->replace(Storage::table('queue'), ['post_id' => $postId, 'token' => wp_generate_uuid4()]);
        self::schedule();
    }

    public function index(int $postId, string $generation, string $target = 'documents'): void
    {
        global $wpdb;
        $post = get_post($postId);
        if (!$post || !Access::indexable($post)) {
            Storage::delete($postId);
            return;
        }
        $sources = (new Extractor())->extract($post);
        $tp = new TranslatePress();
        foreach ($tp->languages() as $language) {
            $result = $tp->translate($sources, $language);
            Storage::save($postId, $language, $result['sources'], $result['count'], $generation, $target);
        }
        $languages = $tp->languages();
        $marks = implode(',', array_fill(0, count($languages), '%s'));
        Storage::execute($wpdb->prepare('DELETE FROM ' . Storage::table($target) . " WHERE post_id=%d AND language NOT IN ($marks)", array_merge([$postId], $languages)));
    }

    private function queue(int $size, string $generation, string $target): bool
    {
        global $wpdb;
        $table = Storage::table('queue');
        $rows = $wpdb->get_results("SELECT post_id,token FROM $table ORDER BY post_id LIMIT $size");
        if ($wpdb->last_error) { throw new \RuntimeException($wpdb->last_error); }
        $started = microtime(true);
        foreach ($rows as $row) {
            $this->index((int) $row->post_id, $generation, $target);
            // Edits during this operation have a new token and stay queued.
            if ($wpdb->delete($table, ['post_id' => $row->post_id, 'token' => $row->token]) === false) {
                throw new \RuntimeException($wpdb->last_error ?: 'Could not finish the queued update.');
            }
            wp_cache_delete((int) $row->post_id, 'post_meta');
            if (microtime(true) - $started > 8) { break; }
        }
        return !$rows;
    }

    /** Every entry point shares the same lock, cursor and retry policy. */
    public function batch(int $size = 5): array
    {
        global $wpdb;
        // Retain the 0.1.1 lock name so an in-flight legacy batch cannot overlap an upgrade.
        $lock = 'socs_' . md5(DB_NAME . $wpdb->prefix);
        if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock))) {
            return array_merge((array) get_option('socs_build', []), ['busy' => true]);
        }
        $state = (array) get_option('socs_build', []);
        $size = max(1, min(50, $size));
        try {
            if ((int) ($state['retry_at'] ?? 0) > time()) { return $state; }
            // Schedule recovery before work, in case PHP is terminated mid-batch.
            self::schedule(60);
            if ((!empty($state['running']) && empty($state['shadow']))
                || (empty($state['running']) && (get_option('socs_rebuild_requested') || !empty($state['error'])))
                || (!empty($state['running']) && ($state['hash'] ?? '') !== Settings::hash())) {
                $state = $this->newBuild();
            }
            // A killed request after the atomic RENAME can safely finish bookkeeping.
            if (!empty($state['running']) && !empty($state['publishing'])
                && !$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like(Storage::table('building'))))) {
                $live = $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) total, SUM(generation=%s) current_generation FROM ' . Storage::table(), $state['generation']), ARRAY_A);
                if (!$wpdb->last_error && isset($state['documents']) && (int) $live['total'] === (int) $state['documents']
                    && (int) $live['current_generation'] === (int) $live['total']) {
                    $state['running'] = false;
                    $state['finished'] = current_time('mysql', true);
                } else {
                    // A missing working table alone is not proof that publication succeeded.
                    $state = $this->newBuild();
                }
            }
            if (!empty($state['running'])) {
                $types = Settings::get()['post_types'];
                $marks = implode(',', array_fill(0, count($types), '%s'));
                $ids = $types ? $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND post_status='publish' AND post_password='' AND post_type IN ($marks) ORDER BY ID LIMIT %d", array_merge([(int) $state['cursor']], $types, [$size]))) : [];
                if ($wpdb->last_error) { throw new \RuntimeException($wpdb->last_error); }
                $started = microtime(true);
                foreach ($ids as $id) {
                    $this->index((int) $id, $state['generation'], 'building');
                    wp_cache_delete((int) $id, 'post_meta');
                    $state['cursor'] = (int) $id;
                    $state['processed']++;
                    $state['updated'] = time();
                    update_option('socs_build', $state, false);
                    if (microtime(true) - $started > 8) { break; }
                }
                // Catch up edits to posts already passed by the cursor before publishing.
                if (!$ids && $this->queue($size, $state['generation'], 'building')) {
                    $state['documents'] = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Storage::table('building'));
                    if ($wpdb->last_error) { throw new \RuntimeException($wpdb->last_error); }
                    $state['publishing'] = true;
                    update_option('socs_build', $state, false);
                    Storage::publishBuild();
                    $state['running'] = false;
                    $state['finished'] = current_time('mysql', true);
                    delete_option('socs_search_error');
                }
            } else {
                $this->queue($size, $state['generation'] ?? 'incremental', 'documents');
            }
            $state['error'] = '';
            $state['failures'] = 0;
            $state['retry_at'] = 0;
        } catch (\Throwable $error) {
            // Keep the cursor and live index. Retry with backoff, not a tight error loop.
            $state['error'] = $error->getMessage();
            $state['failures'] = min(7, (int) ($state['failures'] ?? 0) + 1);
            $state['retry_at'] = time() + min(3600, 30 * (2 ** $state['failures']));
        } finally {
            $state['updated'] = time();
            update_option('socs_build', $state, false);
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
        if (Background::needed()) { self::schedule(); }
        else { wp_clear_scheduled_hook('socs_work'); }
        return $state;
    }
}
