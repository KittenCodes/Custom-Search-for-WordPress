<?php
namespace SO\CustomSearch;

use SO\CustomSearch\Extraction\Extractor;
use SO\CustomSearch\Integrations\TranslatePress;

final class Indexer
{
    public function start(): array
    {
        global $wpdb;
        $lock = 'socs_' . md5(DB_NAME . $wpdb->prefix);
        if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock))) {
            throw new \RuntimeException('An index batch is already running. Try again in a few seconds.');
        }
        try {
            return $this->newBuild();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private function newBuild(): array
    {
        delete_option('socs_rebuild_requested');
        $state = [
            'running' => true, 'cursor' => 0, 'processed' => 0,
            'generation' => wp_generate_uuid4(), 'hash' => Settings::hash(),
            'started' => current_time('mysql', true), 'error' => '',
        ];
        update_option('socs_build', $state, false);
        self::schedule();
        return $state;
    }

    public static function schedule(): void
    {
        if (!wp_next_scheduled('socs_work')) {
            wp_schedule_single_event(time() + 10, 'socs_work');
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

    public function index(int $postId, string $generation): void
    {
        $post = get_post($postId);
        if (!$post || !Access::indexable($post)) {
            Storage::delete($postId);
            return;
        }
        $sources = (new Extractor())->extract($post);
        $tp = new TranslatePress();
        foreach ($tp->languages() as $language) {
            $result = $tp->translate($sources, $language);
            Storage::save($postId, $language, $result['sources'], $result['count'], $generation);
        }
        global $wpdb;
        $languages = $tp->languages();
        $marks = implode(',', array_fill(0, count($languages), '%s'));
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Storage::table() . " WHERE post_id=%d AND language NOT IN ($marks)", array_merge([$postId], $languages)));
    }

    /** Small resumable batches share a database lock across cron, CLI and admin requests. */
    public function batch(int $size = 5): array
    {
        global $wpdb;
        $lock = 'socs_' . md5(DB_NAME . $wpdb->prefix);
        if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock))) {
            return array_merge((array) get_option('socs_build', []), ['busy' => true]);
        }
        $state = (array) get_option('socs_build', []);
        if (get_option('socs_rebuild_requested')) {
            $state = $this->newBuild();
        }
        // Arrange a successor before work starts so a killed PHP request can resume.
        if (!empty($state['running']) || (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Storage::table('queue')) > 0) {
            self::schedule();
        }
        try {
            if (!empty($state['running'])) {
                if ($state['hash'] !== Settings::hash()) {
                    $state = $this->newBuild();
                }
                $types = Settings::get()['post_types'];
                $marks = implode(',', array_fill(0, count($types), '%s'));
                $ids = $types ? $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND post_status='publish' AND post_password='' AND post_type IN ($marks) ORDER BY ID LIMIT %d", array_merge([(int) $state['cursor']], $types, [max(1, min(50, $size))]))) : [];
                $started = microtime(true);
                foreach ($ids as $id) {
                    $this->index((int) $id, $state['generation']);
                    wp_cache_delete((int) $id, 'post_meta');
                    $state['cursor'] = (int) $id;
                    $state['processed']++;
                    update_option('socs_build', $state, false);
                    if (microtime(true) - $started > 8) {
                        break;
                    }
                }
                if (!$ids) {
                    // Delete stale documents only after the replacement build succeeds.
                    $wpdb->query($wpdb->prepare('DELETE FROM ' . Storage::table() . ' WHERE generation<>%s', $state['generation']));
                    $state['running'] = false;
                    $state['finished'] = current_time('mysql', true);
                }
            } else {
                $queue = Storage::table('queue');
                $rows = $wpdb->get_results('SELECT post_id,token FROM ' . $queue . ' ORDER BY post_id LIMIT ' . max(1, min(50, $size)));
                foreach ($rows as $row) {
                    $this->index((int) $row->post_id, $state['generation'] ?? 'incremental');
                    // A save during indexing receives a new token and remains queued.
                    $wpdb->delete($queue, ['post_id' => $row->post_id, 'token' => $row->token]);
                }
            }
            $state['error'] = '';
        } catch (\Throwable $error) {
            $state['error'] = $error->getMessage();
            $state['running'] = false;
        } finally {
            update_option('socs_build', $state, false);
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
        if (!$state['error'] && (!empty($state['running']) || (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Storage::table('queue')) > 0)) {
            self::schedule();
        } else {
            wp_clear_scheduled_hook('socs_work');
        }
        return $state;
    }
}
