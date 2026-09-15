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
        $where = $wpdb->prepare("d.language IN ($languageMarks) AND d.config_hash=%s AND d.post_type IN ($typeMarks) AND p.post_status='publish' AND p.post_password=''", array_merge($languages, [Settings::hash()], $types));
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
                throw new \RuntimeException('The search index is unavailable. Rebuild it in Custom Search for WordPress settings.');
            }
            return $rows;
        };
        $rows = $fetch($useFulltext);
        if (!$rows && $useFulltext) {
            $rows = $fetch(false);
            $useFulltext = false;
        }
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
        return ['rows' => $visible, 'capped' => $capped, 'engine' => $useFulltext ? 'fulltext' : 'compact scan'];
    }
}
