<?php
namespace SO\CustomSearch;

final class Storage
{
    public static function table(string $suffix = 'documents'): string
    {
        global $wpdb;
        return apply_filters('socs_storage_table', $wpdb->prefix . 'socs_' . $suffix, $suffix);
    }

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $table = self::table();
        dbDelta("CREATE TABLE $table (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint unsigned NOT NULL,
            language varchar(20) NOT NULL,
            post_type varchar(32) NOT NULL,
            title text NOT NULL,
            body longtext NOT NULL,
            source_content longtext NOT NULL,
            source_acf longtext NOT NULL,
            source_oxygen longtext NOT NULL,
            translated_count int unsigned NOT NULL DEFAULT 0,
            config_hash char(64) NOT NULL,
            generation varchar(36) NOT NULL,
            indexed_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY post_language (post_id,language),
            KEY language_type (language,post_type),
            KEY config_hash (config_hash),
            FULLTEXT KEY search_text (title,body)
        ) ENGINE=InnoDB $charset;");
        $queue = self::table('queue');
        dbDelta("CREATE TABLE $queue (
            post_id bigint unsigned NOT NULL,
            token varchar(36) NOT NULL,
            PRIMARY KEY  (post_id)
        ) ENGINE=InnoDB $charset;");
        if ($wpdb->last_error) {
            throw new \RuntimeException($wpdb->last_error);
        }
        update_option('socs_db_version', SOCS_VERSION, false);
    }

    /** The live table is untouched until a complete replacement can be published atomically. */
    public static function prepareBuild(): void
    {
        $live = self::table();
        $build = self::table('building');
        self::execute("CREATE TABLE IF NOT EXISTS $build LIKE $live");
        self::execute("TRUNCATE TABLE $build");
    }

    public static function publishBuild(): void
    {
        $live = self::table();
        $build = self::table('building');
        $old = self::table('previous');
        self::execute("DROP TABLE IF EXISTS $old");
        self::execute("RENAME TABLE $live TO $old, $build TO $live");
        // A failed cleanup does not undo the successful, atomic publication.
        global $wpdb;
        $wpdb->query("DROP TABLE IF EXISTS $old");
    }

    public static function execute(string $sql): void
    {
        global $wpdb;
        if ($wpdb->query($sql) === false) {
            throw new \RuntimeException($wpdb->last_error ?: 'The search database operation failed.');
        }
    }

    public static function ready(): bool
    {
        global $wpdb;
        // Existing 0.1.1 documents remain usable immediately, including a paused legacy rebuild.
        return (bool) $wpdb->get_var('SELECT 1 FROM ' . self::table() . ' LIMIT 1');
    }

    /** The unique post/language key replaces stale text when a post is reindexed. */
    public static function save(int $postId, string $language, array $sources, int $translated, string $generation, string $target = 'documents'): void
    {
        global $wpdb;
        $row = [
            'post_id' => $postId, 'language' => $language, 'post_type' => get_post_type($postId),
            'title' => $sources['title'],
            'body' => implode("\n", array_filter([$sources['content'], $sources['acf'], $sources['oxygen']])),
            'source_content' => $sources['content'], 'source_acf' => $sources['acf'], 'source_oxygen' => $sources['oxygen'],
            'translated_count' => $translated, 'config_hash' => Settings::hash(),
            'generation' => $generation, 'indexed_at' => current_time('mysql', true),
        ];
        if ($wpdb->replace(self::table($target), $row) === false) {
            throw new \RuntimeException($wpdb->last_error ?: 'Could not store the search document.');
        }
    }

    public static function delete(int $postId): void
    {
        global $wpdb;
        $wpdb->delete(self::table(), ['post_id' => $postId], ['%d']);
        $state = (array) get_option('socs_build', []);
        if (!empty($state['running']) && !empty($state['shadow'])) {
            // Publication and deletes can race; read-time access checks are authoritative too.
            $previous = $wpdb->suppress_errors();
            $wpdb->delete(self::table('building'), ['post_id' => $postId], ['%d']);
            $wpdb->suppress_errors($previous);
        }
    }

    public static function stats(): array
    {
        global $wpdb;
        $table = self::table();
        return [
            'languages' => $wpdb->get_results("SELECT language, COUNT(*) documents, SUM(translated_count) translated_segments FROM $table GROUP BY language", ARRAY_A),
            'posts' => (int) $wpdb->get_var("SELECT COUNT(DISTINCT post_id) FROM $table"),
            'queued' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table('queue')),
            'pending' => (bool) get_option('socs_rebuild_requested', false),
            'state' => get_option('socs_build', []),
            'background' => Background::status(),
        ];
    }
}
