<?php
namespace SO\CustomSearch\Integrations;

use SO\CustomSearch\Search;
use SO\CustomSearch\Settings;

/** Use indexed matches in the normal front-end search without replacing its template. */
final class WordPressSearch
{
    private \SplObjectStorage $queries;
    private \SplObjectStorage $translationHooks;

    public function __construct()
    {
        $this->queries = new \SplObjectStorage();
        $this->translationHooks = new \SplObjectStorage();
    }

    public function register(): void
    {
        add_action('pre_get_posts', [$this, 'suspendTranslationSearch'], -1000);
        // Grid Builder snapshots the query at MAX - 10 and filters it at MAX - 9.
        // Supply indexed IDs before both, including on its cloned/AJAX queries.
        add_action('pre_get_posts', function (\WP_Query $query) {
            if (function_exists('wpgb_get_main_query_vars')) {
                $this->prepareAndRestore($query);
            }
        }, PHP_INT_MAX - 20);
        add_action('pre_get_posts', [$this, 'prepareAndRestore'], PHP_INT_MAX);
        add_filter('posts_search', [$this, 'searchSql'], PHP_INT_MAX, 2);
        add_filter('posts_orderby', [$this, 'orderSql'], PHP_INT_MAX, 2);
    }

    private function handles(\WP_Query $query): bool
    {
        if (!$query->is_search() || empty(Settings::get()['native_search'])) { return false; }
        // The marker is context, not authority: every new query reruns access checks.
        $gridSearch = function_exists('wpgb_get_main_query_vars') && $query->get('_socs_grid_search') === '1';
        return $gridSearch || (!is_admin() && !(defined('REST_REQUEST') && REST_REQUEST) && $query->is_main_query());
    }

    public function prepareAndRestore(\WP_Query $query): void
    {
        try {
            if (!isset($this->queries[$query])) { $this->prepare($query); }
        } finally {
            if (isset($this->translationHooks[$query])) {
                [$callback, $priority] = $this->translationHooks[$query];
                add_action('pre_get_posts', $callback, $priority);
                unset($this->translationHooks[$query]);
            }
        }
    }

    /** TP otherwise clears s and injects its own IDs before our indexed query runs. */
    public function suspendTranslationSearch(\WP_Query $query): void
    {
        // A WP_Query instance can be reused for a new query in the same request.
        unset($this->queries[$query]);
        SearchResultLanguage::remember($query, []);
        if (!$this->handles($query) || !class_exists('TRP_Translate_Press')) {
            return;
        }
        $search = \TRP_Translate_Press::get_trp_instance()->get_component('search');
        $callback = [$search, 'trp_search_filter'];
        if (!is_callable($callback)) {
            return;
        }
        $priority = has_action('pre_get_posts', $callback);
        if ($priority !== false) {
            $this->translationHooks[$query] = [$callback, $priority];
            remove_action('pre_get_posts', $callback, $priority);
        }
    }

    public function prepare(\WP_Query $query): void
    {
        if (!$this->handles($query)) {
            return;
        }
        $types = Settings::get()['post_types'];
        $requested = $query->get('post_type');
        if ($requested && $requested !== 'any') {
            $types = array_values(array_intersect($types, (array) $requested));
        }
        try {
            $query->set('_socs_fallback_matches', []);
            $tp = new TranslatePress();
            $language = $query->get('_socs_search_language');
            $language = in_array($language, $tp->languages(), true) ? $language : $tp->currentLanguage();
            $search = new Search();
            $ids = $types ? $search->run((string) $query->get('s'), $language, 1, 10, $types, true) : [];
            $query->set('_socs_fallback_matches', $search->fallbackMatches);
            $query->set('_socs_search_language', $language);
        } catch (\Throwable $error) {
            // Never broaden a failed indexed query into unrestricted native matches.
            update_option('socs_search_error', $error->getMessage(), false);
            $ids = [];
        }
        $included = $query->get('post__in');
        if ($included) {
            $ids = array_values(array_intersect($ids, array_map('intval', (array) $included)));
        }
        $ids = array_values(array_diff($ids, array_map('intval', (array) $query->get('post__not_in'))));
        $ids = $ids ?: [0]; // Empty post__in would otherwise mean every post.
        $this->queries[$query] = $ids;
        SearchResultLanguage::remember($query, (array) $query->get('_socs_fallback_matches'));
        if (function_exists('wpgb_get_main_query_vars')) {
            $query->set('_socs_grid_search', '1');
        }
        $query->set('post__in', $ids);
        $query->set('post_type', $types ?: ['post']);
        $query->set('post_status', 'publish');
        $query->set('has_password', false);
        $query->set('orderby', 'post__in');
        $query->set('ignore_sticky_posts', true);
        // Keep s, pagination, tax/meta filters and the native WP_Query lifecycle intact.
    }

    public function searchSql(string $sql, \WP_Query $query): string
    {
        return isset($this->queries[$query]) ? '' : $sql;
    }

    public function orderSql(string $sql, \WP_Query $query): string
    {
        global $wpdb;
        return isset($this->queries[$query]) && $query->get('orderby') === 'post__in'
            ? 'FIELD(' . $wpdb->posts . '.ID,' . implode(',', $this->queries[$query]) . ')'
            : $sql;
    }
}
