<?php
namespace SO\CustomSearch;

final class Storage
{
    public static function table(string $suffix = 'documents'): string
    {
        global $wpdb;
        return $wpdb->prefix . 'socs_' . $suffix;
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

    public static function save(int $postId, string $language, array $sources, int $translated, string $generation): void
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
        if ($wpdb->replace(self::table(), $row) === false) {
            throw new \RuntimeException($wpdb->last_error ?: 'Could not store the search document.');
        }
    }

    public static function delete(int $postId): void
    {
        global $wpdb;
        $wpdb->delete(self::table(), ['post_id' => $postId], ['%d']);
    }

    public static function stats(): array
    {
        global $wpdb;
        $table = self::table();
        $hash = Settings::hash();
        return [
            'languages' => $wpdb->get_results($wpdb->prepare("SELECT language, COUNT(*) documents, SUM(translated_count) translated_segments FROM $table WHERE config_hash=%s GROUP BY language", $hash), ARRAY_A),
            'posts' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT post_id) FROM $table WHERE config_hash=%s", $hash)),
            'queued' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table('queue')),
            'pending' => (bool) get_option('socs_rebuild_requested', false),
            'state' => get_option('socs_build', []),
        ];
    }
}
