<?php
namespace SO\CustomSearch;

/** One bounded lookup over one language or a combined set of fallback languages. */
final class SearchCandidates
{
    public function find(string $query, array $terms, array $languages, array $types): array
    {
        global $wpdb;
        $table = Storage::table();
        $languageMarks = implode(',', array_fill(0, count($languages), '%s'));
        $typeMarks = implode(',', array_fill(0, count($types), '%s'));
        $where = $wpdb->prepare("d.language IN ($languageMarks) AND d.post_type IN ($typeMarks) AND p.post_status='publish' AND p.post_password=''", array_merge($languages, $types));
        $like = [];
        foreach ($terms as $term) {
            $pattern = '%' . $wpdb->esc_like($term) . '%';
            $like[] = $wpdb->prepare('(d.title LIKE %s OR d.body LIKE %s)', $pattern, $pattern);
        }
        $boolean = implode(' ', array_map(static fn($term) => '+' . $term . '*', $terms));
        $fulltext = $wpdb->prepare('MATCH(d.title,d.body) AGAINST (%s IN BOOLEAN MODE)', $boolean);
        $useFulltext = !preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $query)
            && min(array_map('mb_strlen', $terms)) >= 3;
        $score = $wpdb->prepare('(CASE WHEN d.title=%s THEN 1000 WHEN d.title LIKE %s THEN 100 ELSE 0 END)', $query, '%' . $wpdb->esc_like($query) . '%');
        $fetch = static function (bool $useFt) use ($wpdb, $table, $where, $like, $fulltext, $score): array {
            $condition = $useFt ? $fulltext : implode(' AND ', $like);
            $rank = $useFt ? "$score + $fulltext" : $score;
            $rows = $wpdb->get_results("SELECT d.*, ($rank) score FROM $table d JOIN {$wpdb->posts} p ON p.ID=d.post_id WHERE $where AND ($condition) ORDER BY score DESC,d.post_id DESC,d.language ASC LIMIT 501", ARRAY_A);
            if ($wpdb->last_error) {
                throw new \RuntimeException('The search index could not be read: ' . $wpdb->last_error);
            }
            return $rows;
        };
        try {
            $rows = $fetch($useFulltext);
        } catch (\RuntimeException $error) {
            if (!$useFulltext) { throw $error; }
            // Some MySQL versions can fail FULLTEXT scoring on tiny/recently replaced
            // indexes. The plain-text lookup still searches the same complete snapshot.
            $useFulltext = false;
            $rows = $fetch(false);
        }
        if (!$rows && $useFulltext) {
            $rows = $fetch(false);
            $useFulltext = false;
        }
        return $this->visible($rows, $useFulltext ? 'fulltext' : 'compact scan');
    }

    /** A bounded, access-checked title fallback if no index can be read. */
    public function basic(array $terms, array $types, string $language): array
    {
        global $wpdb;
        $marks = implode(',', array_fill(0, count($types), '%s'));
        $where = $wpdb->prepare("post_type IN ($marks) AND post_status='publish' AND post_password=''", $types);
        foreach ($terms as $term) {
            $pattern = '%' . $wpdb->esc_like($term) . '%';
            $where .= $wpdb->prepare(' AND post_title LIKE %s', $pattern);
        }
        $rows = $wpdb->get_results("SELECT ID AS post_id, post_type, post_title AS title FROM {$wpdb->posts} WHERE $where ORDER BY ID DESC LIMIT 501", ARRAY_A) ?: [];
        foreach ($rows as &$row) {
            // Do not return raw post_content: it can contain conditional shortcodes.
            $row += ['body' => '', 'source_content' => '', 'source_acf' => '', 'source_oxygen' => '', 'translated_count' => 0, 'language' => $language];
        }
        unset($row);
        return $this->visible($rows, 'basic fallback');
    }

    private function visible(array $rows, string $engine): array
    {
        $capped = count($rows) > 500;
        $rows = array_slice($rows, 0, 500);
        // Rank first, then keep the best matching language for each post.
        $unique = [];
        foreach ($rows as $row) { $unique[(int) $row['post_id']] ??= $row; }
        if ($unique) { _prime_post_caches(array_keys($unique), true, true); }
        $visible = [];
        foreach ($unique as $id => $row) {
            $post = get_post($id);
            if ($post && Access::visible($post)) { $visible[] = $row; }
        }
        return ['rows' => $visible, 'capped' => $capped, 'engine' => $engine];
    }
}
