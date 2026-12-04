<?php
namespace SO\CustomSearch;

/** One bounded lookup over one language or a combined set of fallback languages. */
final class SearchCandidates
{
    public function find(string $query, array $terms, array $languages, array $types, array $groups = []): array
    {
        global $wpdb;
        $table = Storage::table();
        $languageMarks = implode(',', array_fill(0, count($languages), '%s'));
        $typeMarks = implode(',', array_fill(0, count($types), '%s'));
        $where = $wpdb->prepare("d.language IN ($languageMarks) AND d.post_type IN ($typeMarks) AND p.post_status='publish' AND p.post_password=''", array_merge($languages, $types));
        $groups = $groups ?: [[$terms]];
        $like = $this->conditions($groups, false);
        $fulltext = $this->conditions($groups, true);
        $titleMatch = $this->conditions($groups, false, true, false, 'd.title');
        $fulltextOrPhrase = $this->conditions($groups, true, false, true);
        $words = array_merge(...array_merge(...$groups));
        $useFulltext = !preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', implode(' ', $words))
            && min(array_map('mb_strlen', $words)) >= 3;
        $score = $wpdb->prepare('(CASE WHEN d.title=%s THEN 1000 WHEN d.title LIKE %s THEN 100 ELSE 0 END)', $query, '%' . $wpdb->esc_like($query) . '%');
        $fetch = static function (bool $useFt) use ($wpdb, $table, $where, $like, $fulltext, $fulltextOrPhrase, $score, $titleMatch): array {
            $condition = $useFt ? $fulltextOrPhrase : $like;
            $rank = $useFt ? "$score + $fulltext" : $score;
            $rows = $wpdb->get_results("SELECT d.*, ($rank) score, ($titleMatch) title_matches FROM $table d JOIN {$wpdb->posts} p ON p.ID=d.post_id WHERE $where AND ($condition) ORDER BY score DESC,d.post_id DESC,d.language ASC LIMIT 501", ARRAY_A);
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
    public function basic(array $terms, array $types, string $language, array $groups = []): array
    {
        global $wpdb;
        $marks = implode(',', array_fill(0, count($types), '%s'));
        $where = $wpdb->prepare("post_type IN ($marks) AND post_status='publish' AND post_password=''", $types);
        $where .= ' AND (' . $this->conditions($groups ?: [[$terms]], false, true) . ')';
        $rows = $wpdb->get_results("SELECT ID AS post_id, post_type, post_title AS title, 1 AS title_matches FROM {$wpdb->posts} WHERE $where ORDER BY ID DESC LIMIT 501", ARRAY_A) ?: [];
        foreach ($rows as &$row) {
            // Do not return raw post_content: it can contain conditional shortcodes.
            $row += ['body' => '', 'source_content' => '', 'source_acf' => '', 'source_oxygen' => '', 'translated_count' => 0, 'language' => $language];
        }
        unset($row);
        return $this->visible($rows, 'basic fallback');
    }

    /** Linear-sized SQL: no extra lookup per rule and no combinatorial query expansion. */
    private function conditions(array $groups, bool $fulltext, bool $titleOnly = false, bool $matchLiteralPhrases = false, string $titleColumn = 'post_title'): string
    {
        global $wpdb;
        $clauses = [];
        foreach ($groups as $alternatives) {
            $choices = [];
            foreach ($alternatives as $terms) {
                if ($fulltext) {
                    $boolean = implode(' ', array_map(static fn($term) => '+' . $term . '*', $terms));
                    $match = $wpdb->prepare('MATCH(d.title,d.body) AGAINST (%s IN BOOLEAN MODE)', $boolean);
                    // Match the phrase in the stored text even when FULLTEXT omits stopwords.
                    if ($matchLiteralPhrases && count($terms) > 1) {
                        $pattern = '%' . $wpdb->esc_like(implode(' ', $terms)) . '%';
                        $literal = $wpdb->prepare('(d.title LIKE %s OR d.body LIKE %s)', $pattern, $pattern);
                        $match = "($match OR $literal)";
                    }
                    $choices[] = $match;
                } else {
                    $words = [];
                    foreach ($terms as $term) {
                        $pattern = '%' . $wpdb->esc_like($term) . '%';
                        $words[] = $titleOnly ? $wpdb->prepare("$titleColumn LIKE %s", $pattern)
                            : $wpdb->prepare('(d.title LIKE %s OR d.body LIKE %s)', $pattern, $pattern);
                    }
                    $choices[] = '(' . implode(' AND ', $words) . ')';
                }
            }
            $clauses[] = count($choices) === 1 ? $choices[0] : '(' . implode(' OR ', $choices) . ')';
        }
        return count($clauses) === 1 ? $clauses[0] : '(' . implode(' AND ', $clauses) . ')';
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
            $titleOnly = false;
            if (!$post || !Access::visible($post, !empty($row['title_matches']), $titleOnly)) {
                continue;
            }
            if ($titleOnly) {
                $row = array_replace($row, [
                    'body' => '', 'source_content' => '', 'source_acf' => '',
                    'source_oxygen' => '', 'translated_count' => 0,
                ]);
            }
            $visible[] = $row;
        }
        return ['rows' => $visible, 'capped' => $capped, 'engine' => $engine];
    }
}
