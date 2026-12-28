<?php
namespace SO\CustomSearch;

use SO\CustomSearch\Integrations\TranslatePress;
use SO\CustomSearch\Extraction\Text;

final class Search
{
    public array $fallbackMatches = [];

    public function run(string $query, string $language = '', int $page = 1, int $perPage = 10, array $types = [], bool $idsOnly = false, bool $allowLanguageFallback = true): array
    {
        $this->fallbackMatches = [];
        $started = microtime(true);
        $tp = new TranslatePress();
        $language = $language ?: $tp->currentLanguage();
        if (!in_array($language, $tp->languages(), true)) {
            throw new \InvalidArgumentException('That language is not enabled.');
        }
        $query = mb_substr(Text::clean($query), 0, 200);
        preg_match_all('/[\p{L}\p{N}]+/u', $query, $matches);
        $terms = array_slice($matches[0], 0, 10);
        $groups = SearchRules::groups($terms);
        $empty = ['results' => [], 'total' => 0, 'pages' => 0, 'language' => $language, 'query_ms' => 0, 'engine' => 'index', 'capped' => false, 'language_fallback' => false];
        if (!$terms || mb_strlen($query) < 2) {
            return $idsOnly ? [] : $empty;
        }
        $selected = Settings::get()['post_types'];
        $types = $types ? array_values(array_intersect($selected, $types)) : $selected;
        if (!$types) {
            return $idsOnly ? [] : $empty;
        }
        $candidates = new SearchCandidates();
        $fallback = false;
        $others = array_values(array_diff($tp->languages(), [$language]));
        global $wpdb;
        $suppress = $wpdb->suppress_errors();
        try {
            if (!Storage::ready()) { throw new \RuntimeException('No searchable index is available yet.'); }
            $found = $candidates->find($query, $terms, [$language], $types, $groups);
            // No per-language loop: at most one extra combined lookup, only after a genuine miss.
            if (!$found['rows'] && !$found['capped'] && $others && $allowLanguageFallback) {
                $found = $candidates->find($query, $terms, $others, $types, $groups);
                $fallback = true;
                foreach ($found['rows'] as $row) {
                    $this->fallbackMatches[(int) $row['post_id']] = ['language' => $row['language'], 'title' => $row['title']];
                }
            }
            delete_option('socs_search_error');
        } catch (\Throwable $error) {
            update_option('socs_search_error', $error->getMessage(), false);
            $fallback = false;
            $this->fallbackMatches = [];
            $found = $candidates->basic($terms, $types, $language, $groups);
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        // The native WordPress adapter needs the complete ranked ID list, not a REST page of results.
        $visible = $found['rows'];
        if ($idsOnly) {
            return array_map('intval', array_column($visible, 'post_id'));
        }
        $perPage = max(1, min(50, $perPage));
        // Excerpts and source labels should describe expanded matches as well.
        $terms = array_values(array_unique(array_merge(...array_merge(...$groups))));
        $total = count($visible);
        $results = [];
        foreach (array_slice($visible, (max(1, $page) - 1) * $perPage, $perPage) as $row) {
            $sources = [];
            foreach (['title' => 'title', 'content' => 'source_content', 'acf' => 'source_acf', 'oxygen' => 'source_oxygen'] as $name => $column) {
                foreach ($terms as $term) {
                    if (mb_stripos($row[$column], $term) !== false) {
                        $sources[] = $name;
                        break;
                    }
                }
            }
            $excerpt = $row['body'];
            foreach ($terms as $term) {
                $position = mb_stripos($excerpt, $term);
                if ($position !== false) {
                    $excerpt = ($position > 60 ? '…' : '') . mb_substr($excerpt, max(0, $position - 60), 230);
                    break;
                }
            }
            $results[] = [
                'id' => (int) $row['post_id'], 'title' => $row['title'], 'post_type' => $row['post_type'],
                'url' => $tp->url((int) $row['post_id'], $row['language']), 'excerpt' => mb_substr($excerpt, 0, 240),
                'language' => $row['language'], 'language_label' => $tp->label($row['language']),
                'sources' => $sources, 'translated_segments' => (int) $row['translated_count'],
            ];
        }
        return ['results' => $results, 'total' => $total, 'pages' => (int) ceil($total / $perPage), 'language' => $language,
            'query_ms' => round((microtime(true) - $started) * 1000, 2), 'engine' => $found['engine'], 'capped' => $found['capped'], 'language_fallback' => $fallback];
    }
}
